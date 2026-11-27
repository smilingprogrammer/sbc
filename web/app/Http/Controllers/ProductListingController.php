<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductImage;
use App\Services\ProductListings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductListingController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $admin = $request->routeIs('admin.*');
        if ($admin) {
            Gate::authorize('viewAny', Product::class);
        }
        $validator = Validator::make($request->query(), ['status' => ['nullable', Rule::in(['draft', 'under_review', 'needs_information', 'published', 'paused', 'rejected', 'retired'])], 'q' => ['nullable', 'string', 'max:100']]);
        if ($validator->fails()) {
            return redirect()->route($admin ? 'admin.products.index' : 'supplier.products.index')->withErrors($validator);
        }
        $query = Product::with(['supplier', 'images'])->latest('updated_at');
        if (! $admin) {
            $query->whereHas('supplier', fn ($q) => $q->where('owner_id', $request->user()->supplierOwnerId()));
        }
        $statusCounts = (clone $query)->reorder()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }
        if ($request->filled('q')) {
            $query->where('name', 'like', '%'.mb_substr($request->string('q')->toString(), 0, 100).'%');
        }

        return view('listings.index', ['products' => $query->paginate(15)->withQueryString(), 'workspace' => $admin ? 'admin' : 'supplier', 'statusCounts' => $statusCounts]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $supplier = $request->user()->supplier()->first();
        if (! $supplier) {
            return redirect()->route('supplier.application.edit')->with('status', 'Save your business application first, then prepare your product catalog.');
        }
        abort_if(in_array($supplier->status, ['suspended', 'rejected'], true), 403);

        return view('listings.edit', ['product' => new Product(['revision' => 0, 'minimum_quantity' => 1, 'stock_quantity' => 0]), 'supplier' => $supplier]);
    }

    public function edit(Product $product): View
    {
        Gate::authorize('own', $product);

        return view('listings.edit', ['product' => $product->load(['images', 'documents']), 'supplier' => $product->supplier]);
    }

    public function store(Request $request, ProductListings $service, ?Product $product = null): RedirectResponse
    {
        if (is_array($request->input('tiers'))) {
            $request->merge(['tiers' => array_values(array_filter($request->input('tiers'), fn ($row) => ! is_array($row) || filled($row['minimum_quantity'] ?? null) || filled($row['price'] ?? null)))]);
        }
        $data = $request->validate([
            'intent' => ['nullable', Rule::in(['save', 'submit'])],
            'revision' => ['required', 'integer', 'min:0'], 'name' => ['required', 'string', 'max:180'],
            'category' => ['required', Rule::in(array_keys(Product::CATEGORIES))],
            'description' => ['required', 'string', 'max:5000'], 'specification' => ['required', 'string', 'max:255'],
            'unit' => ['required', Rule::in(['bag', 'tonne', 'piece', 'm³'])],
            'price' => ['required', 'regex:/^[0-9]{1,9}(\.[0-9]{1,2})?$/', 'gt:0'],
            'delivery_fee' => ['nullable', 'regex:/^[0-9]{1,9}(\.[0-9]{1,2})?$/'],
            'minimum_quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:100000000'],
            'dispatch_days' => ['required', 'integer', 'min:0', 'max:365'],
            'location' => ['required', 'string', 'max:255'], 'markets_text' => ['required', 'string', 'max:2000'],
            'tiers' => ['nullable', 'array', 'max:5'], 'tiers.*' => ['array:minimum_quantity,price'],
            'tiers.*.minimum_quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'tiers.*.price' => ['required', 'regex:/^[0-9]{1,9}(\.[0-9]{1,2})?$/', 'gt:0'],
            'technical_documents' => ['nullable', 'array', 'max:5'],
            'technical_documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:2048'],
            'image_alt' => ['nullable', 'string', 'max:255'], 'images' => ['nullable', 'array', 'max:5'],
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
        ], ['images.*.uploaded' => 'A photo could not be uploaded. Choose a smaller image (under 2 MB after preparation) and attach it again.'], ['tiers.*.minimum_quantity' => 'tier minimum quantity', 'tiers.*.price' => 'tier unit price', 'technical_documents.*' => 'technical document', 'markets_text' => 'served markets', 'price' => 'unit price', 'dispatch_days' => 'estimated dispatch days', 'images.*' => 'product photo', 'minimum_quantity' => 'minimum order quantity']);
        if (collect(array_merge($request->file('images', []), $request->file('technical_documents', [])))->sum(fn ($f) => $f->getSize()) > 6 * 1024 * 1024) {
            throw ValidationException::withMessages(['images' => 'Keep photos and technical documents under 6 MB combined per request.']);
        }
        $data['image_alt'] = $data['image_alt'] ?? '';
        $product = $service->save($request->user(), $product, $data, $request->file('images', []), $request->file('technical_documents', []));

        return redirect()->route('supplier.products.edit', $product)->with('status', ($data['intent'] ?? 'save') === 'submit' ? 'Your current details and photos have been saved and submitted for review.' : 'Draft saved. You can return to it or save and submit when ready.');
    }

    public function action(Request $request, Product $product, ProductListings $service): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'action' => ['required', Rule::in(['submit', 'pause', 'retire'])]]);
        $service->transition($request->user(), $product, $data, false);

        return redirect()->route('supplier.products.edit', $product)->with('status', 'Listing status updated.');
    }

    public function remove(Request $request, Product $product, int $image, ProductListings $service): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0']]);
        $service->removeImage($request->user(), $product, $image, $data);

        return back()->with('status', 'Image archived.');
    }

    public function updateImage(Request $request, Product $product, int $image, ProductListings $service): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'action' => ['required', Rule::in(['main', 'earlier', 'later', 'describe'])], 'alt' => ['required', 'string', 'max:255']]);
        $service->updateImage($request->user(), $product, $image, $data);

        return redirect()->route('supplier.products.edit', $product)->with('status', 'Photo description and gallery order saved.');
    }

    public function removeDocument(Request $request, Product $product, int $document, ProductListings $service): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0']]);
        $service->removeDocument($request->user(), $product, $document, $data);

        return redirect()->route('supplier.products.edit', $product)->with('status', 'Technical document archived. Earlier review records are retained.');
    }

    public function downloadDocument(Request $request, int $document): StreamedResponse
    {
        $record = ProductDocument::withTrashed()->findOrFail($document);
        Gate::authorize($request->routeIs('supplier.*') ? 'own' : 'view', $record->product);
        abort_unless(Storage::disk('local')->exists($record->path), 404);

        return Storage::disk('local')->download($record->path, $record->original_name, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function review(Product $product): View
    {
        Gate::authorize('viewAny', Product::class);

        return view('listings.review', ['product' => $product->load(['images', 'supplier']), 'documents' => $product->documents()->withTrashed()->get(), 'history' => AuditEvent::where('subject_type', 'product')->where('subject_id', $product->id)->with('actor')->latest()->get()]);
    }

    public function preview(Request $request, Product $product, ProductListings $listings): RedirectResponse
    {
        Gate::authorize('review', $product);
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0'], 'action' => ['required', Rule::in(['publish', 'request_information', 'reject', 'pause'])], 'reason' => ['required', 'string', 'min:10', 'max:2000']]);
        $listings->validateAction($request->user(), $product, $data, true);
        $request->session()->put('product_decisions.'.$product->id, ['actor' => $request->user()->id, 'token' => bin2hex(random_bytes(32)), 'expires' => now()->addMinutes(15)->timestamp, 'data' => $data]);

        return redirect()->route('admin.products.confirmation', $product);
    }

    public function confirmation(Request $request, Product $product): View
    {
        Gate::authorize('review', $product);
        $pending = $this->pending($request, $product);

        return view('listings.confirm', ['product' => $product, 'pending' => $pending]);
    }

    public function confirm(Request $request, Product $product, ProductListings $service): RedirectResponse
    {
        Gate::authorize('review', $product);
        $pending = $this->pending($request, $product);
        abort_unless(is_string($request->input('token')) && hash_equals($pending['token'], $request->input('token')), 419);
        $service->transition($request->user(), $product, $pending['data'], true);
        $request->session()->forget('product_decisions.'.$product->id);

        return redirect()->route('admin.products.show', $product)->with('status', 'Listing decision recorded.');
    }

    private function pending(Request $request, Product $product): array
    {
        $pending = $request->session()->get('product_decisions.'.$product->id);
        abort_unless($pending && $pending['actor'] === $request->user()->id && $pending['expires'] >= now()->timestamp, 419);

        return $pending;
    }

    public function privateImage(Request $request, ProductImage $image): StreamedResponse
    {
        Gate::authorize($request->routeIs('supplier.*') ? 'own' : 'view', $image->product);

        return $this->stream($image, $request->query('size') === 'thumb');
    }

    public function publicImage(Request $request, ProductImage $image): StreamedResponse
    {
        abort_unless(Product::visibleToBuyers()->whereKey($image->product_id)->exists(), 404);

        return $this->stream($image, $request->query('size') === 'thumb');
    }

    private function stream(ProductImage $image, bool $thumbnail = false): StreamedResponse
    {
        $path = $thumbnail && $image->thumbnail_path ? $image->thumbnail_path : $image->path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Content-Type' => $image->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
