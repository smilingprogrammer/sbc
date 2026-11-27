<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaterialRequest extends Model
{
    protected $guarded = ['id', 'status'];

    protected function casts(): array
    {
        return ['needed_on' => 'date', 'accepted_at' => 'datetime', 'accepted_terms' => 'array'];
    }

    public function matches(): HasMany
    {
        return $this->hasMany(SourcingMatch::class);
    }

    public function selectedQuote(): BelongsTo
    {
        return $this->belongsTo(SourcingQuote::class);
    }

    public function updates(): HasMany
    {
        return $this->hasMany(MaterialRequestUpdate::class);
    }
}
