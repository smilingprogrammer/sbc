<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialRequestUpdate extends Model
{
    protected $fillable = ['actor_id', 'status', 'message'];
}
