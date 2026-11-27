<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PoolContribution extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'amount_minor' => 'integer', 'test_funded_at' => 'datetime'];
    }
}
