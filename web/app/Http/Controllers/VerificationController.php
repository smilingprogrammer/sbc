<?php

namespace App\Http\Controllers;

use App\Services\EmailVerification;
use App\Support\AccountDestination;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class VerificationController extends Controller
{
    public function show(Request $request, string $workspace): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect(AccountDestination::for($request->user(), $workspace));
        }

        return view('auth.verify', compact('workspace'));
    }

    public function verify(Request $request, string $workspace, EmailVerification $verification): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/']]);
        if (! $verification->verify($request->user(), $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is incorrect, expired, or has reached its attempt limit. Request another code if needed.']);
        }

        $request->user()->refresh();

        return redirect(AccountDestination::for($request->user(), $workspace));
    }

    public function resend(Request $request, string $workspace, EmailVerification $verification): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect(AccountDestination::for($request->user(), $workspace));
        }
        $sent = $verification->send($request->user(), $workspace);

        return back()->with('status', $sent ? 'A new verification code has been sent.' : 'We could not send your code. Please try again in a minute.');
    }
}
