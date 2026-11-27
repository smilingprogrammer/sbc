<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_invitation_acceptance_role_changes_and_suspension_are_authorized(): void
    {
        Notification::fake();
        $admin = $this->actor(Role::AccessAdministrator);
        $reviewer = $this->actor(Role::SupplierReviewer);
        $this->actingAs($reviewer)->get(route('admin.team.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.team.index'))->assertOk();
        $response = $this->post(route('admin.team.invite'), ['email' => 'newstaff@example.test', 'role' => 'supplier_reviewer'])->assertSessionHasNoErrors();
        $url = session('invitation_url');
        $this->post(route('admin.team.invite'), ['email' => 'newstaff@example.test', 'role' => 'access_administrator'])->assertSessionHasErrors('email');
        $this->post(route('admin.logout'));
        $this->get($url)->assertOk()->assertSee('newstaff@example.test');
        $this->post($url, $this->credentials())->assertRedirect(route('admin.home'));
        $staff = User::where('email', 'newstaff@example.test')->sole();
        $this->assertTrue($staff->hasRole(Role::SupplierReviewer));
        $this->get(route('admin.team.index'))->assertForbidden();
        $this->flushSession();
        $this->actingAs($admin)->post(route('admin.team.update', $staff), ['action' => 'role', 'role' => 'access_administrator'])->assertSessionHasNoErrors();
        $this->assertTrue($staff->fresh()->hasRole(Role::AccessAdministrator));
        $this->post(route('admin.team.update', $admin), ['action' => 'suspend'])->assertSessionHasErrors('member');
        $this->post(route('admin.team.update', $staff), ['action' => 'suspend'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs($staff->fresh())->get(route('admin.operations'))->assertForbidden();
        $this->flushSession();
        $this->actingAs($admin)->post(route('admin.team.update', $staff), ['action' => 'restore'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs($staff->fresh())->get(route('admin.team.index'))->assertOk();
        $this->post(route('admin.logout'));
        $this->post($url, $this->credentials())->assertSessionHasErrors('invitation');
    }

    public function test_revoked_expired_and_foreign_portal_invitations_cannot_be_accepted(): void
    {
        Notification::fake();
        $admin = $this->actor(Role::AccessAdministrator);
        $this->actingAs($admin)->post(route('admin.team.invite'), ['email' => 'expired@example.test', 'role' => 'supplier_reviewer']);
        $url = session('invitation_url');
        $invitation = WorkspaceInvitation::sole();
        $this->post(route('admin.team.revoke', $invitation))->assertSessionHasNoErrors();
        $this->post(route('admin.logout'));
        $this->post($url, $this->credentials())->assertSessionHasErrors('invitation');
        $invitation->update(['revoked_at' => null, 'expires_at' => now()->subMinute()]);
        $this->post($url, $this->credentials())->assertSessionHasErrors('invitation');
        $this->post(str_replace('/admin/', '/supplier/', $url), $this->credentials())->assertNotFound();
        $this->assertDatabaseMissing('users', ['email' => 'expired@example.test']);
    }

    public function test_supplier_member_can_operate_only_their_business_and_not_manage_access_or_applications(): void
    {
        Notification::fake();
        $product = $this->listing();
        $owner = $product->supplier->owner;
        $other = $this->listing();
        $this->actingAs($owner)->post(route('supplier.team.invite'), ['email' => 'operator@example.test', 'role' => 'supplier'])->assertSessionHasNoErrors();
        $url = session('invitation_url');
        $this->post(route('supplier.logout'));
        $this->post($url, $this->credentials())->assertRedirect(route('supplier.home'));
        $member = User::where('email', 'operator@example.test')->sole();
        $this->assertSame($product->supplier_id, $member->supplier()->first()->id);
        $this->get(route('supplier.products.index'))->assertOk()->assertSee($product->name);
        $this->get(route('supplier.products.edit', $product))->assertOk();
        $this->get(route('supplier.products.edit', $other))->assertForbidden();
        $this->get(route('supplier.team.index'))->assertForbidden();
        $this->get(route('supplier.application.edit'))->assertForbidden();
        $this->flushSession();
        $buyer = $this->actor(Role::Buyer);
        $this->actingAs($buyer);
        $confirmation = $this->post(route('buyer.orders.review', $product), ['quantity' => 50, 'market' => 'Lagos'])->viewData('confirmation');
        $this->post(route('buyer.orders.store', $product), ['confirmation' => $confirmation]);
        $order = DirectOrder::sole();
        $this->flushSession();
        $this->actingAs($member)->post(route('supplier.orders.decide', $order), ['decision' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $order->fresh()->status);
        $this->flushSession();
        $this->actingAs($other->supplier->owner)->post(route('supplier.team.update', $member), ['action' => 'suspend'])->assertNotFound();
        $this->flushSession();
        $this->actingAs($owner)->post(route('supplier.team.update', $member), ['action' => 'suspend'])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->actingAs($member->fresh())->get(route('supplier.orders.show', $order))->assertForbidden();
    }

    public function test_cart_checks_all_offers_atomically_and_duplicate_submission_creates_no_extra_orders(): void
    {
        $a = $this->listing();
        $b = $this->listing();
        $this->flushSession();
        $buyer = $this->actor(Role::Buyer);
        $this->actingAs($buyer);
        foreach ([$a, $b] as $product) {
            $this->post(route('buyer.cart.save', $product), ['quantity' => 50, 'market' => 'Lagos', 'fulfillment' => 'pickup'])->assertSessionHasNoErrors();
        }
        $this->get(route('buyer.cart.index'))->assertOk()->assertSee($a->name)->assertSee($b->name);
        $confirmation = $this->post(route('buyer.cart.review'))->assertOk()->viewData('confirmation');
        $b->increment('price_minor');
        $this->post(route('buyer.cart.store'), ['confirmation' => $confirmation, 'consent' => 1])->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('direct_orders', 0);
        $confirmation = $this->post(route('buyer.cart.review'))->assertOk()->viewData('confirmation');
        $this->actingAs($this->actor(Role::Buyer))->post(route('buyer.cart.store'), ['confirmation' => $confirmation, 'consent' => 1])->assertForbidden();
        $this->actingAs($buyer);
        $this->post(route('buyer.cart.store'), ['confirmation' => $confirmation])->assertSessionHasErrors('consent');
        $this->post(route('buyer.cart.store'), ['confirmation' => $confirmation, 'consent' => 1])->assertSessionHasNoErrors();
        $this->post(route('buyer.cart.store'), ['confirmation' => $confirmation, 'consent' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('direct_orders', 2);
        $this->assertSame(500, $a->fresh()->stock_quantity);
        $this->get(route('buyer.cart.index'))->assertSee('Your cart is empty');
    }

    public function test_cart_rejects_unpublished_items_and_bad_quantities_and_keeps_editable_items(): void
    {
        $product = $this->listing();
        $this->actingAs($this->actor(Role::Buyer));
        $this->post(route('buyer.cart.save', $product), ['quantity' => 1, 'market' => 'Unknown', 'fulfillment' => 'delivery'])->assertSessionHasErrors(['quantity', 'market', 'fulfillment', 'delivery_address']);
        $this->post(route('buyer.cart.save', $product), ['quantity' => 50, 'market' => 'Lagos', 'fulfillment' => 'pickup'])->assertSessionHasNoErrors();
        $product->update(['status' => 'paused']);
        $this->post(route('buyer.cart.review'))->assertSessionHasErrors('cart');
        $this->get(route('buyer.cart.index'))->assertOk()->assertSee('Material unavailable');
        $this->post(route('buyer.cart.save', $product), ['action' => 'remove'])->assertSessionHasNoErrors();
        $this->post(route('buyer.cart.review'))->assertSessionHasErrors('cart');
    }

    public function test_guided_search_filters_approved_products_and_ranks_reference_photos(): void
    {
        Storage::fake('local');
        $product = $this->listing();
        $hidden = $this->listing();
        $hidden->update(['status' => 'draft']);
        $image = UploadedFile::fake()->image('cement.jpg', 80, 80);
        $path = $image->store('products', 'local');
        $product->images()->create(['path' => $path, 'mime_type' => 'image/jpeg', 'alt' => 'Cement', 'sort_order' => 0, 'size' => 100]);
        $this->get(route('search.guided'))->assertOk();
        $this->post(route('search.guided.submit'), ['category' => 'cement', 'market' => 'Lagos', 'quantity' => 50])->assertOk()->assertSee($product->name)->assertDontSee($hidden->name);
        $this->post(route('search.guided.submit'), ['market' => ' lagos ', 'quantity' => 50])->assertOk()->assertSee($product->name)->assertDontSee($hidden->name);
        $this->post(route('search.guided.submit'), ['market' => 'Unknown'])->assertOk()->assertSee('No matching materials');
        $result = $this->post(route('search.guided.submit'), ['category' => 'cement', 'photo' => UploadedFile::fake()->image('reference.jpg', 80, 80)])->assertOk();
        $this->assertSame($product->id, $result->viewData('products')->first()->id);
        $this->post(route('search.guided.submit'), ['photo' => UploadedFile::fake()->create('bad.svg', 1, 'image/svg+xml')])->assertSessionHasErrors('photo');
    }

    public function test_specialist_roles_access_only_their_assigned_operational_queues(): void
    {
        $matrix = [
            Role::ProcurementSpecialist->value => ['admin.material-requests.index', 'admin.pools.index'],
            Role::LogisticsCoordinator->value => ['admin.shipments.index', 'admin.disputes.index'],
            Role::FinanceInitiator->value => ['admin.settlements.index', 'admin.test-payments.index'],
            Role::FinanceApprover->value => ['admin.settlements.index'],
        ];
        $routes = ['admin.material-requests.index', 'admin.pools.index', 'admin.shipments.index', 'admin.disputes.index', 'admin.settlements.index', 'admin.test-payments.index', 'admin.team.index', 'admin.products.index'];
        foreach ($matrix as $role => $allowed) {
            $this->flushSession();
            $user = $this->actor(Role::from($role));
            $this->actingAs($user)->get(route('admin.operations'))->assertOk();
            foreach ($routes as $route) {
                $this->get(route($route))->assertStatus(in_array($route, $allowed, true) ? 200 : 403);
            }
            $user->forceFill(['access_disabled_at' => now()])->save();
            $this->actingAs($user)->get(route('admin.operations'))->assertForbidden();
        }
    }

    private function credentials(): array
    {
        return ['name' => 'New teammate', 'password' => 'Local-test-pass-2026!', 'password_confirmation' => 'Local-test-pass-2026!'];
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }

    private function listing(): Product
    {
        $supplier = Supplier::factory()->create(['owner_id' => $this->actor(Role::Supplier)->id, 'status' => 'approved', 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos']]);

        return Product::factory()->create(['name' => fake()->unique()->words(4, true), 'supplier_id' => $supplier->id, 'status' => 'published', 'published_at' => now(), 'minimum_quantity' => 50]);
    }
}
