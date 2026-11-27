<?php

namespace App\Http\Controllers;

use App\Models\DirectOrder;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use App\Notifications\DirectOrderUpdated;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    private function key(Request $request): string
    {
        return 'cart.'.$request->user()->id;
    }

    public function index(Request $request): View
    {
        $items = $request->session()->get($this->key($request), []);
        $products = Product::visibleToBuyers()->with(['supplier', 'images'])->whereIn('id', array_keys($items))->get()->keyBy('id');

        return view('cart.index', compact('items', 'products'));
    }

    public function save(Request $request, int $product): RedirectResponse
    {
        $key = $this->key($request);
        $items = $request->session()->get($key, []);
        if ($request->input('action') === 'remove') {
            unset($items[$product]);
        } else {
            $listing = app(DirectOrderController::class)->orderableProduct($product);
            $data = $request->validate([
                'quantity' => ['required', 'integer', 'min:'.$listing->minimum_quantity, 'max:'.$listing->stock_quantity],
                'market' => ['required', Rule::in($listing->served_markets)],
                'fulfillment' => ['required', Rule::in($listing->delivery_fee_minor === null ? ['pickup'] : ['pickup', 'delivery'])],
                'delivery_address' => ['exclude_unless:fulfillment,delivery', 'required', 'string', 'max:500'],
            ]);
            if (! isset($items[$product]) && count($items) >= 20) {
                throw ValidationException::withMessages(['cart' => 'You can request up to 20 different listings together.']);
            }
            $items[$product] = $data;
        }
        $request->session()->put($key, $items);

        return to_route('buyer.cart.index')->with('status', 'Cart updated. Review prices and availability before submitting.');
    }

    public function review(Request $request): View
    {
        $items = $request->session()->get($this->key($request), []);
        if (! $items) {
            throw ValidationException::withMessages(['cart' => 'Add a material to your cart first.']);
        }
        $lines = [];
        $totals = [];
        foreach ($items as $id => $data) {
            $product = Product::visibleToBuyers()->with(['supplier', 'images'])->where('is_demo', false)->find($id);
            $offer = $product ? app(DirectOrderController::class)->snapshot($product, (int) $data['quantity'], $data['market'], $data['fulfillment'], $data['delivery_address'] ?? null) : null;
            if (! $offer || $product->supplier->is_demo || ! $product->supplier->owner_id) {
                throw ValidationException::withMessages(['cart' => 'A material is no longer available at the requested quantity or delivery terms. Update or remove it from your cart.']);
            }
            $total = $totals[$offer['currency']] ?? 0;
            if ($total > PHP_INT_MAX - $offer['order_total_minor']) {
                throw ValidationException::withMessages(['cart' => 'The cart total is too large. Reduce your quantities.']);
            }
            $totals[$offer['currency']] = $total + $offer['order_total_minor'];
            $lines[] = ['id' => (string) Str::uuid(), 'product_id' => $product->id, 'offer' => $offer];
        }
        $confirmation = Crypt::encryptString(json_encode(['buyer_id' => $request->user()->id, 'expires' => now()->addMinutes(30)->timestamp, 'lines' => $lines], JSON_THROW_ON_ERROR));

        $products = Product::with('images')->whereIn('id', array_keys($items))->get()->keyBy('id');

        return view('cart.review', compact('lines', 'totals', 'confirmation', 'products'));
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['confirmation' => ['required', 'string', 'max:100000'], 'consent' => ['accepted']]);
        try {
            $review = json_decode(Crypt::decryptString($request->input('confirmation')), true, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['cart' => 'Review your cart again before submitting.']);
        }
        abort_unless(($review['buyer_id'] ?? null) === $request->user()->id, 403);
        DB::transaction(function () use ($request, $review): void {
            User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $ids = array_column($review['lines'], 'id');
            if (DirectOrder::where('buyer_id', $request->user()->id)->whereIn('id', $ids)->count() === count($ids)) {
                return;
            }
            if ($review['expires'] <= now()->timestamp) {
                throw ValidationException::withMessages(['cart' => 'Your review expired. Review the current terms again.']);
            }
            $supplierIds = collect($review['lines'])->pluck('offer.supplier_id')->unique()->sort()->values();
            Supplier::whereIn('id', $supplierIds)->orderBy('id')->lockForUpdate()->get();
            $products = Product::visibleToBuyers()->where('is_demo', false)->with('supplier')->whereIn('id', array_column($review['lines'], 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            foreach ($review['lines'] as $line) {
                $product = $products->get($line['product_id']);
                $old = $line['offer'];
                $current = $product ? app(DirectOrderController::class)->snapshot($product, $old['quantity'], $old['market'], $old['fulfillment'], $old['delivery_address']) : null;
                if (! $current || $current !== $old || $product->supplier->is_demo || ! $product->supplier->owner_id) {
                    throw ValidationException::withMessages(['cart' => 'An offer changed. No orders were submitted. Return to your cart and review the current terms.']);
                }
            }
            foreach ($review['lines'] as $line) {
                $order = DirectOrder::create(['id' => $line['id'], 'buyer_id' => $request->user()->id, 'supplier_id' => $line['offer']['supplier_id'], 'product_id' => $line['product_id'], 'offer' => $line['offer']]);
                $products[$line['product_id']]->supplier->owner->notify(new DirectOrderUpdated($order->id));
            }
        }, 3);
        $items = $request->session()->get($this->key($request), []);
        foreach ($review['lines'] as $line) {
            $id = $line['product_id'];
            $saved = $items[$id] ?? null;
            if ($saved && (int) $saved['quantity'] === $line['offer']['quantity'] && $saved['market'] === $line['offer']['market'] && $saved['fulfillment'] === $line['offer']['fulfillment'] && ($saved['delivery_address'] ?? null) === $line['offer']['delivery_address']) {
                unset($items[$id]);
            }
        }
        $request->session()->put($this->key($request), $items);

        return to_route('buyer.orders.index')->with('status', 'Order requests submitted. Each supplier will confirm availability. No payment has been taken.');
    }
}
