<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AuditEvent;
use App\Models\User;
use App\Notifications\PortalResetPassword;
use App\Rules\ValidAccountPassword;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    private function portalConstraint(string $workspace): \Closure
    {
        $roles = array_map(fn (Role $role) => $role->value, array_filter(Role::cases(), fn (Role $role) => $role->workspace() === $workspace));

        return fn (Builder $query) => $query->whereHas('roleAssignments', fn (Builder $assignment) => $assignment->whereIn('role', $roles));
    }

    public function request(string $workspace): View
    {
        return view('auth.forgot', compact('workspace'));
    }

    public function send(Request $request, string $workspace): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate(['email' => ['required', 'email', 'max:254']]);
        Password::broker($workspace)->sendResetLink(['email' => $data['email'], $this->portalConstraint($workspace)], function (User $user, string $token) use ($workspace): void {
            $user->notify(new PortalResetPassword($token, $workspace));
        });

        return redirect()->route($workspace.'.password.sent');
    }

    public function sent(string $workspace): View
    {
        return view('auth.reset-sent', compact('workspace'));
    }

    public function edit(Request $request, string $token, string $workspace): View
    {
        return view('auth.reset', ['workspace' => $workspace, 'token' => $token, 'email' => is_string($request->query('email')) ? $request->query('email') : '']);
    }

    public function update(Request $request, string $workspace): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'token' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'confirmed', 'max:128', PasswordRule::min(12), new ValidAccountPassword]]);
        $status = DB::transaction(function () use ($workspace, $data) {
            // Serialize token consumption for this account before the broker checks its token.
            $user = User::query()->where('email', $data['email'])->lockForUpdate()->first();
            if (! $user || ! $user->canEnterWorkspace($workspace)) {
                return Password::INVALID_USER;
            }

            return Password::broker($workspace)->reset([...$data, $this->portalConstraint($workspace)], function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                DB::table('sessions')->where('user_id', $user->id)->delete();
                AuditEvent::create(['actor_id' => $user->id, 'action' => 'password.reset', 'subject_type' => 'user', 'subject_id' => $user->id]);
                DB::afterCommit(fn () => event(new PasswordReset($user)));
            });
        }, 3);
        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or expired. Please request another link.']);
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($workspace.'.login')->with('status', 'Your password has been updated. Sign in with your new password.');
    }
}
