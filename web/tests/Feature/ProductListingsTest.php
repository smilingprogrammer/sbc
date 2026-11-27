<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductListingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function actor(Role $role): User
    {
        $u = User::factory()->create();
        $u->roleAssignments()->create(['role' => $role]);

        return $u;
    }

    private function supplier(string $status = 'approved'): Supplier
    {
        return Supplier::factory()->create(['owner_id' => $this->actor(Role::Supplier)->id, 'status' => $status, 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos']]);
    }

    private function data(array $changes = []): array
    {
        return array_merge(['revision' => 0, 'name' => 'Portland cement 50kg', 'category' => 'cement', 'description' => 'Bagged cement for masonry and rendering.', 'specification' => 'Grade 32.5R, 50kg', 'unit' => 'bag', 'price' => '6500.25', 'minimum_quantity' => 50, 'stock_quantity' => 1000, 'dispatch_days' => 2, 'location' => 'Ikeja depot', 'markets_text' => 'Lagos', 'image_alt' => 'Front of a 50kg cement bag'], $changes);
    }

    private function product(Supplier $supplier, string $status = 'draft'): Product
    {
        $p = Product::factory()->create(['supplier_id' => $supplier->id, 'status' => $status]);
        $path = 'products/'.$p->id.'/sample.png';
        $file = UploadedFile::fake()->image('sample.png');
        Storage::disk('local')->put($path, file_get_contents($file->path()));
        $p->images()->create(['path' => $path, 'mime_type' => 'image/png', 'size' => 100, 'alt' => 'Cement bag']);

        return $p;
    }

    private function confirm(User $reviewer, Product $p, string $action = 'publish'): void
    {
        $this->actingAs($reviewer)->post(route('admin.products.preview', $p), ['revision' => $p->fresh()->revision, 'action' => $action, 'reason' => 'Checked specifications, scope and product photos.'])->assertRedirect(route('admin.products.confirmation', $p));
        $pending = session('product_decisions.'.$p->id);
        $this->get(route('admin.products.confirmation', $p))->assertOk();
        $this->post(route('admin.products.confirm', $p), ['token' => $pending['token']])->assertRedirect(route('admin.products.show', $p));
    }

    public function test_private_drafts_ignore_forged_approval_and_owner_fields(): void
    {
        $s = $this->supplier('under_review');
        $this->actingAs($s->owner)->get('/supplier/products/create')->assertOk();
        $this->post('/supplier/products', $this->data(['images' => [UploadedFile::fake()->image('cement.png')], 'status' => 'published', 'supplier_id' => 999]))->assertSessionHasNoErrors();
        $p = Product::firstOrFail();
        $this->assertSame('draft', $p->status);
        $this->assertSame($s->id, $p->supplier_id);
        $this->assertSame(650025, $p->price_minor);
        $this->get(route('supplier.products.edit', $p))->assertOk();
        $this->get(route('supplier.products.image', $p->images->first()))->assertOk();
        $this->get(route('products.show', $p->slug))->assertNotFound();
        $this->get(route('products.image', $p->images->first()))->assertNotFound();
        $this->post(route('supplier.products.action', $p), ['revision' => $p->revision, 'action' => 'submit'])->assertSessionHasErrors('action');
    }

    public function test_submission_review_publication_and_pause_are_separate(): void
    {
        $s = $this->supplier();
        $p = $this->product($s);
        $r = $this->actor(Role::SupplierReviewer);
        $this->actingAs($s->owner)->post(route('supplier.products.action', $p), ['revision' => 0, 'action' => 'submit'])->assertSessionHasNoErrors();
        $this->assertSame('under_review', $p->fresh()->status);
        $this->get(route('products.show', $p->slug))->assertNotFound();
        $this->actingAs($r)->get(route('admin.products.index'))->assertOk();
        $this->get(route('admin.products.show', $p))->assertOk();
        $this->confirm($r, $p);
        $this->get(route('products.show', $p->slug))->assertOk();
        $this->get(route('products.image', $p->images->first()))->assertOk();
        $this->actingAs($s->owner)->post(route('supplier.products.update', $p), $this->data(['revision' => $p->fresh()->revision]))->assertForbidden();
        $this->post(route('supplier.products.action', $p), ['revision' => $p->fresh()->revision, 'action' => 'pause'])->assertSessionHasNoErrors();
        $this->get(route('products.show', $p->slug))->assertNotFound();
        $this->get(route('products.image', $p->images->first()))->assertNotFound();
        $this->post(route('supplier.products.update', $p), $this->data(['revision' => $p->fresh()->revision, 'price' => '7000']))->assertSessionHasNoErrors();
        $this->assertSame('draft', $p->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['subject_type' => 'product', 'subject_id' => $p->id, 'action' => 'product.publish', 'actor_id' => $r->id]);
    }

    public function test_corrections_can_be_edited_and_resubmitted(): void
    {
        $s = $this->supplier();
        $p = $this->product($s, 'under_review');
        $this->confirm($this->actor(Role::SupplierReviewer), $p, 'request_information');
        $this->actingAs($s->owner)->get(route('supplier.products.edit', $p))->assertOk()->assertSee('Checked specifications');
        $this->post(route('supplier.products.update', $p), $this->data(['revision' => $p->fresh()->revision, 'specification' => 'Corrected specification']))->assertSessionHasNoErrors();
        $this->post(route('supplier.products.action', $p), ['revision' => $p->fresh()->revision, 'action' => 'submit'])->assertSessionHasNoErrors();
        $this->assertSame('under_review', $p->fresh()->status);
    }

    public function test_missing_images_and_out_of_scope_markets_or_categories_block_submission(): void
    {
        $s = $this->supplier();
        $p = Product::factory()->create(['supplier_id' => $s->id]);
        $this->actingAs($s->owner)->post(route('supplier.products.action', $p), ['revision' => 0, 'action' => 'submit'])->assertSessionHasErrors('action');
        $p = $this->product($s);
        $p->update(['served_markets' => ['Lagos', 'Ogun']]);
        $this->post(route('supplier.products.action', $p), ['revision' => 0, 'action' => 'submit'])->assertSessionHasErrors('action');
        $p->update(['served_markets' => ['Lagos'], 'category' => 'steel']);
        $this->post(route('supplier.products.action', $p), ['revision' => 0, 'action' => 'submit'])->assertSessionHasErrors('action');
    }

    public function test_scope_reduction_or_suspension_hides_catalog_detail_and_images(): void
    {
        $s = $this->supplier();
        $p = $this->product($s, 'published');
        $p->update(['published_at' => now()]);
        $this->get('/')->assertSee($p->name);
        foreach ([['approved_markets' => ['Ogun']], ['approved_markets' => ['Lagos'], 'approved_materials' => ['steel']], ['approved_materials' => ['cement'], 'status' => 'suspended']] as $changes) {
            $s->update($changes);
            $this->get('/')->assertDontSee($p->name);
            $this->get(route('products.show', $p->slug))->assertNotFound();
            $this->get(route('products.image', $p->images->first()))->assertNotFound();
        }
    }

    public function test_other_suppliers_buyers_access_admins_and_self_review_are_denied(): void
    {
        $s = $this->supplier();
        $p = $this->product($s, 'under_review');
        $other = $this->supplier();
        $this->actingAs($other->owner)->get(route('supplier.products.edit', $p))->assertForbidden();
        $this->get(route('supplier.products.image', $p->images->first()))->assertForbidden();
        $this->post(route('supplier.products.update', $p), $this->data())->assertForbidden();
        foreach ([Role::Buyer, Role::AccessAdministrator] as $role) {
            $this->actingAs($this->actor($role))->get(route('admin.products.index'))->assertForbidden();
            $this->post(route('admin.products.preview', $p), ['revision' => 0, 'action' => 'publish', 'reason' => 'Unauthorized decision attempt.'])->assertForbidden();
        }
        $s->owner->roleAssignments()->create(['role' => Role::SupplierReviewer]);
        $this->actingAs($s->owner)->post(route('admin.products.preview', $p), ['revision' => 0, 'action' => 'publish', 'reason' => 'Self approval should not work.'])->assertForbidden();
    }

    public function test_stale_edits_removal_and_decisions_and_replays_fail(): void
    {
        $s = $this->supplier();
        $p = $this->product($s);
        $this->actingAs($s->owner)->post(route('supplier.products.update', $p), $this->data())->assertSessionHasNoErrors();
        $this->post(route('supplier.products.update', $p), $this->data())->assertSessionHasErrors('revision');
        $this->post(route('supplier.products.images.remove', [$p, $p->images->first()->id]), ['revision' => 0])->assertSessionHasErrors('revision');
        $p->update(['status' => 'under_review']);
        $r = $this->actor(Role::SupplierReviewer);
        $this->actingAs($r)->post(route('admin.products.preview', $p), ['revision' => $p->fresh()->revision, 'action' => 'publish', 'reason' => 'Checked listing for publication.']);
        $pending = session('product_decisions.'.$p->id);
        $p->increment('revision');
        $this->post(route('admin.products.confirm', $p), ['token' => $pending['token']])->assertSessionHasErrors('revision');
        $this->confirm($r, $p);
        $this->post(route('admin.products.confirm', $p), ['token' => $pending['token']])->assertStatus(419);
    }

    public function test_confirmation_rechecks_supplier_status_and_token(): void
    {
        $s = $this->supplier();
        $p = $this->product($s, 'under_review');
        $this->actingAs($this->actor(Role::SupplierReviewer))->post(route('admin.products.preview', $p), ['revision' => 0, 'action' => 'publish', 'reason' => 'Checked listing for publication.']);
        $pending = session('product_decisions.'.$p->id);
        $this->post(route('admin.products.confirm', $p), ['token' => 'invalid'])->assertStatus(419);
        $s->update(['status' => 'suspended']);
        $this->post(route('admin.products.confirm', $p), ['token' => $pending['token']])->assertSessionHasErrors('action');
        $this->assertSame('under_review', $p->fresh()->status);
    }

    public function test_bad_images_and_tampered_money_are_rejected_without_writes(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner);
        foreach (['-1', '1e5', '0', '3.456', '1,000', '9999999999'] as $price) {
            $this->post('/supplier/products', $this->data(['price' => $price]))->assertSessionHasErrors('price');
        }
        $this->post('/supplier/products', $this->data(['images' => [UploadedFile::fake()->create('payload.svg', 2, 'image/svg+xml')]]))->assertSessionHasErrors('images.0');
        $this->post('/supplier/products', $this->data(['images' => [UploadedFile::fake()->image('large.jpg')->size(2049)]]))->assertSessionHasErrors('images.0');
        $this->assertDatabaseCount('products', 0);
    }

    public function test_image_archiving_and_five_image_limit_preserve_files(): void
    {
        $s = $this->supplier();
        $p = $this->product($s);
        $first = $p->images->first();
        $this->actingAs($s->owner)->post(route('supplier.products.images.remove', [$p, $first->id]), ['revision' => 0])->assertSessionHasNoErrors();
        $this->get(route('supplier.products.image', $first))->assertNotFound();
        Storage::disk('local')->assertExists($first->path);
        $files = [];
        for ($i = 0; $i < 5; $i++) {
            $files[] = UploadedFile::fake()->image('photo'.$i.'.jpg');
        } $this->post(route('supplier.products.update', $p), $this->data(['revision' => 1, 'images' => $files]))->assertSessionHasNoErrors();
        $this->post(route('supplier.products.update', $p), $this->data(['revision' => 2, 'images' => [UploadedFile::fake()->image('extra.jpg')]]))->assertSessionHasErrors('images');
        $this->assertSame(5, $p->images()->count());
        $this->assertSame(2, $p->fresh()->revision);
    }

    public function test_rejected_listing_can_be_retired_but_not_submitted_again(): void
    {
        $s = $this->supplier();
        $p = $this->product($s, 'under_review');
        $this->confirm($this->actor(Role::SupplierReviewer), $p, 'reject');
        $this->actingAs($s->owner)->post(route('supplier.products.action', $p), ['revision' => $p->fresh()->revision, 'action' => 'submit'])->assertSessionHasErrors('action');
        $this->post(route('supplier.products.action', $p), ['revision' => $p->fresh()->revision, 'action' => 'retire'])->assertSessionHasNoErrors();
        $this->assertSame('retired', $p->fresh()->status);
        $this->get(route('products.show', $p->slug))->assertNotFound();
    }
}
