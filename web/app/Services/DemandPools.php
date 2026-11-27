<?php

namespace App\Services;

use App\Models\DemandPool;
use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\DirectOrderUpdated;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DemandPools
{
    public function publish(User $actor, array $data): DemandPool
    {
        return DB::transaction(function () use ($actor, $data) {
            $candidate = Product::findOrFail($data['product_id']);
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($candidate->supplier_id);
            $product = Product::visibleToBuyers()->where('is_demo', false)->lockForUpdate()->findOrFail($candidate->id);
            $target = (int) $data['target'];
            $price = $product->unitPriceForQuantity($target);
            if ($supplier->is_demo || ! $supplier->owner_id || $price === null || $target > $product->stock_quantity
                || ! in_array($data['market'], $product->served_markets, true) || $product->goodsTotalForQuantity($target) === null) {
                $this->fail('The selected listing cannot supply that target and market.');
            }

            $replacement = $data['replaces_id'] ?? null;
            if ($replacement) {
                $previous = DemandPool::query()->lockForUpdate()->findOrFail($replacement);
                if (! in_array($previous->status, ['closed', 'expired'], true) || DemandPool::where('replaces_id', $replacement)->exists()) {
                    $this->fail('Only a closed or expired offer without a replacement can be revised.');
                }
            }

            return DemandPool::create([
                'product_id' => $product->id,
                'supplier_id' => $supplier->id,
                'created_by' => $actor->id,
                'replaces_id' => $replacement,
                'offer' => [
                    'supplier_name' => $supplier->name,
                    'listing_revision' => $product->revision,
                    'product_name' => $product->name,
                    'category' => $product->category,
                    'specification' => $product->specification,
                    'unit' => $product->unit,
                    'unit_price_minor' => $price,
                    'price_tiers' => $product->price_tiers ?? [],
                    'supplier_minimum' => $product->minimum_quantity,
                    'currency' => $product->currency,
                    'market' => $data['market'],
                    'dispatch_origin' => $product->location,
                    'dispatch_days' => $product->dispatch_days,
                    'fulfillment' => 'pickup',
                    'delivery_fee_minor' => 0,
                    'delivery_terms' => 'Depot pickup after the supplier confirms the consolidated order is ready.',
                ],
                'target' => $target,
                'buyer_minimum' => $data['buyer_minimum'],
                'deadline' => $data['deadline'],
            ]);
        }, 3);
    }

    public function contribute(DemandPool $pool, User $buyer, int $quantity, string $consentId): void
    {
        DB::transaction(function () use ($pool, $buyer, $quantity, $consentId) {
            $pool = DemandPool::query()->lockForUpdate()->findOrFail($pool->id);
            if ($pool->contributions()->where('consent_id', $consentId)->exists()) {
                return;
            }
            if (! $pool->isOpen() || $quantity < $pool->buyer_minimum || $quantity > $pool->target) {
                $this->fail('The pool is unavailable or the quantity is outside its limits.');
            }

            if ($this->fundedQuantity($pool) + $quantity > $pool->target) {
                $this->fail('There is no longer enough room in this offer for your quantity.');
            }

            if ($pool->contributions()->where('buyer_id', $buyer->id)->whereIn('status', ['pending', 'funded'])->exists()) {
                $this->fail('You already have an active contribution for this offer.');
            }

            $pool->contributions()->create([
                'buyer_id' => $buyer->id,
                'quantity' => $quantity,
                'amount_minor' => $quantity * $pool->offer['unit_price_minor'],
                'consented_at' => now(),
                'consent_id' => $consentId,
            ]);
        }, 3);
    }

    public function updateContribution(DemandPool $pool, User $actor, int $id, bool $fund): void
    {
        DB::transaction(function () use ($pool, $actor, $id, $fund) {
            $pool = DemandPool::query()->lockForUpdate()->findOrFail($pool->id);
            $entry = $pool->contributions()->when(! $fund, fn ($query) => $query->where('buyer_id', $actor->id))->findOrFail($id);
            if ($fund) {
                if (! $pool->isOpen() || $entry->status !== 'pending' || $this->fundedQuantity($pool) + $entry->quantity > $pool->target) {
                    $this->fail('This contribution cannot be test funded. Check the deadline, state, and remaining target.');
                }

                $entry->update(['status' => 'funded', 'test_funded_at' => now(), 'test_funded_by' => $actor->id]);

                return;
            }

            if (! in_array($entry->status, ['pending', 'funded'], true) || ! in_array($pool->status, ['open', 'paused'], true)) {
                $this->fail('This contribution is locked or already closed.');
            }

            $entry->update(['status' => 'released']);
        }, 3);
    }

    public function transition(DemandPool $pool, User $actor, string $action, ?string $reason = null): void
    {
        DB::transaction(function () use ($pool, $actor, $action, $reason) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($pool->supplier_id);
            if (in_array($action, ['accept', 'withdraw'], true)) {
                abort_unless($supplier->owner_id === $actor->supplierOwnerId(), 404);
            }
            $pool = DemandPool::query()->lockForUpdate()->findOrFail($pool->id);

            switch ($action) {
                case 'pause':
                case 'resume':
                    if ($pool->status !== ($action === 'pause' ? 'open' : 'paused') || ! $pool->deadline->isFuture()) {
                        $this->fail('This offer cannot change availability.');
                    }
                    $pool->update(['status' => $action === 'pause' ? 'paused' : 'open']);
                    break;

                case 'lock':
                    if (! $pool->isOpen() || $this->fundedQuantity($pool) !== $pool->target) {
                        $this->fail('The offer must be open and the full target test funded.');
                    }
                    $product = $this->eligibleListing($pool, $supplier);
                    if ($product->stock_quantity < $pool->target) {
                        $this->fail('The supplier has insufficient stock to reserve the consolidated quantity.');
                    }
                    $product->decrement('stock_quantity', $pool->target, ['revision' => $product->revision + 1]);
                    $pool->contributions()->where('status', 'funded')->update(['status' => 'locked']);
                    $pool->contributions()->where('status', 'pending')->update(['status' => 'released']);
                    $pool->update(['status' => 'locked', 'locked_at' => now(), 'locked_by' => $actor->id]);
                    break;

                case 'accept':
                    if ($pool->status !== 'locked' || ! $pool->deadline->isFuture()) {
                        $this->fail('The consolidated purchase order is unavailable.');
                    }
                    $this->eligibleListing($pool, $supplier);
                    $this->convert($pool, $actor);
                    break;

                case 'close':
                case 'withdraw':
                    $this->release($pool, $reason);
                    break;
            }
        }, 3);
    }

    public function expire(DemandPool $pool): void
    {
        DB::transaction(function () use ($pool) {
            Supplier::query()->lockForUpdate()->findOrFail($pool->supplier_id);
            $pool = DemandPool::query()->lockForUpdate()->findOrFail($pool->id);
            if ($pool->displayStatus() === 'expired' && $pool->status !== 'expired') {
                $this->release($pool, 'The pool deadline passed.', 'expired');
            }
        }, 3);
    }

    private function fundedQuantity(DemandPool $pool): int
    {
        return (int) $pool->contributions()->where('status', 'funded')->sum('quantity');
    }

    private function eligibleListing(DemandPool $pool, Supplier $supplier): Product
    {
        $listing = Product::query()->lockForUpdate()->findOrFail($pool->product_id);
        $offer = $pool->offer;
        if (! $supplier->owner_id || ! $supplier->canSupply($offer['category'], $offer['market'])
            || $listing->supplier_id !== $supplier->id || $listing->status !== 'published' || ! $listing->eligible()
            || $listing->category !== $offer['category'] || $listing->specification !== $offer['specification']
            || $listing->unit !== $offer['unit'] || $listing->location !== $offer['dispatch_origin']
            || $listing->dispatch_days !== $offer['dispatch_days'] || $listing->currency !== $offer['currency']
            || $listing->unitPriceForQuantity($pool->target) !== $offer['unit_price_minor']
            || ! in_array($offer['market'], $listing->served_markets ?? [], true)) {
            $this->fail('The supplier or listing no longer matches the fixed offer. Close it and publish revised terms.');
        }

        return $listing;
    }

    private function convert(DemandPool $pool, User $actor): void
    {
        $entries = $pool->contributions()->where('status', 'locked')->get();
        if ($entries->sum('quantity') !== $pool->target || $entries->sum('amount_minor') !== $pool->target * $pool->offer['unit_price_minor']) {
            $this->fail('Locked contributions do not balance against the consolidated purchase order.');
        }

        foreach ($entries as $entry) {
            $order = DirectOrder::create([
                'buyer_id' => $entry->buyer_id,
                'supplier_id' => $pool->supplier_id,
                'product_id' => $pool->product_id,
                'offer' => $pool->offer + [
                    'pool_id' => $pool->id,
                    'quantity' => $entry->quantity,
                    'goods_total_minor' => $entry->amount_minor,
                    'order_total_minor' => $entry->amount_minor,
                ],
            ]);
            $order->forceFill([
                'status' => 'accepted',
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'stock_reserved_at' => $pool->locked_at,
            ])->save();
            $entry->update(['status' => 'allocated', 'direct_order_id' => $order->id]);
            $order->buyer->notify(new DirectOrderUpdated($order->id));
        }
        $pool->update(['status' => 'converted', 'converted_at' => now()]);
    }

    private function release(DemandPool $pool, ?string $reason, string $status = 'closed'): void
    {
        if (! in_array($pool->status, ['open', 'paused', 'locked'], true)) {
            $this->fail('This offer is already closed.');
        }

        if ($pool->status === 'locked') {
            $product = Product::query()->lockForUpdate()->findOrFail($pool->product_id);
            $product->increment('stock_quantity', $pool->target, ['revision' => $product->revision + 1]);
        }
        $pool->contributions()->whereIn('status', ['pending', 'funded', 'locked'])->update(['status' => 'released']);
        $pool->update(['status' => $status, 'closure_reason' => $reason]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['pool' => $message]);
    }
}
