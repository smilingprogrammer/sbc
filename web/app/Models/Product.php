<?php

namespace App\Models;

use App\Support\SimulatedCommerce;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Product extends Model
{
    use HasFactory;

    public const CATEGORIES = ['cement' => 'Cement & binders', 'steel' => 'Steel & rebar', 'aggregates' => 'Aggregates & sand'];

    protected $attributes = ['currency' => 'NGN'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['price_tiers' => 'array', 'delivery_fee_minor' => 'integer', 'revision' => 'integer', 'served_markets' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'price_minor' => 'integer', 'minimum_quantity' => 'integer', 'is_demo' => 'boolean', 'published_at' => 'datetime'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function scopeVisibleToBuyers(Builder $query): void
    {
        if (! SimulatedCommerce::enabled()) {
            $query->where('products.is_demo', false)->whereHas('supplier', fn (Builder $supplier) => $supplier->where('is_demo', false));
        }

        $query->where('status', 'published')->where('published_at', '<=', now())
            ->whereHas('supplier', fn (Builder $supplier) => $supplier->where('status', 'approved')->where(function (Builder $scope) {
                $scope->where('is_demo', true)->orWhere(function (Builder $real) {
                    $real->whereNotNull('products.served_markets')->whereJsonLength('products.served_markets', '>', 0);
                    if (DB::connection()->getDriverName() === 'sqlite') {
                        $real->whereJsonContains('approved_materials', DB::raw('products.category'))->whereRaw('NOT EXISTS (SELECT 1 FROM json_each(products.served_markets) market WHERE NOT EXISTS (SELECT 1 FROM json_each(suppliers.approved_markets) approved WHERE approved.value = market.value))');
                    } else {
                        $real->whereRaw('JSON_CONTAINS(suppliers.approved_materials, JSON_QUOTE(products.category))')->whereRaw('JSON_CONTAINS(suppliers.approved_markets, products.served_markets)');
                    }
                });
            }));
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function imageUrl(bool $thumbnail = false): ?string
    {
        $image = $this->images->first();

        return $image ? route('products.image', ['image' => $image, 'size' => $thumbnail ? 'thumb' : 'full']) : ($this->image_path ? asset($this->image_path) : null);
    }

    public function eligible(): bool
    {
        return collect($this->served_markets ?? [])->isNotEmpty() && collect($this->served_markets)->every(fn (string $market) => $this->supplier->canSupply($this->category, $market));
    }

    public function documents(): HasMany
    {
        return $this->hasMany(ProductDocument::class);
    }

    public function unitPriceForQuantity(int $quantity): ?int
    {
        if ($quantity < $this->minimum_quantity) {
            return null;
        }
        $price = $this->price_minor;
        foreach ($this->price_tiers ?? [] as $tier) {
            if ($quantity >= $tier['minimum_quantity']) {
                $price = $tier['price_minor'];
            }
        }

        return $price;
    }

    public function goodsTotalForQuantity(int $quantity): ?int
    {
        $price = $this->unitPriceForQuantity($quantity);

        return $price && $quantity <= intdiv(PHP_INT_MAX, $price) ? $quantity * $price : null;
    }

    public function formattedPrice(?int $amount = null): string
    {
        return self::formatMoney($amount ?? $this->price_minor, $this->currency);
    }

    public static function formatMoney(int $amount, string $currency): string
    {
        $major = intdiv($amount, 100);
        $minor = $amount % 100;
        $symbol = $currency === 'NGN' ? '₦' : $currency.' ';

        return $symbol.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $major).($minor ? '.'.str_pad((string) $minor, 2, '0', STR_PAD_LEFT) : '');
    }
}
