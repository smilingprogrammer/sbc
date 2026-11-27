<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\SupplierDocument;
use App\Notifications\SupplierStatusChanged;
use App\Services\SupplierApplications;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupplierApplicationController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        $supplier = $request->user()->supplier()->with('documents')->first();
        if ($supplier && ! $supplier->isEditable()) {
            return redirect()->route('supplier.application.status');
        }

        return view('supplier.application', ['supplier' => $supplier, 'workspace' => 'supplier']);
    }

    public function store(Request $request, SupplierApplications $applications): RedirectResponse
    {
        $submit = $request->input('action') === 'submit';
        $required = $submit ? 'required' : 'nullable';
        $data = $request->validate([
            'action' => ['required', 'in:save,submit'], 'revision' => ['required', 'integer', 'min:0'],
            'name' => ['required', 'string', 'max:255'], 'country' => [$required, 'string', 'max:80'],
            'registration_reference' => [$required, 'string', 'max:255'], 'materials' => [$required, 'array', 'max:20'],
            'materials.*' => ['string', Rule::in(array_keys(Product::CATEGORIES))],
            'markets_text' => [$required, 'string', 'max:1500'], 'capacity' => [$required, 'string', 'max:255'],
            'evidence_notes' => ['nullable', 'string', 'max:3000'], 'documents' => ['nullable', 'array', 'max:5'],
            'documents.*' => [File::types(['pdf', 'jpg', 'jpeg', 'png', 'webp'])->max(config('suppliers.document_max_kb'))],
        ], [], ['country' => 'country of registration', 'registration_reference' => 'business registration reference', 'markets_text' => 'markets and depots served', 'capacity' => 'monthly capacity', 'evidence_notes' => 'evidence references', 'documents.*' => 'supporting file']);
        $files = $request->file('documents', []);
        if (array_sum(array_map(fn ($file) => $file->getSize(), $files)) > 6 * 1024 * 1024) {
            throw ValidationException::withMessages(['documents' => 'Keep the total upload below 6 MB per request. Save some files first, then add the rest.']);
        }
        $applications->save($request->user(), $data, $files, $submit);

        return redirect()->route($submit ? 'supplier.application.status' : 'supplier.application.edit')->with('status', $submit ? 'Your application has been submitted for review.' : 'Your draft has been saved.');
    }

    public function status(Request $request): View|RedirectResponse
    {
        $supplier = $request->user()->supplier()->with(['documents', 'history' => fn ($q) => $q->latest()])->first();
        if (! $supplier) {
            return redirect()->route('supplier.application.edit');
        }

        return view('supplier.status', ['supplier' => $supplier, 'workspace' => 'supplier']);
    }

    public function remove(Request $request, int $document, SupplierApplications $applications): RedirectResponse
    {
        $data = $request->validate(['revision' => ['required', 'integer', 'min:0']]);
        $record = SupplierDocument::whereHas('supplier', fn ($q) => $q->where('owner_id', $request->user()->id))->findOrFail($document);
        $applications->removeDocument($request->user(), $record, (int) $data['revision']);

        return back()->with('status', 'The file was removed from your active application. Earlier review records are retained.');
    }

    public function download(Request $request, int $document): StreamedResponse
    {
        $record = SupplierDocument::withTrashed()->findOrFail($document);
        $supplier = Supplier::findOrFail($record->supplier_id);
        Gate::authorize('view', $supplier);
        abort_unless(Storage::disk('local')->exists($record->path), 404);

        return Storage::disk('local')->download($record->path, $record->original_name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    public function readNotifications(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->where('type', SupplierStatusChanged::class)->update(['read_at' => now()]);

        return back()->with('status', 'Application updates marked as read.');
    }
}
