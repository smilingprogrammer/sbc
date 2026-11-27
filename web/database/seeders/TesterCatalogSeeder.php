<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TesterCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Tester catalog is restricted to local and testing.');
        }

        $groups = [
            ['cement', 'Cement', 'bag', 'cement.png', 750000, 50, ['Portland limestone 32.5R', 'Portland limestone 42.5R', 'Ordinary Portland 42.5N', 'Rapid hardening 42.5R', 'General purpose 32.5N', 'Low heat 42.5N', 'Sulphate resistant 42.5N', 'Masonry binder 22.5X', 'Structural cement 52.5N', 'High strength 52.5R']],
            ['steel', 'Steel', 'tonne', 'rebar.png', 108000000, 2, ['Rebar 8mm', 'Rebar 10mm', 'Rebar 12mm', 'Rebar 16mm', 'Rebar 20mm', 'Rebar 25mm', 'Rebar 32mm', 'Rebar 40mm', 'Mild steel round 12mm', 'Mild steel round 16mm']],
            ['aggregates', 'Aggregates', 'tonne', 'aggregate.png', 1800000, 10, ['Granite 10mm', 'Granite 20mm', 'Granite 25mm', 'Granite 40mm', 'Stone dust', 'Crusher run', 'Sharp sand', 'Plaster sand', 'Laterite fill', 'Washed gravel']],
        ];

        DB::transaction(function () use ($groups): void {
            foreach ($groups as [$category, $label, $unit, $image, $basePrice, $minimum, $names]) {
                $owner = User::firstOrCreate(['email' => $category.'@catalog.example.test'], [
                    'name' => 'Demo '.$label.' Supplier', 'password' => 'Local-review-2026!',
                ]);
                $owner->forceFill(['email_verified_at' => now()])->save();
                $owner->roleAssignments()->firstOrCreate(['role' => Role::Supplier]);
                $supplier = Supplier::firstOrCreate(['owner_id' => $owner->id], [
                    'name' => 'Demo '.$label.' Supply', 'status' => 'approved', 'is_demo' => true,
                    'country' => 'Nigeria', 'materials' => [$category], 'approved_materials' => [$category],
                    'markets' => ['Lagos', 'Ogun', 'Abuja'], 'approved_markets' => ['Lagos', 'Ogun', 'Abuja'],
                    'capacity' => 'Illustrative test inventory only',
                ]);
                foreach ($names as $index => $name) {
                    $price = $basePrice + $index * intdiv($basePrice, 50);
                    Product::firstOrCreate(['slug' => 'tester-'.$category.'-'.($index + 1)], [
                        'supplier_id' => $supplier->id, 'name' => $name.' (demo)',
                        'category' => $category, 'specification' => $name.($category === 'cement' ? ' · 50 kg bag' : ($category === 'steel' ? ' · 12 m length' : ' · bulk supply')),
                        'description' => 'Illustrative testing offer. Sample prices and specifications are for product testing.',
                        'unit' => $unit, 'price_minor' => $price, 'minimum_quantity' => $minimum,
                        'stock_quantity' => $minimum * (20 + $index), 'dispatch_days' => 1 + $index % 5,
                        'location' => ['Ikeja depot', 'Ota depot', 'Abuja depot'][$index % 3],
                        'served_markets' => $index % 3 === 2 ? ['Abuja'] : ['Lagos', 'Ogun'],
                        'delivery_fee_minor' => $index % 2 === 0 ? 2500000 : null,
                        'price_tiers' => [
                            ['minimum_quantity' => $minimum * 2, 'price_minor' => intdiv($price * 97, 100)],
                            ['minimum_quantity' => $minimum * 5, 'price_minor' => intdiv($price * 94, 100)],
                        ],
                        'image_path' => 'images/products/'.$image,
                        'image_alt' => 'Illustrative '.$label.' sample image',
                        'status' => 'published', 'published_at' => now(), 'is_demo' => true,
                    ]);
                }
            }
        });
    }
}
