<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TestSettlementEntry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['history' => 'array', 'amount_minor' => 'integer'];
    }
}
