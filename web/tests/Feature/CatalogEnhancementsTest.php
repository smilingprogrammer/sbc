<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Livewire\Catalog;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogEnhancementsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function actor(Role $role = Role::Supplier): User
    {
        $u = User::factory()->create();
        $u->roleAssignments()->create(['role' => $role]);

        return $u;
    }

    private function supplier(): Supplier
    {
        return Supplier::factory()->create(['owner_id' => $this->actor()->id, 'status' => 'approved', 'approved_materials' => ['cement', 'steel'], 'approved_markets' => ['Lagos']]);
    }

    private function data(array $changes = []): array
    {
        return array_merge(['revision' => 0, 'name' => 'Tiered cement', 'category' => 'cement', 'specification' => 'Grade 32.5R 50kg', 'description' => 'Cement for masonry.', 'unit' => 'bag', 'price' => '6500.25', 'minimum_quantity' => 50, 'stock_quantity' => 1000, 'dispatch_days' => 2, 'location' => 'Ikeja', 'markets_text' => 'Lagos', 'tiers' => [['minimum_quantity' => 100, 'price' => '6300.15'], ['minimum_quantity' => 200, 'price' => '6000']]], $changes);
    }

    private function published(array $changes = []): Product
    {
        return Product::factory()->create(array_merge(['supplier_id' => $this->supplier()->id, 'status' => 'published', 'published_at' => now(), 'minimum_quantity' => 50, 'price_minor' => 650025, 'price_tiers' => [['minimum_quantity' => 100, 'price_minor' => 630015], ['minimum_quantity' => 200, 'price_minor' => 600000]]], $changes));
    }

    public function test_quantity_tiers_use_exact_money_and_apply_to_the_whole_quantity(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner)->post('/supplier/products', $this->data())->assertSessionHasNoErrors();
        $p = Product::firstOrFail();
        $this->assertNull($p->unitPriceForQuantity(49));
        $this->assertSame(650025, $p->unitPriceForQuantity(50));
        $this->assertSame(650025, $p->unitPriceForQuantity(99));
        $this->assertSame(630015, $p->unitPriceForQuantity(100));
        $this->assertSame(630015, $p->unitPriceForQuantity(199));
        $this->assertSame(600000, $p->unitPriceForQuantity(200));
        $this->assertSame(63001500, $p->goodsTotalForQuantity(100));
        $this->get(route('supplier.products.edit', $p))->assertOk()->assertSee('Quantity discounts')->assertSee('6,300.15');
    }

    public function test_tiers_require_increasing_quantities_and_decreasing_positive_prices(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner);
        foreach ([[['minimum_quantity' => 50, 'price' => '6000']], [['minimum_quantity' => 100, 'price' => '7000']], [['minimum_quantity' => 100, 'price' => '6000'], ['minimum_quantity' => 100, 'price' => '5900']], [['minimum_quantity' => 200, 'price' => '6000'], ['minimum_quantity' => 100, 'price' => '5900']]] as $tiers) {
            $this->post('/supplier/products', $this->data(['tiers' => $tiers]))->assertSessionHasErrors();
        }
        foreach (['0', '-1', '1e4', '2.222'] as $price) {
            $this->post('/supplier/products', $this->data(['tiers' => [['minimum_quantity' => 100, 'price' => $price]]]))->assertSessionHasErrors('tiers.0.price');
        }
        $this->assertDatabaseCount('products', 0);
    }

    public function test_blank_tiers_are_optional_and_can_be_cleared(): void
    {
        $s = $this->supplier();
        $p = Product::factory()->create(['supplier_id' => $s->id, 'price_tiers' => [['minimum_quantity' => 100, 'price_minor' => 600000]]]);
        $this->actingAs($s->owner)->post(route('supplier.products.update', $p), $this->data(['tiers' => [['minimum_quantity' => '', 'price' => '']]]))->assertSessionHasNoErrors();
        $this->assertSame([], $p->fresh()->price_tiers);
        $this->post(route('supplier.products.update', $p), $this->data(['revision' => 1, 'tiers' => [['minimum_quantity' => 100, 'price' => '']]]))->assertSessionHasErrors('tiers.0.price');
    }

    public function test_uploaded_photos_are_reencoded_and_have_guarded_thumbnails(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner)->post('/supplier/products', $this->data(['images' => [UploadedFile::fake()->image('front.jpg', 2000, 1000)], 'image_alt' => 'Front cement bag']))->assertSessionHasNoErrors();
        $p = Product::firstOrFail();
        $image = $p->images->first();
        $this->assertSame('image/webp', $image->mime_type);
        $this->assertSame(1800, $image->width);
        $this->assertSame(900, $image->height);
        $this->assertSame('RIFF', substr(Storage::disk('local')->get($image->path), 0, 4));
        $this->assertSame(480, getimagesizefromstring(Storage::disk('local')->get($image->thumbnail_path))[0]);
        $this->get(route('supplier.products.image', ['image' => $image, 'size' => 'thumb']))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(route('products.image', ['image' => $image, 'size' => 'thumb']))->assertNotFound();
        $p->update(['status' => 'published', 'published_at' => now()]);
        $this->get(route('products.image', ['image' => $image, 'size' => 'thumb']))->assertOk();
        $p->supplier->update(['status' => 'suspended']);
        $this->get(route('products.image', ['image' => $image, 'size' => 'thumb']))->assertNotFound();
    }

    public function test_main_image_order_and_descriptions_persist_and_increment_revision(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner)->post('/supplier/products', $this->data(['images' => [UploadedFile::fake()->image('one.png'), UploadedFile::fake()->image('two.png'), UploadedFile::fake()->image('three.png')]]))->assertSessionHasNoErrors();
        $p = Product::firstOrFail();
        $ids = $p->images->pluck('id')->all();
        $this->post(route('supplier.products.images.update', [$p, $ids[2]]), ['revision' => 1, 'action' => 'main', 'alt' => 'Third photo as main'])->assertSessionHasNoErrors();
        $this->assertSame([$ids[2], $ids[0], $ids[1]], $p->images()->pluck('id')->all());
        $this->assertSame('Third photo as main', $p->images()->first()->alt);
        $this->post(route('supplier.products.images.update', [$p, $ids[0]]), ['revision' => 2, 'action' => 'later', 'alt' => 'Side view'])->assertSessionHasNoErrors();
        $this->assertSame([$ids[2], $ids[1], $ids[0]], $p->images()->pluck('id')->all());
        $this->post(route('supplier.products.images.update', [$p, $ids[0]]), ['revision' => 2, 'action' => 'main', 'alt' => 'Stale edit'])->assertSessionHasErrors('revision');
        $p->update(['status' => 'published', 'published_at' => now()]);
        $this->get(route('products.show', $p->slug))->assertOk()->assertSee('Third photo as main');
        $this->post(route('supplier.products.images.update', [$p, $ids[0]]), ['revision' => 3, 'action' => 'main', 'alt' => 'Published edit'])->assertForbidden();
    }

    public function test_other_suppliers_cannot_reorder_photos_or_read_technical_documents(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner)->post('/supplier/products', $this->data(['images' => [UploadedFile::fake()->image('photo.png')], 'technical_documents' => [UploadedFile::fake()->create('datasheet.pdf', 10, 'application/pdf')]]))->assertSessionHasNoErrors();
        $p = Product::firstOrFail();
        $image = $p->images->first();
        $doc = $p->documents->first();
        $this->actingAs($this->supplier()->owner);
        $this->post(route('supplier.products.images.update', [$p, $image->id]), ['revision' => 1, 'action' => 'describe', 'alt' => 'Not mine'])->assertForbidden();
        $this->get(route('supplier.products.documents.download', $doc->id))->assertForbidden();
        $this->post(route('supplier.products.documents.remove', [$p, $doc->id]), ['revision' => 1])->assertForbidden();
    }

    public function test_technical_documents_are_private_even_after_publication_and_retained_in_history(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner)->post('/supplier/products', $this->data(['technical_documents' => [UploadedFile::fake()->create('private-datasheet.pdf', 10, 'application/pdf')]]))->assertSessionHasNoErrors();
        $p = Product::firstOrFail();
        $doc = $p->documents->first();
        $this->get(route('supplier.products.documents.download', $doc->id))->assertOk()->assertDownload('private-datasheet.pdf');
        $reviewer = $this->actor(Role::SupplierReviewer);
        $this->actingAs($reviewer)->get(route('admin.products.show', $p))->assertOk()->assertSee('private-datasheet.pdf');
        $this->get(route('admin.products.documents.download', $doc->id))->assertOk();
        $p->update(['status' => 'published', 'published_at' => now()]);
        $this->actingAs($this->actor(Role::Buyer))->get(route('products.show', $p->slug))->assertOk()->assertDontSee('private-datasheet.pdf')->assertDontSee('/product-documents/');
        $this->get(route('supplier.products.documents.download', $doc->id))->assertForbidden();
        $p->update(['status' => 'draft']);
        $this->actingAs($s->owner)->post(route('supplier.products.documents.remove', [$p, $doc->id]), ['revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, $p->documents()->count());
        Storage::disk('local')->assertExists($doc->path);
        $this->actingAs($reviewer)->get(route('admin.products.show', $p))->assertSee('Archived from current listing');
        $this->get(route('admin.products.documents.download', $doc->id))->assertOk();
    }

    public function test_technical_limits_and_invalid_submission_roll_back_all_files(): void
    {
        $s = $this->supplier();
        $this->actingAs($s->owner);
        $this->post('/supplier/products', $this->data(['technical_documents' => [UploadedFile::fake()->create('payload.html', 1, 'text/html')]]))->assertSessionHasErrors('technical_documents.0');
        $this->post('/supplier/products', $this->data(['intent' => 'submit', 'markets_text' => 'Ogun', 'images' => [UploadedFile::fake()->image('valid.png')], 'technical_documents' => [UploadedFile::fake()->create('datasheet.pdf', 1, 'application/pdf')]]))->assertSessionHasErrors('intent');
        $this->assertDatabaseCount('products', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_comparison_applies_quantity_tiers_minimums_and_market_scope(): void
    {
        $a = $this->published(['name' => 'Supplier A cement']);
        $b = $this->published(['name' => 'Supplier B cement', 'price_minor' => 680000]);
        $this->get(route('products.compare', ['products' => [$a->id, $b->id], 'quantity' => 100]))->assertOk()->assertSee('Supplier A cement')->assertSee('Supplier B cement')->assertSee('₦6,300.15')->assertSee('₦630,015')->assertSee('Lagos');
        $this->get(route('products.compare', ['products' => [$a->id, $b->id], 'quantity' => 10]))->assertOk()->assertSee('Below minimum order');
        $b->supplier->update(['approved_markets' => ['Ogun']]);
        $this->get(route('products.compare', ['products' => [$a->id, $b->id]]))->assertRedirect(route('products.compare'))->assertSessionHasErrors('products');
    }

    public function test_comparison_does_not_treat_different_units_as_equivalent(): void
    {
        $a = $this->published();
        $b = $this->published(['unit' => 'tonne']);
        $this->get(route('products.compare', ['products' => [$a->id, $b->id], 'quantity' => 100]))->assertOk()->assertSee('different categories, units or currencies')->assertDontSee('₦630,015');
    }

    public function test_comparison_rejects_hidden_duplicate_malformed_and_excessive_selections(): void
    {
        $a = $this->published();
        $b = $this->published(['status' => 'draft']);
        foreach ([[$a->id, $b->id], [$a->id, $a->id], [$a->id, 99999], [$a->id], [$a->id, 2, 3, 4], ['bad', $a->id]] as $ids) {
            $this->get(route('products.compare', ['products' => $ids]))->assertRedirect(route('products.compare'))->assertSessionHasErrors();
        }
        $this->get(route('products.compare'))->assertOk()->assertSee('Choose materials to compare');
        $this->get(route('products.compare', ['products' => [$a->id, 99999], 'quantity' => 0]))->assertRedirect(route('products.compare'));
    }

    public function test_livewire_selection_caps_three_and_excludes_unavailable_items(): void
    {
        $items = [];
        for ($i = 0; $i < 4; $i++) {
            $items[] = $this->published(['name' => 'Selected material '.$i]);
        }
        Livewire::test(Catalog::class)->set('comparison', array_map(fn ($p) => (string) $p->id, $items))->assertHasErrors('comparison')->assertSet('comparison', array_map(fn ($p) => (string) $p->id, array_slice($items, 0, 3)));
        $items[0]->update(['status' => 'draft']);
        Livewire::test(Catalog::class)->set('comparison', [(string) $items[0]->id, (string) $items[1]->id])->assertSee('1 of 3 selected')->assertDontSee('Selected material 0');
    }

    public function test_extreme_estimates_do_not_overflow_integer_money(): void
    {
        $p = $this->published(['price_minor' => 99999999999, 'price_tiers' => []]);
        $this->assertNull($p->goodsTotalForQuantity(100000000));
        $this->assertSame('₦9,007,199,254,740,993.01', $p->formattedPrice(900719925474099301));
        $this->assertSame(4999999999950, $p->goodsTotalForQuantity(50));
    }
}
