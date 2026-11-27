<?php

namespace App\Http\Controllers;

use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\DirectOrderUpdated;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DirectOrderController extends Controller
{
    public function create(int $product): View
    {
        $product = $this->orderableProduct($product);

        return view('orders.create', compact('product'));
    }

    public function review(Request $request, int $product): View|RedirectResponse
    {
        $product = $this->orderableProduct($product);
        $validator = validator($request->all(), [
            'quantity' => ['required', 'integer', 'min:'.$product->minimum_quantity, 'max:'.$product->stock_quantity],
            'market' => ['required', 'string', Rule::in($product->served_markets)],
            'fulfillment' => ['sometimes', 'required', Rule::in($product->delivery_fee_minor === null ? ['pickup'] : ['pickup', 'delivery'])],
            'delivery_address' => ['exclude_unless:fulfillment,delivery', 'required', 'string', 'max:500'],
        ]);
        if ($validator->fails()) {
            return to_route('buyer.orders.create', $product)->withErrors($validator)->withInput($request->only('quantity', 'market', 'fulfillment', 'delivery_address'));
        }

        $data = $validator->validated();
        $offer = $this->snapshot($product, (int) $data['quantity'], $data['market'], $data['fulfillment'] ?? 'pickup', $data['delivery_address'] ?? null);
        if ($offer === null) {
            return to_route('buyer.orders.create', $product)->withErrors(['quantity' => 'This quantity could not be priced. Choose a smaller quantity.']);
        }

        $confirmation = Crypt::encryptString(json_encode([
            'id' => Str::uuid()->toString(),
            'buyer_id' => $request->user()->id,
            'product_id' => $product->id,
            'expires' => now()->addMinutes(30)->timestamp,
            'offer' => $offer,
        ], JSON_THROW_ON_ERROR));

        return view('orders.review', compact('product', 'offer', 'confirmation'));
    }

    public function editReview(Request $request, int $product): RedirectResponse
    {
        $confirmation = $this->reviewConfirmation($request, $product);
        if ($confirmation === null || $confirmation['expires'] <= now()->timestamp) {
            return to_route('buyer.orders.create', $product)->withErrors(['offer' => 'Review the current offer again.']);
        }

        return to_route('buyer.orders.create', $product)->withInput(array_intersect_key(
            $confirmation['offer'],
            array_flip(['quantity', 'market', 'fulfillment', 'delivery_address']),
        ));
    }

    private function reviewConfirmation(Request $request, int $product): ?array
    {
        $encrypted = $request->input('confirmation');
        try {
            $confirmation = is_string($encrypted) ? json_decode(Crypt::decryptString($encrypted), true) : null;
        } catch (DecryptException) {
            $confirmation = null;
        }

        if (! is_array($confirmation) || ($confirmation['buyer_id'] ?? null) !== $request->user()->id || ($confirmation['product_id'] ?? null) !== $product) {
            return null;
        }

        return $confirmation;
    }

    public function store(Request $request, int $product): RedirectResponse
    {
        $confirmation = $this->reviewConfirmation($request, $product);
        if ($confirmation === null) {
            return to_route('buyer.orders.create', $product)->withErrors(['offer' => 'Review the current offer before submitting a request.']);
        }

        $order = DB::transaction(function () use ($confirmation, $product, $request) {
            User::query()->lockForUpdate()->findOrFail($request->user()->id);
            $existing = DirectOrder::find($confirmation['id']);
            if ($existing) {
                return $existing;
            }

            if ($confirmation['expires'] <= now()->timestamp) {
                return null;
            }

            $supplier = Supplier::query()->lockForUpdate()->findOrFail($confirmation['offer']['supplier_id']);
            $listing = $this->orderableProduct($product, lock: true);
            $reviewed = $confirmation['offer'];
            if (! isset($reviewed['fulfillment'])) {
                return null;
            }

            $offer = $this->snapshot($listing, $reviewed['quantity'], $reviewed['market'], $reviewed['fulfillment'], $reviewed['delivery_address']);
            if ($offer === null || $offer !== $reviewed) {
                return null;
            }

            $order = DirectOrder::create([
                'id' => $confirmation['id'],
                'buyer_id' => $request->user()->id,
                'supplier_id' => $supplier->id,
                'product_id' => $listing->id,
                'offer' => $offer,
            ]);
            $supplier->owner->notify(new DirectOrderUpdated($order->id));

            return $order;
        }, 3);

        if (! $order) {
            return to_route('buyer.orders.create', $product)->withErrors(['offer' => 'This offer changed or the review expired. Review the current terms to continue.']);
        }

        return to_route('buyer.orders.show', $order)->with('status', 'Order request submitted.');
    }

    public function index(Request $request): View
    {
        $orders = $this->orders($request)->latest()->orderByDesc('id')->paginate(20);

        $unreadOrderIds = $request->user()->unreadDirectOrderUpdates()->get()
            ->pluck('data.order_id')->flip();

        return view('orders.index', compact('orders', 'unreadOrderIds'));
    }

    public function show(Request $request, string $order): View
    {
        $order = $this->orders($request)->with(['supplier', 'shipment', 'disputes'])->findOrFail($order);
        $request->user()->unreadDirectOrderUpdates()->where('data->order_id', $order->id)->update(['read_at' => now()]);
        $canAccept = $order->supplier->canSupply($order->offer['category'], $order->offer['market']);

        return view('orders.show', compact('order', 'canAccept'));
    }

    public function decide(Request $request, string $order): RedirectResponse
    {
        $order = $this->orders($request)->findOrFail($order);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['accepted', 'declined'])],
            'reason' => ['nullable', 'required_if:decision,declined', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($order, $data, $request) {
            $supplier = Supplier::query()->where('owner_id', $request->user()->supplierOwnerId())->lockForUpdate()->findOrFail($order->supplier_id);
            $locked = DirectOrder::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['decision' => 'This request already has a decision.']);
            }

            if ($data['decision'] === 'accepted' && ! $supplier->canSupply($locked->offer['category'], $locked->offer['market'])) {
                throw ValidationException::withMessages(['decision' => 'Your approved supply scope no longer covers this request.']);
            }

            if ($data['decision'] === 'accepted') {
                $listing = Product::query()->where('supplier_id', $supplier->id)->lockForUpdate()->findOrFail($locked->product_id);
                $offer = $locked->offer;
                if ($listing->category !== $offer['category'] || $listing->unit !== $offer['unit']
                    || $listing->specification !== $offer['specification']) {
                    throw ValidationException::withMessages(['decision' => 'The listing no longer matches the requested material. Decline this request so the buyer can review the current listing.']);
                }

                if ($listing->stock_quantity < $offer['quantity']) {
                    throw ValidationException::withMessages(['decision' => 'There is insufficient available stock to accept this request.']);
                }

                $listing->decrement('stock_quantity', $offer['quantity'], ['revision' => $listing->revision + 1]);
                $locked->stock_reserved_at = now();
            }

            $locked->forceFill([
                'status' => $data['decision'],
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
                'decline_reason' => $data['decision'] === 'declined' ? $data['reason'] : null,
            ])->save();
            $locked->buyer->notify(new DirectOrderUpdated($locked->id));
        }, 3);

        return to_route('supplier.orders.show', $order)->with('status', 'Decision recorded.');
    }

    public function lifecycle(Request $request, string $order): RedirectResponse
    {
        $order = $this->orders($request)->findOrFail($order);
        $supplierWorkspace = $request->routeIs('supplier.orders.*');
        $data = $request->validate([
            'action' => ['required', Rule::in($supplierWorkspace ? ['cancel', 'handoff'] : ['cancel', 'complete'])],
            'reason' => ['nullable', 'required_if:action,cancel', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($order, $data, $request, $supplierWorkspace) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($order->supplier_id);
            abort_if($supplierWorkspace && $supplier->owner_id !== $request->user()->supplierOwnerId(), 404);
            $locked = DirectOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (in_array($data['action'], ['handoff', 'complete'], true) && (isset($locked->offer['sourcing_request_id']) || $locked->shipment()->exists())) {
                throw ValidationException::withMessages(['action' => 'Use the tracking workspace for this order.']);
            }

            switch ($data['action']) {
                case 'cancel':
                    if (! $locked->canCancel()) {
                        throw ValidationException::withMessages(['action' => 'This order can no longer be cancelled here.']);
                    }
                    if ($locked->stock_reserved_at && ! $locked->stock_released_at) {
                        $listing = Product::query()->lockForUpdate()->findOrFail($locked->product_id);
                        $listing->increment('stock_quantity', $locked->offer['quantity'], ['revision' => $listing->revision + 1]);
                        $locked->stock_released_at = now();
                    }
                    $locked->forceFill([
                        'status' => 'cancelled',
                        'cancelled_at' => now(),
                        'cancelled_by' => $request->user()->id,
                        'cancellation_reason' => $data['reason'],
                    ]);
                    break;

                case 'handoff':
                    if (! $locked->canStartHandoff() || ! $supplier->canSupply($locked->offer['category'], $locked->offer['market'])) {
                        throw ValidationException::withMessages(['action' => 'This order cannot start handoff. Check the reservation and approved supply scope.']);
                    }
                    $locked->forceFill([
                        'status' => $locked->offer['fulfillment'] === 'pickup' ? 'ready_for_pickup' : 'dispatched',
                        'handoff_at' => now(),
                    ]);
                    break;

                case 'complete':
                    if (! $locked->canConfirmReceipt()) {
                        throw ValidationException::withMessages(['action' => 'You can confirm only after the supplier marks the order ready or dispatched.']);
                    }
                    $locked->forceFill(['status' => 'completed', 'completed_at' => now()]);
                    break;
            }

            $locked->save();
            if ($data['action'] === 'cancel' || $supplierWorkspace) {
                $locked->buyer->notify(new DirectOrderUpdated($locked->id));
            }
            if ($data['action'] === 'cancel' || ! $supplierWorkspace) {
                $supplier->owner?->notify(new DirectOrderUpdated($locked->id));
            }
        }, 3);

        return to_route($supplierWorkspace ? 'supplier.orders.show' : 'buyer.orders.show', $order)->with('status', 'Order updated.');
    }

    private function orders(Request $request): Builder
    {
        if ($request->routeIs('supplier.orders.*')) {
            return DirectOrder::query()->whereHas('supplier', fn (Builder $query) => $query->where('owner_id', $request->user()->supplierOwnerId()));
        }

        return DirectOrder::query()->where('buyer_id', $request->user()->id);
    }

    public function orderableProduct(int $id, bool $lock = false): Product
    {
        return Product::visibleToBuyers()->with('supplier')->where('is_demo', false)
            ->whereHas('supplier', fn (Builder $query) => $query->where('is_demo', false)->whereNotNull('owner_id'))
            ->when($lock, fn (Builder $query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function snapshot(Product $product, int $quantity, string $market, string $fulfillment, ?string $address): ?array
    {
        $total = $product->goodsTotalForQuantity($quantity);
        if (! in_array($fulfillment, ['pickup', 'delivery'], true) || $total === null || $quantity > $product->stock_quantity || ! in_array($market, $product->served_markets, true)) {
            return null;
        }

        $fee = $fulfillment === 'pickup' ? 0 : $product->delivery_fee_minor;
        if ($fee === null || $total > PHP_INT_MAX - $fee) {
            return null;
        }

        return [
            'supplier_id' => $product->supplier_id,
            'supplier_name' => $product->supplier->name,
            'listing_revision' => $product->revision,
            'product_name' => $product->name,
            'category' => $product->category,
            'specification' => $product->specification,
            'quantity' => $quantity,
            'unit' => $product->unit,
            'unit_price_minor' => $product->unitPriceForQuantity($quantity),
            'goods_total_minor' => $total,
            'currency' => $product->currency,
            'market' => $market,
            'dispatch_origin' => $product->location,
            'dispatch_days' => $product->dispatch_days,
            'fulfillment' => $fulfillment,
            'delivery_address' => $address,
            'delivery_fee_minor' => $fee,
            'order_total_minor' => $total + $fee,
            'delivery_terms' => $fulfillment === 'pickup'
                ? 'Collect from the dispatch origin after the supplier confirms availability.'
                : 'Delivery to the recorded address is included at the listed flat fee.',
        ];
    }
}
