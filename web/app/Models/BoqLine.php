<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BoqLine extends Model
{
    protected $fillable = ['material', 'specification', 'quantity', 'unit', 'estimated_unit_minor'];

    protected function casts(): array
    {
        return ['estimated_unit_minor' => 'integer', 'revision' => 'integer', 'revision_history' => 'array'];
    }
}
