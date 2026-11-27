<?php

namespace Database\Factories;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SupplierInvitationFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return ['business_name' => $name, 'business_key' => Supplier::businessKey($name), 'contact_name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'token_hash' => hash('sha256', fake()->uuid()), 'status' => 'invited', 'expires_at' => now()->addDays(7), 'created_by' => User::factory()];
    }
}
