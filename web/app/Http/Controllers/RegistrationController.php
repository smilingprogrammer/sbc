<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\User;
use App\Rules\ValidAccountPassword;
use App\Services\EmailVerification;
use App\Support\AccountDestination;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegistrationController extends Controller
{
    public function create(Request $request, string $workspace): View|RedirectResponse
    {
        if ($request->user()) {
            abort_unless($request->user()->canEnterWorkspace($workspace), 403);

            return redirect(AccountDestination::for($request->user(), $workspace));
        }

        return view('auth.register', compact('workspace'));
    }

    public function store(Request $request, string $workspace, EmailVerification $verification): RedirectResponse
    {
        abort_if($request->user(), 403);
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(12), new ValidAccountPassword],
        ], ['email.unique' => 'An account already uses this email. Sign in or use password recovery.']);
        $user = DB::transaction(function () use ($data, $workspace): User {
            $user = User::create($data);
            $user->roleAssignments()->create(['role' => $workspace]);
            AuditEvent::create(['actor_id' => $user->id, 'action' => 'account.created', 'subject_type' => 'user', 'subject_id' => $user->id]);

            return $user;
        });
        Auth::login($user);
        $request->session()->regenerate();
        if (app()->environment('staging') && config('auth.skip_signup_verification')) {
            $user->forceFill(['email_verified_at' => now()])->save();
            AuditEvent::create(['actor_id' => $user->id, 'action' => 'account.verification_skipped_for_staging', 'subject_type' => 'user', 'subject_id' => $user->id]);

            return redirect(AccountDestination::for($user, $workspace));
        }
        $sent = $verification->send($user, $workspace);

        return redirect()->route($workspace.'.verification.notice')->with('status', $sent ? 'Your verification code has been sent.' : 'We could not send your code. Please try resending it in a minute.');
    }
}
