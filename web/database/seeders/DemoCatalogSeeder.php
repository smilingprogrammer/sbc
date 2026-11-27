<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo catalog seeding is restricted to local and testing environments.');
        }
        DB::transaction(function () {
            $supplier = Supplier::firstOrCreate(['name' => 'Apex Materials (demo)', 'is_demo' => true], ['status' => 'approved']);
            $items = [
                ['cement-50kg-grade-425', 'Portland limestone cement', 'cement', 'Grade 42.5 · 50 kg bag', 'bag', 760000, 'cement.png', 'A brown 50 kg cement bag'],
                ['rebar-16mm', 'Deformed steel rebar', 'steel', '16 mm diameter · 12 m length', 'tonne', 112000000, 'rebar.png', 'A bundle of ribbed steel reinforcement bars'],
                ['granite-20mm', 'Crushed granite aggregate', 'aggregates', '20 mm · 30-tonne truck', 'truck', 38500000, 'aggregate.png', 'A pile of crushed grey granite'],
            ];
            foreach ($items as [$slug, $name, $category, $specification, $unit, $price, $image, $alt]) {
                Product::firstOrCreate(['slug' => $slug], [
                    'supplier_id' => $supplier->id, 'name' => $name, 'category' => $category,
                    'description' => 'Illustrative material for reviewing the SBC catalog. Specification, availability and delivery will be confirmed against the selected supplier offer before purchasing.',
                    'specification' => $specification, 'unit' => $unit, 'price_minor' => $price,
                    'minimum_quantity' => 1, 'location' => 'Lagos', 'image_path' => 'images/products/'.$image,
                    'image_alt' => $alt, 'status' => 'published', 'published_at' => now(), 'is_demo' => true,
                ]);
            }
        });
    }
}
