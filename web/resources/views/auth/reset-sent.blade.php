{{-- N08 / N24 / N28 Reset link confirmation --}}
<x-auth-shell :workspace="$workspace" heading="Check your inbox" lead="If an account with that email has access to this portal, we will send a password reset link.">
    <p class="form-explanation">For your privacy, this message is the same whether or not an account exists. If you recently requested a link, allow a minute before trying again.</p>
    <a class="button button-primary sign-in-submit" href="{{ route($workspace.'.login') }}">Back to sign in</a>
    <a class="back-link" href="{{ route($workspace.'.password.request') }}">Try another email</a>
    @if(app()->environment('local') && config('mail.default') === 'log')<p class="auth-footnote">Local development: reset emails are written to the server mail log. No email is delivered to an inbox.</p>@endif
</x-auth-shell>
