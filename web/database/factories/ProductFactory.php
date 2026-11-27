<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        return ['supplier_id' => Supplier::factory(), 'slug' => Str::uuid()->toString(), 'name' => 'Portland cement 50kg', 'category' => 'cement', 'description' => 'Bagged cement for masonry.', 'specification' => 'Grade 32.5R, 50kg', 'unit' => 'bag', 'currency' => 'NGN', 'price_minor' => 650000, 'minimum_quantity' => 1, 'stock_quantity' => 500, 'location' => 'Ikeja depot', 'served_markets' => ['Lagos'], 'dispatch_days' => 2, 'status' => 'draft'];
    }
}
