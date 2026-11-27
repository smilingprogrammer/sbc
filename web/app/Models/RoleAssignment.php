<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Model;

class RoleAssignment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['role' => Role::class];
    }
}
