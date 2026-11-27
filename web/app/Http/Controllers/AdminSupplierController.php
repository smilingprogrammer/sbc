<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierDecisions;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminSupplierController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Supplier::class);
        $filters = $request->validate(['status' => ['nullable', Rule::in(Supplier::STATUSES)], 'source' => ['nullable', 'in:self_application,admin_invitation'], 'search' => ['nullable', 'string', 'max:100'], 'assigned' => ['nullable', 'in:me,unassigned']]);
        $suppliers = Supplier::with(['owner', 'reviewer'])
            ->when($request->routeIs('admin.suppliers.queue'), fn ($q) => $q->whereIn('status', ['under_review', 'needs_information']))
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['source'] ?? null, fn ($q, $s) => $q->where('source', $s))
            ->when($filters['search'] ?? null, fn ($q, $s) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$s.'%')->orWhereHas('owner', fn ($q) => $q->where('email', 'like', '%'.$s.'%'))))
            ->when(($filters['assigned'] ?? null) === 'me', fn ($q) => $q->where('assigned_reviewer_id', $request->user()->id))
            ->when(($filters['assigned'] ?? null) === 'unassigned', fn ($q) => $q->whereNull('assigned_reviewer_id'))
            ->latest('updated_at')->paginate(15)->withQueryString();

        return view('admin.suppliers.index', ['suppliers' => $suppliers, 'workspace' => 'admin', 'isQueue' => $request->routeIs('admin.suppliers.queue')]);
    }

    public function show(Supplier $supplier): View
    {
        Gate::authorize('viewAny', Supplier::class);
        $supplier->load(['owner', 'reviewer', 'history' => fn ($q) => $q->latest()]);
        $documents = $supplier->documents()->withTrashed()->get();
        $reviewers = User::whereNotNull('email_verified_at')->whereHas('roleAssignments', fn ($q) => $q->where('role', Role::SupplierReviewer->value))->orderBy('name')->get();

        return view('admin.suppliers.show', compact('supplier', 'documents', 'reviewers') + ['workspace' => 'admin']);
    }

    public function assign(Request $request, Supplier $supplier): RedirectResponse
    {
        Gate::authorize('review', $supplier);
        $data = $request->validate(['reviewer_id' => ['nullable', 'integer', 'exists:users,id'], 'revision' => ['required', 'integer', 'min:0']]);
        if (! empty($data['reviewer_id'])) {
            $reviewer = User::findOrFail($data['reviewer_id']);
            if (! $reviewer->hasVerifiedEmail() || ! $reviewer->hasRole(Role::SupplierReviewer) || $reviewer->id === $supplier->owner_id) {
                throw ValidationException::withMessages(['reviewer_id' => 'Choose an eligible reviewer who does not own this business.']);
            }
        }
        DB::transaction(function () use ($request, $supplier, $data): void {
            $locked = Supplier::whereKey($supplier->id)->lockForUpdate()->firstOrFail();
            if ($locked->revision !== (int) $data['revision']) {
                throw ValidationException::withMessages(['reviewer_id' => 'This application changed. Reload before assigning it.']);
            }
            $locked->assigned_reviewer_id = $data['reviewer_id'] ?? null;
            $locked->revision++;
            $locked->save();
            AuditEvent::create(['actor_id' => $request->user()->id, 'action' => 'supplier.assigned', 'subject_type' => 'supplier', 'subject_id' => $locked->id, 'context' => ['reviewer_id' => $locked->assigned_reviewer_id, 'revision' => $locked->revision]]);
        });

        return back()->with('status', 'Reviewer assignment updated.');
    }

    public function preview(Request $request, Supplier $supplier, SupplierDecisions $decisions): RedirectResponse
    {
        $data = $decisions->validate($request->user(), $supplier, $request->all());
        $request->session()->put('supplier_decisions.'.$supplier->id, ['actor_id' => $request->user()->id, 'token' => Str::random(40), 'expires_at' => now()->addMinutes(15)->timestamp, 'data' => $data]);

        return redirect()->route('admin.suppliers.confirmation', $supplier);
    }

    public function confirmation(Request $request, Supplier $supplier): View
    {
        Gate::authorize('review', $supplier);
        $pending = $request->session()->get('supplier_decisions.'.$supplier->id);
        abort_unless($pending && $pending['actor_id'] === $request->user()->id && $pending['expires_at'] > now()->timestamp, 419, 'Review confirmation expired. Return to the application.');

        return view('admin.suppliers.confirm', compact('supplier', 'pending') + ['workspace' => 'admin']);
    }

    public function confirm(Request $request, Supplier $supplier, SupplierDecisions $decisions): RedirectResponse
    {
        Gate::authorize('review', $supplier);
        $data = $request->validate(['token' => ['required', 'string']]);
        $pending = $request->session()->get('supplier_decisions.'.$supplier->id);
        if (! $pending || $pending['actor_id'] !== $request->user()->id || $pending['expires_at'] <= now()->timestamp || ! hash_equals($pending['token'], $data['token'])) {
            throw ValidationException::withMessages(['decision' => 'This confirmation is no longer valid. Review the application again.']);
        }
        $decisions->commit($request->user(), $supplier, $pending['data']);
        $request->session()->forget('supplier_decisions.'.$supplier->id);

        return redirect()->route('admin.suppliers.show', $supplier)->with('status', 'Decision recorded. The supplier notification has been queued.');
    }
}
