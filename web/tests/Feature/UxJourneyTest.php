<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\VerifyEmailCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UxJourneyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
    }

    private function actor(Role $role): User
    {
        $user = User::factory()->create();
        $user->roleAssignments()->create(['role' => $role]);

        return $user;
    }

    private function details(array $changes = []): array
    {
        return array_merge(['revision' => 0, 'intent' => 'submit', 'name' => 'Journey cement', 'category' => 'cement', 'specification' => '50kg Grade 32.5R', 'description' => 'Cement for masonry and rendering.', 'unit' => 'bag', 'price' => '6500.50', 'minimum_quantity' => 50, 'stock_quantity' => 500, 'dispatch_days' => 2, 'location' => 'Ikeja', 'markets_text' => 'Lagos', 'images' => [UploadedFile::fake()->image('cement.png')]], $changes);
    }

    public function test_independent_signup_to_supplier_approval_to_product_publication_and_buyer_discovery(): void
    {
        $this->post('/supplier/register', ['name' => 'Journey supplier', 'email' => 'journey@example.test', 'password' => 'Journey-password-2026!', 'password_confirmation' => 'Journey-password-2026!'])->assertRedirect('/supplier/verify-email');
        $owner = User::where('email', 'journey@example.test')->firstOrFail();
        $code = Notification::sent($owner, VerifyEmailCode::class)->first()->code;
        $this->post('/supplier/verify-email', ['code' => $code])->assertRedirect('/supplier');
        $owner->refresh();
        $this->get('/supplier/products/create')->assertRedirect('/supplier/application');
        $this->post('/supplier/application', ['action' => 'submit', 'revision' => 0, 'name' => 'Journey Materials', 'country' => 'Nigeria', 'registration_reference' => 'UX-12345', 'materials' => ['cement'], 'markets_text' => 'Lagos', 'capacity' => '500 bags monthly', 'evidence_notes' => 'Manual business and capacity references supplied.'])->assertRedirect('/supplier/application/status');
        $supplier = $owner->supplier()->firstOrFail();
        $reviewer = $this->actor(Role::SupplierReviewer);
        $this->post('/supplier/sign-out');
        $this->actingAs($reviewer)->post(route('admin.suppliers.preview', $supplier), ['revision' => $supplier->revision, 'outcome' => 'approve', 'reason' => 'Checked business identity and evidence.', 'checks' => ['identity' => 1, 'registration' => 1, 'capability' => 1], 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos']])->assertRedirect(route('admin.suppliers.confirmation', $supplier));
        $pending = session('supplier_decisions.'.$supplier->id);
        $this->post(route('admin.suppliers.confirm', $supplier), ['token' => $pending['token']])->assertRedirect(route('admin.suppliers.show', $supplier));
        $this->post('/admin/sign-out')->assertRedirect('/admin/sign-in');
        $this->actingAs($owner)->post('/supplier/products', $this->details())->assertSessionHasNoErrors();
        $product = Product::firstOrFail();
        $this->assertSame('under_review', $product->status);
        $this->assertSame(650050, $product->price_minor);
        $this->get(route('products.show', $product->slug))->assertNotFound();
        $this->post('/supplier/sign-out')->assertRedirect('/supplier/sign-in');
        $this->actingAs($reviewer)->post(route('admin.products.preview', $product), ['revision' => $product->revision, 'action' => 'publish', 'reason' => 'Checked photos, specification and approved scope.'])->assertRedirect(route('admin.products.confirmation', $product));
        $pending = session('product_decisions.'.$product->id);
        $this->post(route('admin.products.confirm', $product), ['token' => $pending['token']])->assertRedirect(route('admin.products.show', $product));
        $this->post('/admin/sign-out')->assertRedirect('/admin/sign-in');
        $this->actingAs($this->actor(Role::Buyer))->get('/')->assertOk()->assertSee('Journey cement');
        $this->get(route('products.show', ['slug' => $product->slug, 'search' => 'Journey']))->assertOk()->assertSee('₦6,500.50')->assertSee('Served markets')->assertSee('Estimated dispatch')->assertSee(route('catalog', ['search' => 'Journey']), false);
        $this->get(route('products.image', $product->images->first()))->assertOk();
        $supplier->update(['status' => 'suspended']);
        $this->get('/')->assertDontSee('Journey cement');
        $this->get(route('products.image', $product->images->first()))->assertNotFound();
    }

    public function test_save_and_submit_includes_current_edits_and_rolls_back_on_invalid_scope(): void
    {
        $owner = $this->actor(Role::Supplier);
        $s = Supplier::factory()->create(['owner_id' => $owner->id, 'status' => 'approved', 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos']]);
        $p = Product::factory()->create(['supplier_id' => $s->id]);
        $this->actingAs($owner)->get('/supplier')->assertRedirect('/supplier/products');
        $this->actingAs($owner)->post(route('supplier.products.update', $p), $this->details(['name' => 'Current edited product', 'price' => '9000.15']))->assertSessionHasNoErrors();
        $this->assertSame('Current edited product', $p->fresh()->name);
        $this->assertSame(900015, $p->fresh()->price_minor);
        $this->assertSame('under_review', $p->fresh()->status);
        $beforeFiles = Storage::disk('local')->allFiles();
        $this->post('/supplier/products', $this->details(['markets_text' => 'Ogun']))->assertSessionHasErrors('intent');
        $this->assertDatabaseCount('products', 1);
        $this->assertSame($beforeFiles, Storage::disk('local')->allFiles());
    }

    public function test_navigation_and_new_supplier_entry_have_no_dead_ends_or_cross_portal_links(): void
    {
        $buyer = $this->actor(Role::Buyer);
        $buyer->forceFill(['buyer_onboarded_at' => now()])->save();
        $buyer->buyerProfile()->create(['type' => 'business', 'business_name' => 'Navigation builders', 'city' => 'Lagos']);
        $this->actingAs($buyer)->get('/')->assertSee('My account')->assertSee(route('buyer.home'), false)->assertDontSee('/supplier/sign-in');
        $this->get('/buyer')->assertOk()->assertSee('Navigation builders')->assertSee('Lagos')->assertSee('Edit buying profile');
        $supplier = $this->actor(Role::Supplier);
        $this->actingAs($supplier)->get('/supplier/products/create')->assertRedirect('/supplier/application');
        $this->get('/supplier/application')->assertSee('My catalog')->assertDontSee('/buyer/sign-in');
        $this->get('/supplier/products?q[]=bad')->assertRedirect('/supplier/products')->assertSessionHasErrors('q');
        $this->get('/supplier/products')->assertOk();
    }
}
