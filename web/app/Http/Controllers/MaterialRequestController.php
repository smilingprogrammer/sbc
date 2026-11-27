<?php

namespace App\Http\Controllers;

use App\Models\MaterialRequest;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MaterialRequestController extends Controller
{
    public function index(Request $request): View
    {
        $workspace = $this->workspace($request);
        $requests = $this->scope($request)->latest('id')->paginate(20);

        return view('material-requests.index', compact('requests', 'workspace'));
    }

    public function create(): View
    {
        return view('material-requests.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'material' => ['required', 'string', 'max:180'],
            'specification' => ['required', 'string', 'max:3000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'unit' => ['required', 'string', 'max:32'],
            'destination' => ['required', 'string', 'max:255'],
            'needed_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'substitutions' => ['nullable', 'string', 'max:1000'],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $file = $request->file('attachment');
        unset($data['attachment']);
        $path = $file?->store('material-requests', 'local');
        if ($file && ! $path) {
            throw ValidationException::withMessages(['attachment' => 'The file could not be saved. Try attaching it again.']);
        }

        try {
            $material = MaterialRequest::create($data + ['buyer_id' => $request->user()->id, 'attachment_path' => $path]);
        } catch (\Throwable $exception) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return to_route('buyer.material-requests.show', $material)->with('status', 'Material request submitted.');
    }

    public function show(Request $request, int $materialRequest): View
    {
        $workspace = $this->workspace($request);
        $material = $this->scope($request)->with(['updates' => fn ($query) => $query->orderBy('id')])->findOrFail($materialRequest);

        $material->load('selectedQuote.sourcingMatch');
        if ($workspace === 'admin') {
            $material->load('matches.supplier', 'matches.quotes');
        }
        $suppliers = $workspace === 'admin' && $material->status === 'submitted'
            ? Supplier::where('status', 'approved')->where('is_demo', false)->whereNotNull('owner_id')->orderBy('name')->get()
            : collect();

        $conversionListings = collect();
        $groupCandidates = collect();
        if ($workspace === 'admin' && $material->status === 'quote_accepted') {
            $terms = $material->accepted_terms;
            $conversionListings = Product::visibleToBuyers()->where('supplier_id', $terms['supplier_id'])
                ->where('is_demo', false)->where('specification', $terms['specification'])->where('unit', $terms['unit'])
                ->where('location', $terms['dispatch_origin'] ?? '')->orderBy('name')->get();
            if (($terms['fulfillment'] ?? null) === 'pickup') {
                $groupCandidates = MaterialRequest::query()->where('status', 'quote_accepted')->where('buyer_id', '!=', $material->buyer_id)
                    ->whereDate('needed_on', $material->needed_on)->where('accepted_terms->fulfillment', 'pickup')
                    ->where('accepted_terms->specification', $terms['specification'])->where('accepted_terms->unit', $terms['unit'])
                    ->where('accepted_terms->market', $terms['market'])->where('accepted_terms->supplier_id', $terms['supplier_id'])
                    ->latest('id')->limit(50)->get();
            }
        }

        return view('material-requests.show', compact('material', 'workspace', 'suppliers', 'conversionListings', 'groupCandidates'));
    }

    public function download(Request $request, int $materialRequest): StreamedResponse
    {
        $path = $this->scope($request)->findOrFail($materialRequest)->attachment_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'material-specification.'.pathinfo($path, PATHINFO_EXTENSION), ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function respond(Request $request, int $materialRequest): RedirectResponse
    {
        $workspace = $this->workspace($request);
        $data = $request->validate([
            'action' => ['required', Rule::in($workspace === 'admin' ? ['needs_clarification', 'unmatched', 'reopen'] : ['submitted', 'withdrawn'])],
            'message' => ['required', 'string', 'max:3000'],
        ]);

        DB::transaction(function () use ($request, $materialRequest, $data) {
            $material = $this->scope($request)->lockForUpdate()->findOrFail($materialRequest);
            $allowed = match ($data['action']) {
                'needs_clarification' => $material->status === 'submitted',
                'submitted' => $material->status === 'needs_clarification',
                'reopen' => $material->status === 'quote_accepted' && ! $material->direct_order_id && ! $material->demand_pool_id,
                default => in_array($material->status, ['submitted', 'needs_clarification'], true),
            };

            if (! $allowed) {
                throw ValidationException::withMessages(['action' => 'This request has changed. Review its current status before responding.']);
            }

            $status = $data['action'] === 'reopen' ? 'submitted' : $data['action'];
            $material->forceFill(['status' => $status, 'selected_quote_id' => null]);
            if ($data['action'] === 'reopen') {
                $material->forceFill(['accepted_at' => null, 'accepted_terms' => null]);
            }
            if ($status === 'submitted') {
                $material->sourcing_revision++;
            }
            $material->save();
            $material->updates()->create([
                'actor_id' => $request->user()->id,
                'status' => $status,
                'message' => $data['message'],
            ]);
        }, 3);

        return to_route($workspace.'.material-requests.show', $materialRequest)->with('status', 'Request updated.');
    }

    private function scope(Request $request): Builder
    {
        return MaterialRequest::query()->when($this->workspace($request) === 'buyer',
            fn (Builder $query) => $query->where('buyer_id', $request->user()->id));
    }

    private function workspace(Request $request): string
    {
        if ($request->routeIs('admin.material-requests.*')) {
            abort_unless($request->user()->canOperate('procurement'), 403);

            return 'admin';
        }

        return 'buyer';
    }
}
