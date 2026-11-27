<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SupplierFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return ['owner_id' => User::factory(), 'name' => $name, 'business_key' => Supplier::businessKey($name), 'status' => 'draft', 'source' => 'self_application', 'country' => 'Nigeria', 'registration_reference' => fake()->unique()->bothify('RC-######'), 'materials' => ['cement'], 'markets' => ['Lagos'], 'capacity' => '2000 bags monthly', 'evidence_notes' => 'Registry and plant evidence supplied for manual checks.'];
    }
}
