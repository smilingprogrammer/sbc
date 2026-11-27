<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvited;
use App\Rules\ValidAccountPassword;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class WorkspaceAccessController extends Controller
{
    private function workspace(Request $request): string
    {
        return $request->routeIs('admin.*') ? 'admin' : 'supplier';
    }

    private function authorizeManager(Request $request): ?Supplier
    {
        if ($this->workspace($request) === 'admin') {
            abort_unless($request->user()->hasRole(Role::AccessAdministrator), 403);

            return null;
        }
        abort_if($request->user()->team_owner_id, 403);

        return Supplier::where('owner_id', $request->user()->id)->firstOrFail();
    }

    public function index(Request $request): View
    {
        $supplier = $this->authorizeManager($request);
        $workspace = $this->workspace($request);
        $members = User::query()->when($supplier,
            fn ($q) => $q->where('team_owner_id', $request->user()->id),
            fn ($q) => $q->whereHas('roleAssignments', fn ($r) => $r->whereIn('role', array_keys(Role::staffOptions()))))->with('roleAssignments')->orderBy('name')->get();
        $invitations = WorkspaceInvitation::where('workspace', $workspace)->where('supplier_id', $supplier?->id)->latest()->paginate(20);

        return view('access.index', compact('workspace', 'supplier', 'members', 'invitations'));
    }

    public function invite(Request $request): RedirectResponse
    {
        $supplier = $this->authorizeManager($request);
        $workspace = $this->workspace($request);
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'role' => ['required', Rule::in($workspace === 'admin' ? array_keys(Role::staffOptions()) : ['supplier'])]]);
        $email = Str::lower(trim($data['email']));
        $token = Str::random(64);
        try {
            DB::transaction(function () use ($request, $supplier, $workspace, $data, $email, $token): void {
                User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                WorkspaceInvitation::where('expires_at', '<=', now())->update(['active_email' => null]);
                if (User::where('email', $email)->exists() || WorkspaceInvitation::where('active_email', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => 'This email already has an account or an active invitation. Manage the existing account instead.']);
                }
                $invitation = WorkspaceInvitation::create(['workspace' => $workspace, 'email' => $email, 'role' => $data['role'], 'supplier_id' => $supplier?->id, 'created_by' => $request->user()->id, 'token_hash' => hash('sha256', $token), 'active_email' => $email, 'expires_at' => now()->addDays(7)]);
                $this->audit($request->user()->id, 'access.invited', $invitation->id, ['role' => $data['role'], 'workspace' => $workspace]);
                Notification::route('mail', $email)->notify(new WorkspaceInvited($workspace, $token));
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'This email already has an active invitation.']);
        }

        return back()->with('status', 'Invitation created. The recipient can set up their account within seven days.')->with('invitation_url', route($workspace.'.team.accept', ['token' => $token]));
    }

    public function revoke(Request $request, int $invitation): RedirectResponse
    {
        $supplier = $this->authorizeManager($request);
        DB::transaction(function () use ($request, $supplier, $invitation): void {
            $record = WorkspaceInvitation::where('workspace', $this->workspace($request))->where('supplier_id', $supplier?->id)->lockForUpdate()->findOrFail($invitation);
            if ($record->accepted_at) {
                throw ValidationException::withMessages(['invitation' => 'This invitation was accepted. Suspend the member from the team list instead.']);
            }
            $record->update(['revoked_at' => now(), 'active_email' => null]);
            $this->audit($request->user()->id, 'access.invitation_revoked', $record->id);
        });

        return back()->with('status', 'Invitation revoked.');
    }

    public function update(Request $request, int $member): RedirectResponse
    {
        $supplier = $this->authorizeManager($request);
        $data = $request->validate(['action' => ['required', Rule::in(['suspend', 'restore', 'role'])], 'role' => ['required_if:action,role', Rule::in($supplier ? ['supplier'] : array_keys(Role::staffOptions()))]]);
        DB::transaction(function () use ($supplier, $request, $member, $data): void {
            // Serialize governance edits so concurrent removals cannot remove the last administrator.
            $admins = User::whereHas('roleAssignments', fn ($q) => $q->where('role', 'access_administrator'))->orderBy('id')->lockForUpdate()->get();
            $target = User::query()->when($supplier, fn ($q) => $q->where('team_owner_id', $request->user()->id), fn ($q) => $q->whereHas('roleAssignments', fn ($q) => $q->whereIn('role', array_keys(Role::staffOptions()))))->lockForUpdate()->findOrFail($member);
            if ($target->id === $request->user()->id) {
                throw ValidationException::withMessages(['member' => 'Ask another administrator to change your own access.']);
            }
            if ($target->hasRole(Role::AccessAdministrator) && ($data['action'] === 'suspend' || ($data['action'] === 'role' && $data['role'] !== 'access_administrator')) && $admins->whereNull('access_disabled_at')->count() <= 1) {
                throw ValidationException::withMessages(['member' => 'Keep at least one active access administrator.']);
            }
            if ($data['action'] === 'role') {
                $target->roleAssignments()->delete();
                $target->roleAssignments()->create(['role' => $data['role']]);
            } else {
                $target->forceFill(['access_disabled_at' => $data['action'] === 'suspend' ? now() : null])->save();
            }
            $this->audit($request->user()->id, 'access.'.$data['action'], $target->id, ['role' => $data['role'] ?? null]);
        });

        return back()->with('status', 'Access updated. Changes apply on the next request.');
    }

    public function show(Request $request, string $token): View
    {
        $workspace = $this->workspace($request);
        $invitation = WorkspaceInvitation::where('workspace', $workspace)->where('token_hash', hash('sha256', $token))->first();
        if ($invitation && ! $invitation->usable()) {
            $invitation = null;
        }

        return view('access.accept', compact('workspace', 'invitation', 'token'));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        abort_if($request->user(), 403);
        $workspace = $this->workspace($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'confirmed', Password::min(12), new ValidAccountPassword]]);
        try {
            $user = DB::transaction(function () use ($workspace, $token, $data): User {
                $invitation = WorkspaceInvitation::where('workspace', $workspace)->where('token_hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
                $issuer = User::findOrFail($invitation->created_by);
                $supplier = $invitation->supplier_id ? Supplier::find($invitation->supplier_id) : null;
                $authorized = $workspace === 'admin' ? $issuer->hasRole(Role::AccessAdministrator) : ($issuer->hasRole(Role::Supplier) && $supplier?->owner_id === $issuer->id);
                if (! $invitation->usable() || ! $authorized || User::where('email', $invitation->email)->exists()) {
                    throw ValidationException::withMessages(['invitation' => 'This invitation is no longer available. Ask the workspace owner for a new invitation.']);
                }
                $user = User::create(['name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password']]);
                $user->forceFill(['email_verified_at' => now(), 'team_owner_id' => $supplier?->owner_id])->save();
                $user->roleAssignments()->create(['role' => $invitation->role]);
                $invitation->update(['accepted_at' => now(), 'active_email' => null]);
                $this->audit($user->id, 'access.accepted', $invitation->id);

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['invitation' => 'An account already exists for this email. Sign in instead.']);
        }
        Auth::login($user);
        $request->session()->regenerate();

        return to_route($workspace.'.home')->with('status', 'Your account is ready.');
    }

    private function audit(int $actor, string $action, int $subject, array $context = []): void
    {
        AuditEvent::create(['actor_id' => $actor, 'action' => $action, 'subject_type' => 'workspace_access', 'subject_id' => $subject, 'context' => $context]);
    }
}
