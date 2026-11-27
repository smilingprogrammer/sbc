<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderDispute extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['history' => 'array', 'proposal' => 'array', 'response_due_at' => 'datetime', 'closed_at' => 'datetime', 'held_minor' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(DirectOrder::class, 'direct_order_id');
    }
}
