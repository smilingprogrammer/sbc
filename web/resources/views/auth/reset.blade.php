{{-- N09 / N25 / N29 Password reset --}}
<x-auth-shell :workspace="$workspace" heading="Choose a new password" lead="Enter and confirm your new password.">
    <form method="post" action="{{ route($workspace.'.password.update') }}">@csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form-field name="email" label="Email" :value="$email" type="email" autocomplete="username" required maxlength="254" />
        <x-form-field name="password" label="New password" type="password" autocomplete="new-password" required minlength="12" maxlength="128" hint="Use at least 12 characters." />
        <x-form-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required minlength="12" maxlength="128" />
        <button class="button button-primary sign-in-submit" type="submit">Update password <span aria-hidden="true">→</span></button>
    </form>
    <a class="back-link" href="{{ route($workspace.'.password.request') }}">Request another link</a>
</x-auth-shell>
