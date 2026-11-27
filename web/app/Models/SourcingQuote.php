<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SourcingQuote extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['terms' => 'array', 'valid_until' => 'datetime', 'withdrawn_at' => 'datetime'];
    }

    public function sourcingMatch(): BelongsTo
    {
        return $this->belongsTo(SourcingMatch::class);
    }

    public function isAvailable(): bool
    {
        return $this->terms['request_revision'] === (int) $this->sourcingMatch->materialRequest->sourcing_revision
            && $this->withdrawn_at === null && $this->valid_until->isFuture()
            && (int) $this->sourcingMatch->quotes()->max('version') === (int) $this->version;
    }
}
