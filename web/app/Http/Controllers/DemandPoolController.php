<?php

namespace App\Http\Controllers;

use App\Models\DemandPool;
use App\Models\Product;
use App\Services\DemandPools;
use App\Support\SimulatedCommerce;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DemandPoolController extends Controller
{
    public function index(Request $request): View
    {
        $workspace = $this->workspace($request);
        $pools = DemandPool::query()
            ->when($workspace === 'supplier', fn ($query) => $query->whereIn('supplier_id', $request->user()->supplier()->select('id')))
            ->when($workspace === 'buyer', fn ($query) => $query->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('status', 'open')->where('deadline', '>', now()))
                ->orWhereHas('contributions', fn ($query) => $query->where('buyer_id', $request->user()->id))))
            ->latest()->orderByDesc('id')->paginate(20);

        return view('pools.index', compact('pools', 'workspace'));
    }

    public function create(Request $request): View
    {
        $this->workspace($request);
        $listings = Product::visibleToBuyers()->where('is_demo', false)
            ->whereHas('supplier', fn ($query) => $query->where('is_demo', false)->whereNotNull('owner_id'))
            ->with('supplier')->orderBy('name')->get();

        return view('pools.create', compact('listings'));
    }

    public function store(Request $request, DemandPools $service): RedirectResponse
    {
        $this->workspace($request);
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'target' => ['required', 'integer', 'min:1', 'max:100000000'],
            'buyer_minimum' => ['required', 'integer', 'min:1', 'lte:target'],
            'market' => ['required', 'string', 'max:255'],
            'deadline' => ['required', 'date', 'after:now'],
            'replaces_id' => ['nullable', 'integer', 'exists:demand_pools,id'],
        ]);
        $pool = $service->publish($request->user(), $data);

        return to_route('admin.pools.show', $pool)->with('status', 'Fixed offer published.');
    }

    public function show(Request $request, DemandPool $pool): View
    {
        $workspace = $this->workspace($request);
        $contributions = $this->contributions($request, $pool, $workspace);
        $progress = (int) $pool->contributions()->whereIn('status', ['funded', 'locked', 'allocated'])->sum('quantity');

        return view('pools.show', compact('pool', 'workspace', 'contributions', 'progress'));
    }

    public function review(Request $request, DemandPool $pool): View
    {
        $this->workspace($request);
        abort_unless($pool->isOpen(), 404);
        $quantity = $this->quantity($request, $pool);

        $confirmation = Crypt::encryptString(json_encode([
            'buyer_id' => $request->user()->id,
            'pool_id' => $pool->id,
            'quantity' => $quantity,
            'id' => (string) Str::uuid(),
        ], JSON_THROW_ON_ERROR));

        return view('pools.review', compact('pool', 'quantity', 'confirmation'));
    }

    public function contribute(Request $request, DemandPool $pool, DemandPools $service): RedirectResponse
    {
        $this->workspace($request);
        $data = $request->validate(['consent' => ['accepted'], 'confirmation' => ['required', 'string']]);
        try {
            $review = json_decode(Crypt::decryptString($data['confirmation']), true);
        } catch (DecryptException) {
            $review = null;
        }
        if (($review['buyer_id'] ?? null) !== $request->user()->id || ($review['pool_id'] ?? null) !== $pool->id) {
            throw ValidationException::withMessages(['pool' => 'Review this offer before submitting a contribution.']);
        }

        $service->contribute($pool, $request->user(), $review['quantity'], $review['id']);

        return to_route('buyer.pools.show', $pool)->with('status', 'Contribution submitted for simulated funding.');
    }

    public function funding(Request $request, DemandPool $pool, int $contribution, DemandPools $service): RedirectResponse
    {
        $workspace = $this->workspace($request);
        $service->updateContribution($pool, $request->user(), $contribution, $workspace === 'admin');

        return to_route($workspace.'.pools.show', $pool)->with('status', $workspace === 'admin' ? 'Simulated funding recorded.' : 'Contribution released.');
    }

    public function transition(Request $request, DemandPool $pool, DemandPools $service): RedirectResponse
    {
        $workspace = $this->workspace($request);
        $data = $request->validate([
            'action' => ['required', Rule::in($workspace === 'admin' ? ['pause', 'resume', 'lock', 'close'] : ['accept', 'withdraw'])],
            'reason' => ['nullable', 'required_if:action,close,withdraw', 'string', 'max:500'],
            'logistics_confirmed' => ['accepted_if:action,lock'],
            'quote_confirmed' => ['accepted_if:action,lock'],
        ], [
            'logistics_confirmed.accepted_if' => 'Confirm that the depot can handle this quantity.',
            'quote_confirmed.accepted_if' => 'Confirm that the supplier agreed to the fixed terms.',
        ]);
        $service->transition($pool, $request->user(), $data['action'], $data['reason'] ?? null);

        return to_route($workspace.'.pools.show', $pool)->with('status', 'Pool updated.');
    }

    private function contributions(Request $request, DemandPool $pool, string $workspace): mixed
    {
        if ($workspace === 'supplier') {
            abort_unless($request->user()->supplier()->whereKey($pool->supplier_id)->exists(), 404);

            return collect();
        }

        $entries = $pool->contributions()->latest('id');
        if ($workspace === 'buyer') {
            $entries->where('buyer_id', $request->user()->id);
            abort_unless($pool->isOpen() || $entries->exists(), 404);
        }

        return $entries->paginate(20);
    }

    private function quantity(Request $request, DemandPool $pool): int
    {
        return (int) $request->validate([
            'quantity' => ['required', 'integer', 'min:'.$pool->buyer_minimum, 'max:'.$pool->target],
        ])['quantity'];
    }

    private function workspace(Request $request): string
    {
        abort_unless(SimulatedCommerce::enabled(), 404);
        if ($request->routeIs('admin.pools.*')) {
            abort_unless($request->user()->canOperate('procurement'), 403);

            return 'admin';
        }

        return $request->routeIs('supplier.pools.*') ? 'supplier' : 'buyer';
    }
}
