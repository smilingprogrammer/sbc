<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProductPhotos;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;

class UxReviewSeeder extends Seeder
{
    public function run(): void
    {
        $database = config('database.connections.sqlite.database');
        if (! app()->environment('local') || config('database.default') !== 'sqlite' || ! str_starts_with(basename($database), 'sbc-ux-review-') || realpath(dirname($database)) !== realpath(sys_get_temp_dir())) {
            throw new \RuntimeException('UX fixtures require a separate sbc-ux-review- SQLite database in the system temporary directory.');
        }
        foreach (['buyer' => Role::Buyer, 'supplier' => Role::Supplier, 'reviewer' => Role::SupplierReviewer, 'admin' => Role::AccessAdministrator, 'supplier2' => Role::Supplier] as $name => $role) {
            $user = User::firstOrCreate(['email' => $name.'@ux-review.example.test'], ['name' => 'UX Review '.ucfirst($name), 'password' => 'Local-review-2026!']);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->roleAssignments()->firstOrCreate(['role' => $role]);
        }
        $buyer = User::where('email', 'buyer@ux-review.example.test')->firstOrFail();
        $buyer->forceFill(['buyer_onboarded_at' => now()])->save();
        $buyer->buyerProfile()->firstOrCreate([], ['type' => 'individual', 'city' => 'Lagos', 'location_step_completed_at' => now()]);
        $owner = User::where('email', 'supplier@ux-review.example.test')->firstOrFail();
        $supplier = Supplier::firstOrCreate(['owner_id' => $owner->id], ['name' => 'QA Building Materials', 'status' => 'approved', 'materials' => ['cement'], 'markets' => ['Lagos'], 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos'], 'country' => 'Nigeria', 'registration_reference' => 'QA-FIXTURE-ONLY', 'capacity' => '1000 bags monthly', 'evidence_notes' => 'Synthetic QA references.']);
        $other = Supplier::firstOrCreate(['name' => 'QA Other Materials'], ['owner_id' => User::where('email', 'supplier2@ux-review.example.test')->firstOrFail()->id, 'status' => 'approved', 'materials' => ['cement'], 'markets' => ['Lagos', 'Ogun'], 'approved_materials' => ['cement'], 'approved_markets' => ['Lagos', 'Ogun']]);
        foreach ([['qa-cement-draft', 'QA Cement Draft', $supplier, 'draft', 50, 650000], ['qa-cement-a', 'QA Cement Offer A', $supplier, 'published', 50, 650025], ['qa-cement-b', 'QA Cement Offer B', $other, 'published', 100, 640000]] as [$slug,$name,$business,$state,$minimum,$price]) {
            $product = Product::firstOrCreate(['slug' => $slug], ['supplier_id' => $business->id, 'name' => $name, 'status' => $state, 'published_at' => $state === 'published' ? now() : null, 'category' => 'cement', 'description' => 'Illustrative QA product for local workflow testing.', 'specification' => 'Grade 32.5R · 50kg bag', 'unit' => 'bag', 'price_minor' => $price, 'minimum_quantity' => $minimum, 'stock_quantity' => 1000, 'dispatch_days' => 2, 'location' => 'Ikeja depot', 'served_markets' => $business->approved_markets, 'price_tiers' => $minimum === 50 ? [['minimum_quantity' => 100, 'price_minor' => 630015], ['minimum_quantity' => 200, 'price_minor' => 600000]] : [['minimum_quantity' => 200, 'price_minor' => 610000]]]);
            if (! $product->images()->exists()) {
                for ($i = 0; $i < ($state === 'draft' ? 3 : 1); $i++) {
                    $photo = app(ProductPhotos::class)->store(new UploadedFile(public_path('images/products/cement.png'), 'cement.png', 'image/png', null, true), $product->id);
                    $product->images()->create($photo + ['sort_order' => $i, 'alt' => 'Illustrative QA cement photo '.($i + 1)]);
                }
            }
        }
    }
}
