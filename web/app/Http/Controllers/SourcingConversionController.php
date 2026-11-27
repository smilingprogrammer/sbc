<?php

namespace App\Http\Controllers;

use App\Models\DemandPool;
use App\Models\DirectOrder;
use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\Supplier;
use App\Notifications\DirectOrderUpdated;
use App\Services\DemandPools;
use App\Support\SimulatedCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SourcingConversionController extends Controller
{
    public function order(Request $request, MaterialRequest $material): RedirectResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['product_id' => ['required', 'integer', 'exists:products,id']]);
        $supplierId = $material->accepted_terms['supplier_id'] ?? null;
        abort_unless($supplierId, 404);

        $order = DB::transaction(function () use ($request, $material, $supplierId, $data) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($supplierId);
            $material = MaterialRequest::query()->lockForUpdate()->findOrFail($material->id);
            if ($material->direct_order_id) {
                return DirectOrder::findOrFail($material->direct_order_id);
            }
            $product = $this->listing($data['product_id'], $supplier);
            $terms = $this->compatible($material, $product);
            if ($product->stock_quantity < $terms['quantity']) {
                $this->fail('The listing has insufficient stock for this quote.');
            }

            $product->decrement('stock_quantity', $terms['quantity'], ['revision' => $product->revision + 1]);
            $order = DirectOrder::create([
                'buyer_id' => $material->buyer_id,
                'supplier_id' => $supplier->id,
                'product_id' => $product->id,
                'offer' => $terms + [
                    'product_name' => $terms['material'],
                    'order_total_minor' => $terms['total_minor'],
                    'delivery_address' => $terms['destination'],
                    'dispatch_days' => null,
                    'sourcing_request_id' => $material->id,
                ],
            ]);
            $order->forceFill([
                'status' => 'accepted', 'decided_at' => now(), 'decided_by' => $request->user()->id, 'stock_reserved_at' => now(),
            ])->save();
            $material->forceFill(['status' => 'order_created', 'direct_order_id' => $order->id])->save();
            $order->buyer->notify(new DirectOrderUpdated($order->id));
            $supplier->owner->notify(new DirectOrderUpdated($order->id));

            return $order;
        }, 3);

        return to_route('admin.material-requests.show', $material)->with('status', 'Order '.$order->reference.' created.');
    }

    public function pool(Request $request, MaterialRequest $material, DemandPools $pools): RedirectResponse
    {
        $this->authorizeStaff($request);
        abort_unless(SimulatedCommerce::enabled(), 404);
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'group' => ['required', 'array', 'min:1', 'max:49'],
            'group.*' => ['required', 'integer', 'distinct', 'exists:material_requests,id'],
            'deadline' => ['required', 'date_format:Y-m-d\TH:i', 'after:now'],
        ]);
        $supplierId = $material->accepted_terms['supplier_id'] ?? null;
        abort_unless($supplierId, 404);

        $pool = DB::transaction(function () use ($request, $material, $data, $supplierId, $pools) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($supplierId);
            $ids = array_unique([$material->id, ...array_map(intval(...), $data['group'])]);
            $group = MaterialRequest::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $origin = $group->firstWhere('id', $material->id);
            if ($origin->demand_pool_id && $group->every(fn (MaterialRequest $entry) => $entry->demand_pool_id === $origin->demand_pool_id)) {
                return DemandPool::findOrFail($origin->demand_pool_id);
            }
            if ($group->count() < 2 || $group->count() !== count($ids) || $group->pluck('buyer_id')->unique()->count() !== $group->count()) {
                $this->fail('Select compatible requests from at least two distinct buyers.');
            }

            $product = $this->listing($data['product_id'], $supplier);
            $market = $origin->accepted_terms['market'];
            foreach ($group as $entry) {
                $terms = $this->compatible($entry, $product);
                if ($terms['market'] !== $market || $terms['fulfillment'] !== 'pickup' || $terms['delivery_fee_minor'] !== 0
                    || $entry->needed_on->toDateString() !== $origin->needed_on->toDateString()
                    || $terms['available_on'] > $entry->needed_on->toDateString()
                    || $entry->needed_on->toDateString() <= substr($data['deadline'], 0, 10)) {
                    $this->fail('Group pickup quotes for the same market and needed-by date. The pool must close before that date.');
                }
            }
            $target = $group->sum('quantity');
            if ($target > 100000000) {
                $this->fail('The grouped quantity exceeds the pool limit.');
            }
            $pool = $pools->publish($request->user(), [
                'product_id' => $product->id, 'target' => $target, 'buyer_minimum' => $group->min('quantity'),
                'market' => $market, 'deadline' => $data['deadline'],
            ]);
            foreach ($group as $entry) {
                $entry->forceFill(['status' => 'pool_offered', 'demand_pool_id' => $pool->id])->save();
            }

            return $pool;
        }, 3);

        return to_route('admin.pools.show', $pool)->with('status', 'Pool published. Buyers must consent separately before any quantity can count.');
    }

    private function listing(int $id, Supplier $supplier): Product
    {
        if (! $supplier->owner_id || $supplier->is_demo || $supplier->status !== 'approved') {
            $this->fail('The quoted supplier must still be approved.');
        }

        return Product::visibleToBuyers()->where('supplier_id', $supplier->id)->where('is_demo', false)->lockForUpdate()->findOrFail($id);
    }

    private function compatible(MaterialRequest $material, Product $product): array
    {
        $terms = $material->accepted_terms;
        if ($material->status !== 'quote_accepted' || $material->selectedQuote?->valid_until?->isFuture() !== true
            || $terms['supplier_id'] !== $product->supplier_id || ($terms['category'] ?? null) !== $product->category
            || $terms['specification'] !== $product->specification || $terms['unit'] !== $product->unit || $terms['currency'] !== $product->currency
            || ($terms['dispatch_origin'] ?? null) !== $product->location || ! in_array($terms['market'], $product->served_markets, true)
            || ! in_array($terms['fulfillment'] ?? null, ['pickup', 'delivery'], true)) {
            $this->fail('The active accepted quote must match the listing’s supplier, material, unit, depot and market, with pickup or delivery specified.');
        }

        return $terms;
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()->canOperate('procurement'), 403);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['conversion' => $message]);
    }
}
