<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Catalog;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MarketplaceFoundationTest extends TestCase
{
    use RefreshDatabase;

    private function product(array $attributes = [], string $supplierStatus = 'approved'): Product
    {
        $supplier = Supplier::create(['name' => 'Fixture supplier', 'status' => $supplierStatus, 'approved_materials' => ['cement', 'steel', 'aggregates'], 'approved_markets' => ['Lagos']]);

        return Product::create(array_merge([
            'supplier_id' => $supplier->id, 'slug' => fake()->unique()->slug(), 'name' => 'Cement fixture',
            'category' => 'cement', 'description' => 'Fixture specification', 'specification' => 'Grade 42.5',
            'served_markets' => ['Lagos'], 'unit' => 'bag', 'price_minor' => 760000, 'location' => 'Lagos', 'status' => 'published', 'published_at' => now(),
        ], $attributes));
    }

    public function test_only_eligible_published_listings_are_visible_in_catalog_and_direct_urls(): void
    {
        $visible = $this->product(['name' => 'Available cement']);
        $hidden = [
            $this->product(['name' => 'Draft material', 'status' => 'draft']),
            $this->product(['name' => 'Pending material', 'status' => 'review']),
            $this->product(['name' => 'Future material', 'published_at' => now()->addDay()]),
            $this->product(['name' => 'Suspended supplier material'], 'suspended'),
            $this->product(['name' => 'Unapproved supplier material'], 'submitted'),
        ];
        $page = $this->get('/')->assertOk()->assertSee($visible->name);
        foreach ($hidden as $product) {
            $page->assertDontSee($product->name);
            $this->get(route('products.show', $product->slug))->assertNotFound();
        }
        $this->get(route('products.show', $visible->slug))->assertOk()->assertSee('₦7,600');
    }

    public function test_search_category_and_reset_use_persisted_products(): void
    {
        $this->product(['name' => 'Portland limestone cement']);
        $this->product(['name' => 'Steel reinforcement', 'category' => 'steel']);
        Livewire::test(Catalog::class)->set('search', 'Portland')->assertSee('Portland limestone cement')->assertDontSee('Steel reinforcement')
            ->set('search', '')->set('category', 'steel')->assertSee('Steel reinforcement')->assertDontSee('Portland limestone cement')
            ->call('clearFilters')->assertSet('search', '')->assertSet('category', '')->assertSee('Portland limestone cement');
    }

    public function test_valid_buyer_login_ignores_submitted_role_and_denies_other_workspaces(): void
    {
        $user = User::factory()->create(['email' => 'buyer@example.test', 'buyer_onboarded_at' => now()]);
        $user->roleAssignments()->create(['role' => Role::Buyer]);
        $this->post('/buyer/sign-in', ['email' => $user->email, 'password' => 'password', 'role' => 'access_administrator'])->assertRedirect('/buyer');
        $this->assertAuthenticatedAs($user);
        $this->get('/buyer')->assertOk();
        $this->get('/supplier')->assertForbidden();
        $this->get('/admin')->assertForbidden();
        $this->assertDatabaseHas('audit_events', ['actor_id' => $user->id, 'action' => 'session.started']);
    }

    public function test_correct_password_cannot_enter_wrong_workspace(): void
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => Role::Supplier]);
        $this->post('/admin/sign-in', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_staff_permission_comes_from_stored_assignment(): void
    {
        $user = User::factory()->create();
        $assignment = $user->roleAssignments()->create(['role' => Role::SupplierReviewer]);
        $this->actingAs($user)->get('/admin')->assertRedirect('/admin/suppliers');
        $assignment->delete();
        $this->get('/admin')->assertForbidden();
    }

    public function test_multiple_explicit_memberships_allow_only_their_workspaces(): void
    {
        $user = User::factory()->create(['buyer_onboarded_at' => now()]);
        $user->roleAssignments()->create(['role' => Role::Buyer]);
        $user->roleAssignments()->create(['role' => Role::Supplier]);
        $this->actingAs($user)->get('/buyer')->assertOk();
        $this->get('/supplier')->assertRedirect('/supplier/application');
        $this->get('/admin')->assertForbidden();
    }

    public function test_failed_logins_are_throttled_across_workspace_routes(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/buyer/sign-in', ['email' => 'unknown@example.test', 'password' => 'incorrect'])->assertSessionHasErrors('email');
        }
        $response = $this->post('/supplier/sign-in', ['email' => 'unknown@example.test', 'password' => 'incorrect']);
        $response->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Too many attempts.', session('errors')->first('email'));
    }

    public function test_logout_ends_access_to_protected_pages(): void
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => Role::Buyer]);
        $this->actingAs($user)->post('/buyer/sign-out')->assertRedirect('/buyer/sign-in');
        $this->assertGuest();
        $this->get('/buyer')->assertRedirect('/buyer/sign-in');
    }
}
