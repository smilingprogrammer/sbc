{{-- N01 Buyer signup / N10 Supplier signup --}}
<x-auth-shell :workspace="$workspace" :heading="$workspace === 'buyer' ? 'Create your buyer account' : 'Create your supplier account'" :lead="$workspace === 'buyer' ? 'A few details, then you can start exploring materials.' : 'Registration is open. No invitation is required.'" :step="$workspace === 'buyer' ? 1 : null">
    <form method="post" action="{{ route($workspace.'.register.store') }}">
        @csrf
        <x-form-field name="name" :label="$workspace === 'supplier' ? 'Full name or contact representative' : 'Your name'" autocomplete="name" required maxlength="255" />
        <x-form-field name="email" :label="$workspace === 'supplier' ? 'Work email address' : 'Email'" type="email" autocomplete="email" required maxlength="254" />
        <x-form-field name="password" label="Password" type="password" autocomplete="new-password" required minlength="12" maxlength="128" hint="Use at least 12 characters." />
        <x-form-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required minlength="12" maxlength="128" />
        <button class="button button-primary sign-in-submit" type="submit">Create {{ $workspace }} account <span aria-hidden="true">→</span></button>
    </form>
    @if($workspace === 'supplier')<p class="auth-footnote">After creating your account, your business will still need SBC approval before you can supply. Product listings are reviewed separately.</p>@endif
    <p class="auth-footnote">Already registered? <a class="inline-link" href="{{ route($workspace.'.login') }}">Sign in</a></p>
</x-auth-shell>
