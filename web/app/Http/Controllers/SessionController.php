<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\User;
use App\Support\AccountDestination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function create(Request $request, string $workspace)
    {
        if ($request->user()) {
            abort_unless($request->user()->canEnterWorkspace($workspace), 403);

            return redirect(AccountDestination::for($request->user(), $workspace));
        }

        return view('auth.sign-in', compact('workspace'));
    }

    public function store(Request $request, string $workspace)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:254'], 'password' => ['required', 'string', 'max:1024']]);
        $email = Str::lower(trim($data['email']));
        $key = 'login:'.hash('sha256', $email.'|'.$request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Please try again in '.RateLimiter::availableIn($key).' seconds.']);
        }
        $user = User::where('email', $email)->first();
        // The dummy comparison keeps password hashing work on unknown accounts too.
        $matches = Hash::check($data['password'], $user?->password ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if (! $user || ! $matches || ! $user->canEnterWorkspace($workspace)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'These credentials do not match an account for this sign-in page.']);
        }
        RateLimiter::clear($key);
        Auth::login($user);
        $request->session()->regenerate();
        AuditEvent::create(['actor_id' => $user->id, 'action' => 'session.started', 'subject_type' => 'user', 'subject_id' => $user->id]);

        $destination = AccountDestination::for($user, $workspace);
        $intended = $request->session()->pull('url.intended');
        if (is_string($intended) && $destination === route($workspace.'.home')) {
            $target = parse_url($intended);
            $home = parse_url($destination);
            if ($target !== false && ! isset($target['user']) && ! isset($target['pass'])
                && ($target['scheme'] ?? null) === ($home['scheme'] ?? null)
                && ($target['host'] ?? null) === ($home['host'] ?? null)
                && ($target['port'] ?? null) === ($home['port'] ?? null)
                && str_starts_with($target['path'] ?? '', '/'.$workspace.'/')) {
                $destination = $intended;
            }
        }

        return redirect($destination);
    }

    public function destroy(Request $request, string $workspace)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route($workspace.'.login')->with('status', 'You have been signed out.');
    }
}
