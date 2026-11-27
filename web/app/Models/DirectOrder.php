<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class DirectOrder extends Model
{
    use HasUuids;

    protected $fillable = ['id', 'buyer_id', 'supplier_id', 'product_id', 'offer'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['offer' => 'array', 'decided_at' => 'datetime', 'stock_reserved_at' => 'datetime', 'test_payment_recorded_at' => 'datetime', 'test_payment_amount_minor' => 'integer', 'stock_released_at' => 'datetime', 'handoff_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function canCancel(): bool
    {
        return ! isset($this->offer['pool_id']) && in_array($this->status, ['pending', 'accepted'], true);
    }

    public function canStartHandoff(): bool
    {
        return $this->status === 'accepted' && $this->stock_reserved_at !== null
            && in_array($this->offer['fulfillment'] ?? null, ['pickup', 'delivery'], true);
    }

    public function canConfirmReceipt(): bool
    {
        return in_array($this->status, ['ready_for_pickup', 'dispatched'], true);
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(OrderDispute::class);
    }

    public function testSettlementEntries(): HasMany
    {
        return $this->hasMany(TestSettlementEntry::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(OrderShipment::class);
    }

    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    public function canRecordTestPayment(): bool
    {
        return $this->status === 'accepted' && $this->stock_reserved_at !== null
            && ! isset($this->offer['pool_id']) && isset($this->offer['order_total_minor']) && $this->test_payment_recorded_at === null;
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function getReferenceAttribute(): string
    {
        return 'SBC-'.strtoupper(substr($this->id, -12));
    }
}
