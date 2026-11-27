{{-- N07 / N23 / N27 Password recovery --}}
<x-auth-shell :workspace="$workspace" heading="Reset your password" lead="Enter the email address registered for this portal.">
    <form method="post" action="{{ route($workspace.'.password.email') }}">@csrf
        <x-form-field name="email" label="Email" type="email" autocomplete="email" required maxlength="254" />
        <button class="button button-primary sign-in-submit" type="submit">Request reset link <span aria-hidden="true">→</span></button>
    </form>
    <a class="back-link" href="{{ route($workspace.'.login') }}">← Back to sign in</a>
</x-auth-shell>
