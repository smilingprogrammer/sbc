<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\EmailVerificationCode;
use App\Models\User;
use App\Notifications\VerifyEmailCode;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Throwable;

class EmailVerification
{
    public function send(User $user, string $workspace): bool
    {
        if ($user->hasVerifiedEmail()) {
            return true;
        }
        $code = (string) random_int(100000, 999999);
        DB::transaction(function () use ($user, $code) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $previous = EmailVerificationCode::where('user_id', $user->id)->first();
            if ($previous && $previous->sent_at->gt(now()->subMinute())) {
                throw ValidationException::withMessages(['code' => 'Please wait a minute before requesting another code.']);
            }
            EmailVerificationCode::updateOrCreate(['user_id' => $user->id], [
                'email' => $user->email, 'code_hash' => Hash::make($code), 'attempts' => 0,
                'expires_at' => now()->addMinutes(10), 'sent_at' => now(),
            ]);
        });
        try {
            $user->notify(new VerifyEmailCode($code, $workspace));

            return true;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }

    public function verify(User $user, string $code): bool
    {
        if ($user->hasVerifiedEmail()) {
            return true;
        }
        $verified = DB::transaction(function () use ($user, $code): bool {
            $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($lockedUser->hasVerifiedEmail()) {
                return true;
            }
            $record = EmailVerificationCode::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $record || $record->email !== $lockedUser->email || $record->expires_at->isPast() || $record->attempts >= 5) {
                return false;
            }
            if (! Hash::check($code, $record->code_hash)) {
                $record->increment('attempts');

                return false;
            }
            $lockedUser->markEmailAsVerified();
            $record->delete();
            AuditEvent::create(['actor_id' => $user->id, 'action' => 'contact.verified', 'subject_type' => 'user', 'subject_id' => $user->id]);

            return true;
        });
        if ($verified) {
            event(new Verified($user->fresh()));
        }

        return $verified;
    }
}
