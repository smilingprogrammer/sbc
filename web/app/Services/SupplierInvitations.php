<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Supplier;
use App\Models\SupplierInvitation;
use App\Models\User;
use App\Notifications\SupplierInvited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupplierInvitations
{
    public function create(User $actor, array $data): array
    {
        Gate::forUser($actor)->authorize('viewAny', Supplier::class);

        return DB::transaction(function () use ($actor, $data): array {
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            SupplierInvitation::where('status', 'invited')->where('expires_at', '<=', now())->update(['active_email_key' => null, 'active_business_key' => null]);
            $email = Str::lower(trim($data['email']));
            $key = Supplier::businessKey($data['business_name']);
            if (User::where('email', $email)->exists() || SupplierInvitation::where('active_email_key', hash('sha256', $email))->exists()) {
                throw ValidationException::withMessages(['email' => 'This email already has an account or active invitation. Review its existing record.']);
            }
            if (Supplier::where('business_key', $key)->exists() || SupplierInvitation::where('active_business_key', $key)->exists()) {
                throw ValidationException::withMessages(['business_name' => 'This business already has an application or active invitation.']);
            }
            $token = Str::random(64);
            $invitation = SupplierInvitation::create([...$data, 'email' => $email, 'business_key' => $key, 'token_hash' => hash('sha256', $token), 'active_email_key' => hash('sha256', $email), 'active_business_key' => $key, 'status' => 'invited', 'expires_at' => now()->addDays(config('suppliers.invitation_days')), 'created_by' => $actor->id]);
            AuditEvent::create(['actor_id' => $actor->id, 'action' => 'invitation.created', 'subject_type' => 'supplier_invitation', 'subject_id' => $invitation->id]);
            Notification::route('mail', $email)->notify(new SupplierInvited($token, $invitation->business_name, $invitation->message));

            return [$invitation, $token];
        });
    }

    public function resend(User $actor, SupplierInvitation $invitation): string
    {
        Gate::forUser($actor)->authorize('viewAny', Supplier::class);

        return DB::transaction(function () use ($actor, $invitation): string {
            $locked = SupplierInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->effectiveStatus(), ['invited', 'expired'], true)) {
                throw ValidationException::withMessages(['invitation' => 'An accepted or revoked invitation cannot be resent.']);
            }
            if (User::where('email', $locked->email)->exists() || Supplier::where('business_key', $locked->business_key)->exists() || SupplierInvitation::whereKeyNot($locked->id)->where(fn ($q) => $q->where('active_email_key', hash('sha256', $locked->email))->orWhere('active_business_key', $locked->business_key))->exists()) {
                throw ValidationException::withMessages(['invitation' => 'An account, application, or newer invitation already exists.']);
            }
            $token = Str::random(64);
            $locked->update(['token_hash' => hash('sha256', $token), 'active_email_key' => hash('sha256', $locked->email), 'active_business_key' => $locked->business_key, 'expires_at' => now()->addDays(config('suppliers.invitation_days'))]);
            AuditEvent::create(['actor_id' => $actor->id, 'action' => 'invitation.resent', 'subject_type' => 'supplier_invitation', 'subject_id' => $locked->id]);
            Notification::route('mail', $locked->email)->notify(new SupplierInvited($token, $locked->business_name, $locked->message));

            return $token;
        });
    }

    public function revoke(User $actor, SupplierInvitation $invitation): void
    {
        Gate::forUser($actor)->authorize('viewAny', Supplier::class);
        DB::transaction(function () use ($actor, $invitation): void {
            $locked = SupplierInvitation::whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->effectiveStatus(), ['invited', 'expired'], true)) {
                throw ValidationException::withMessages(['invitation' => 'Only an unused invitation can be revoked.']);
            }
            $locked->update(['status' => 'revoked', 'active_email_key' => null, 'active_business_key' => null]);
            AuditEvent::create(['actor_id' => $actor->id, 'action' => 'invitation.revoked', 'subject_type' => 'supplier_invitation', 'subject_id' => $locked->id]);
        });
    }

    public function accept(string $token, array $data): User
    {
        return DB::transaction(function () use ($token, $data): User {
            $invitation = SupplierInvitation::where('token_hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
            if (! $invitation->isUsable()) {
                throw ValidationException::withMessages(['invitation' => 'This invitation is no longer available. You can apply independently instead.']);
            }
            if (User::where('email', $invitation->email)->exists() || Supplier::where('business_key', $invitation->business_key)->exists()) {
                throw ValidationException::withMessages(['invitation' => 'This email or business already has an account/application. Contact SBC for access.']);
            }
            $user = User::create(['name' => $data['name'], 'email' => $invitation->email, 'password' => $data['password']]);
            $user->roleAssignments()->create(['role' => 'supplier']);
            $supplier = Supplier::create(['owner_id' => $user->id, 'name' => $invitation->business_name, 'business_key' => $invitation->business_key, 'source' => 'admin_invitation', 'status' => 'draft']);
            $invitation->update(['status' => 'accepted', 'accepted_at' => now(), 'accepted_by' => $user->id, 'active_email_key' => null, 'active_business_key' => null]);
            AuditEvent::create(['actor_id' => $user->id, 'action' => 'invitation.accepted', 'subject_type' => 'supplier_invitation', 'subject_id' => $invitation->id, 'context' => ['supplier_id' => $supplier->id]]);
            AuditEvent::create(['actor_id' => $user->id, 'action' => 'supplier.draft_created', 'subject_type' => 'supplier', 'subject_id' => $supplier->id, 'context' => ['invitation_id' => $invitation->id, 'source' => 'admin_invitation']]);

            return $user;
        });
    }
}
