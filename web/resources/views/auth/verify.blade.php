{{-- N02 Contact verification; the same code behavior serves each portal. --}}
<x-auth-shell :workspace="$workspace" heading="Verify your email" lead="Enter the six-digit code sent to your email address." :step="$workspace === 'buyer' ? 2 : null">
    <p class="verification-email">{{ auth()->user()->email }}</p>
    <form method="post" action="{{ route($workspace.'.verification.verify') }}">
        @csrf
        <x-form-field name="code" label="Six-digit code" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" minlength="6" required hint="Codes expire after 10 minutes. Use the most recent code." />
        <button class="button button-primary sign-in-submit" type="submit">Verify email <span aria-hidden="true">→</span></button>
    </form>
    <form class="resend-form" method="post" action="{{ route($workspace.'.verification.send') }}">@csrf<button class="text-button" type="submit">Send another code</button></form>
    <p class="field-hint">You can request another code after one minute.</p>
    @if(app()->environment('local') && config('mail.default') === 'log')<p class="auth-footnote">Local development: verification emails are written to the server mail log. No email is delivered to an inbox.</p>@endif
</x-auth-shell>
