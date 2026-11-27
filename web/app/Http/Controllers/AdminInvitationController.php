<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use App\Models\SupplierInvitation;
use App\Services\SupplierInvitations;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminInvitationController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Supplier::class);
        $data = $request->validate(['status' => ['nullable', Rule::in(['invited', 'expired', 'accepted', 'revoked'])]]);
        $invitations = SupplierInvitation::query()->when($data['status'] ?? null, function ($q, $status) {
            if ($status === 'expired') {
                $q->where('status', 'invited')->where('expires_at', '<=', now());
            } elseif ($status === 'invited') {
                $q->where('status', 'invited')->where('expires_at', '>', now());
            } else {
                $q->where('status', $status);
            }
        })->latest()->paginate(15)->withQueryString();

        return view('admin.invitations.index', ['invitations' => $invitations, 'workspace' => 'admin']);
    }

    public function create(): View
    {
        Gate::authorize('viewAny', Supplier::class);

        return view('admin.invitations.create', ['workspace' => 'admin']);
    }

    public function store(Request $request, SupplierInvitations $service): RedirectResponse
    {
        Gate::authorize('viewAny', Supplier::class);
        $data = $request->validate(['business_name' => ['required', 'string', 'max:255'], 'contact_name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'max:254'], 'message' => ['nullable', 'string', 'max:1500']]);
        [$invitation,$token] = $service->create($request->user(), $data);

        return redirect()->route('admin.invitations.show', $invitation)->with('invitation_url', route('supplier.invitation.show', ['token' => $token]))->with('status', 'Invitation created. Email delivery has been queued.');
    }

    public function show(SupplierInvitation $invitation): View
    {
        Gate::authorize('viewAny', Supplier::class);

        return view('admin.invitations.show', compact('invitation') + ['workspace' => 'admin']);
    }

    public function resend(Request $request, SupplierInvitation $invitation, SupplierInvitations $service): RedirectResponse
    {
        try {
            $token = $service->resend($request->user(), $invitation);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['invitation' => 'A newer invitation exists for this email or business. Reload before continuing.']);
        }

        return back()->with('invitation_url', route('supplier.invitation.show', ['token' => $token]))->with('status', 'A fresh invitation link was queued. The previous link is no longer valid.');
    }

    public function revoke(Request $request, SupplierInvitation $invitation, SupplierInvitations $service): RedirectResponse
    {
        $service->revoke($request->user(), $invitation);

        return back()->with('status', 'Unused invitation revoked.');
    }
}
