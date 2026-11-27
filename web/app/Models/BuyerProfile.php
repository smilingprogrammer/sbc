<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BuyerProfile extends Model
{
    use HasFactory;

    protected $guarded = ['id', 'user_id'];

    protected function casts(): array
    {
        return ['location_step_completed_at' => 'datetime'];
    }
}
