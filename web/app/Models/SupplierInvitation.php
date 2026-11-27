<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SupplierInvitation extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    public function effectiveStatus(): string
    {
        return $this->status === 'invited' && $this->expires_at->isPast() ? 'expired' : $this->status;
    }

    public function isUsable(): bool
    {
        return $this->effectiveStatus() === 'invited';
    }
}
