<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DemandPool extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['offer' => 'array', 'target' => 'integer', 'buyer_minimum' => 'integer', 'deadline' => 'datetime', 'locked_at' => 'datetime', 'converted_at' => 'datetime'];
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(PoolContribution::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && $this->deadline->isFuture();
    }

    public function displayStatus(): string
    {
        if (in_array($this->status, ['open', 'paused', 'locked'], true) && ! $this->deadline->isFuture()) {
            return 'expired';
        }

        return $this->status;
    }
}
