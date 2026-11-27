<?php

namespace App\Http\Controllers;

use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\SourcingMatch;
use App\Models\SourcingQuote;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SourcingController extends Controller
{
    public function matchSupplier(Request $request, MaterialRequest $material): RedirectResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'category' => ['required', Rule::in(array_keys(Product::CATEGORIES))],
            'market' => ['required', 'string', 'max:255'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $material, $data) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($data['supplier_id']);
            $locked = MaterialRequest::query()->lockForUpdate()->findOrFail($material->id);
            $this->requireOpen($locked);
            if ($supplier->is_demo || ! $supplier->owner_id || ! $supplier->canSupply($data['category'], $data['market'])) {
                $this->fail('Choose an approved supplier whose scope covers the category and market.');
            }
            if ($locked->matches()->where('supplier_id', $supplier->id)->exists()) {
                $this->fail('This supplier already has an opportunity for the request.');
            }

            $locked->matches()->create($data + ['matched_by' => $request->user()->id]);
        }, 3);

        return to_route('admin.material-requests.show', $material)->with('status', 'Supplier matched.');
    }

    public function opportunities(Request $request): View
    {
        $matches = SourcingMatch::query()->whereHas('supplier', fn ($query) => $query->where('owner_id', $request->user()->supplierOwnerId()))
            ->with('materialRequest')->latest('id')->paginate(20);

        return view('material-requests.opportunities', compact('matches'));
    }

    public function opportunity(Request $request, SourcingMatch $match): View
    {
        abort_unless($match->supplier->owner_id === $request->user()->supplierOwnerId(), 404);
        $material = $match->materialRequest;
        $quotes = $match->quotes()->orderByDesc('version')->get();
        $canQuote = $material->status === 'submitted' && $match->supplier->canSupply($match->category, $match->market);

        return view('material-requests.opportunity', compact('match', 'material', 'quotes', 'canQuote'));
    }

    public function quote(Request $request, SourcingMatch $match): RedirectResponse
    {
        abort_unless($match->supplier->owner_id === $request->user()->supplierOwnerId(), 404);
        $draft = $request->input('intent') === 'draft';
        $required = $draft ? 'nullable' : 'required';
        $data = $request->validate([
            'specification' => [$required, 'string', 'max:3000'],
            'price' => [$required, 'regex:/^\d{1,9}(\.\d{1,2})?$/D', 'gt:0'],
            'delivery_fee' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/D'],
            'delivery_terms' => [$required, 'string', 'max:1000'],
            'fulfillment' => [$required, Rule::in(['pickup', 'delivery'])],
            'dispatch_origin' => [$required, 'string', 'max:255'],
            'available_on' => [$required, 'date_format:Y-m-d', 'after_or_equal:today'],
            'valid_until' => [$required, 'date_format:Y-m-d\TH:i', 'after:now'],
            'previous_version' => ['required', 'integer', 'min:0'],
            'request_revision' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($request, $match, $data, $draft) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($match->supplier_id);
            abort_unless($supplier->owner_id === $request->user()->supplierOwnerId(), 404);
            $material = MaterialRequest::query()->lockForUpdate()->findOrFail($match->material_request_id);
            $this->requireOpen($material);
            if (! $supplier->canSupply($match->category, $match->market)) {
                $this->fail('Your approved scope no longer covers this opportunity.');
            }

            $version = (int) $match->quotes()->max('version');
            if ($version !== (int) $data['previous_version'] || (int) $material->sourcing_revision !== (int) $data['request_revision']) {
                $this->fail('The request or quote changed. Review the latest details before submitting.');
            }

            if ($draft) {
                $match->update(['draft' => $data]);

                return;
            }

            $unitPrice = $this->minor($data['price']);
            $fee = isset($data['delivery_fee']) ? $this->minor($data['delivery_fee']) : null;
            if ($material->quantity > intdiv(PHP_INT_MAX - ($fee ?? 0), $unitPrice)) {
                $this->fail('The quote total is too large.');
            }
            $goods = $unitPrice * $material->quantity;
            $match->quotes()->create([
                'version' => $version + 1,
                'valid_until' => $data['valid_until'],
                'terms' => [
                    'request_revision' => (int) $material->sourcing_revision,
                    'market' => $match->market,
                    'fulfillment' => $data['fulfillment'] ?? null,
                    'dispatch_origin' => $data['dispatch_origin'] ?? null,
                    'supplier_name' => $supplier->name,
                    'specification' => $data['specification'],
                    'quantity' => $material->quantity,
                    'unit' => $material->unit,
                    'currency' => 'NGN',
                    'unit_price_minor' => $unitPrice,
                    'goods_total_minor' => $goods,
                    'delivery_fee_minor' => $fee,
                    'total_minor' => $fee === null ? null : $goods + $fee,
                    'delivery_terms' => $data['delivery_terms'],
                    'available_on' => $data['available_on'],
                ],
            ]);
            $match->update(['draft' => null]);
            if ($material->selected_quote_id && $match->quotes()->whereKey($material->selected_quote_id)->exists()) {
                $material->forceFill(['selected_quote_id' => null])->save();
            }
        }, 3);

        return to_route('supplier.sourcing.show', $match)->with('status', $draft ? 'Draft saved privately.' : 'Quote submitted.');
    }

    public function withdraw(Request $request, SourcingQuote $quote): RedirectResponse
    {
        $match = $quote->sourcingMatch;
        DB::transaction(function () use ($request, $quote, $match) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($match->supplier_id);
            abort_unless($supplier->owner_id === $request->user()->supplierOwnerId(), 404);
            $material = MaterialRequest::query()->lockForUpdate()->findOrFail($match->material_request_id);
            $this->requireOpen($material);
            $quote->refresh();
            if (! $quote->isAvailable()) {
                $this->fail('Only a current, active quote can be withdrawn.');
            }
            $quote->update(['withdrawn_at' => now()]);
            if ($material->selected_quote_id === $quote->id) {
                $material->forceFill(['selected_quote_id' => null])->save();
            }
        }, 3);

        return to_route('supplier.sourcing.show', $match)->with('status', 'Quote withdrawn.');
    }

    public function award(Request $request, MaterialRequest $material, SourcingQuote $quote): RedirectResponse
    {
        $this->authorizeStaff($request);
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);
        $this->decide($request, $material, $quote, $data['reason']);

        return to_route('admin.material-requests.show', $material)->with('status', 'Quote sent to buyer for review.');
    }

    public function accept(Request $request, MaterialRequest $material, SourcingQuote $quote): RedirectResponse
    {
        abort_unless($material->buyer_id === $request->user()->id, 404);
        $request->validate(['consent' => ['accepted']]);
        $this->decide($request, $material, $quote);

        return to_route('buyer.material-requests.show', $material)->with('status', 'Quote accepted.');
    }

    private function decide(Request $request, MaterialRequest $material, SourcingQuote $quote, ?string $reason = null): void
    {
        $match = $quote->sourcingMatch;
        abort_unless($match->material_request_id === $material->id, 404);
        DB::transaction(function () use ($request, $material, $quote, $match, $reason) {
            $supplier = Supplier::query()->lockForUpdate()->findOrFail($match->supplier_id);
            $material = MaterialRequest::query()->lockForUpdate()->findOrFail($material->id);
            $this->requireOpen($material);
            $quote->refresh();
            if (! $quote->isAvailable() || ! $supplier->owner_id || ! $supplier->canSupply($match->category, $match->market)
                || $quote->terms['total_minor'] === null) {
                $this->fail('The quote is no longer eligible or its delivery cost is incomplete.');
            }
            if ($reason !== null) {
                $material->forceFill(['selected_quote_id' => $quote->id])->save();
                $message = 'Quote #'.$quote->id.' selected for review. '.$reason;
            } else {
                if ($material->selected_quote_id !== $quote->id) {
                    $this->fail('The selected quote changed. Review the current offer before accepting.');
                }
                $material->forceFill(['status' => 'quote_accepted', 'accepted_at' => now(), 'accepted_terms' => $quote->terms + [
                    'quote_id' => $quote->id,
                    'quote_version' => $quote->version,
                    'supplier_id' => $supplier->id,
                    'category' => $match->category,
                    'material' => $material->material,
                    'requested_specification' => $material->specification,
                    'destination' => $material->destination,
                    'needed_on' => $material->needed_on->toDateString(),
                ]])->save();
                $message = 'Buyer accepted quote #'.$quote->id.' version '.$quote->version.'.';
            }

            $material->updates()->create(['actor_id' => $request->user()->id, 'status' => $material->status, 'message' => $message]);
        }, 3);
    }

    private function requireOpen(MaterialRequest $material): void
    {
        if ($material->status !== 'submitted') {
            $this->fail('The material request is no longer open for quoting.');
        }
    }

    private function authorizeStaff(Request $request): void
    {
        abort_unless($request->user()->canOperate('procurement'), 403);
    }

    private function minor(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['quote' => $message]);
    }
}
