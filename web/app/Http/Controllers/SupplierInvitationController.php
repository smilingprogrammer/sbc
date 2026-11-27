<?php

namespace App\Http\Controllers;

use App\Models\SupplierInvitation;
use App\Rules\ValidAccountPassword;
use App\Services\EmailVerification;
use App\Services\SupplierInvitations;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class SupplierInvitationController extends Controller
{
    public function show(Request $request, string $token): View
    {
        $invitation = SupplierInvitation::where('token_hash', hash('sha256', $token))->first();

        return view('supplier.invitation', ['invitation' => $invitation && $invitation->isUsable() ? $invitation : null, 'token' => $token, 'workspace' => 'supplier']);
    }

    public function accept(Request $request, string $token, SupplierInvitations $invitations, EmailVerification $verification): RedirectResponse
    {
        abort_if($request->user(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:255'], 'password' => ['required', 'string', 'confirmed', Password::min(12), new ValidAccountPassword]]);
        try {
            $user = $invitations->accept($token, $data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['invitation' => 'An account or application was just created with these details. Contact SBC for access.']);
        }
        Auth::login($user);
        $request->session()->regenerate();
        $sent = $verification->send($user, 'supplier');

        return redirect()->route('supplier.verification.notice')->with('status', $sent ? 'Account created. Check your email for the verification code.' : 'Account created. Code delivery failed; please request another code.');
    }
}
