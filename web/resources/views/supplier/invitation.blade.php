{{-- N11 Supplier invitation acceptance --}}
<x-auth-shell workspace="supplier" :heading="$invitation ? 'You are invited to join SBC' : 'Invitation unavailable'" :lead="$invitation ? 'Create your account, then complete your business application for SBC review.' : 'This invitation may have expired, been revoked or already been accepted.'">

    @if($invitation)
        <dl class="spec-list"><div><dt>Business</dt><dd>{{ $invitation->business_name }}</dd></div><div><dt>Invited email</dt><dd>{{ $invitation->email }}</dd></div></dl>
        @guest<form method="post" action="{{ route('supplier.invitation.accept',$token) }}">@csrf<x-form-field name="name" label="Your name" :value="$invitation->contact_name" required maxlength="255" autocomplete="name" /><x-form-field name="password" label="Set password" type="password" required minlength="12" maxlength="72" autocomplete="new-password" hint="Use at least 12 characters." /><x-form-field name="password_confirmation" label="Confirm password" type="password" required minlength="12" maxlength="72" autocomplete="new-password" /><button class="button button-primary sign-in-submit" type="submit">Accept invitation →</button></form>@else<p class="review-note">Sign out before creating an invited account.</p>@endguest
        <p class="auth-footnote">An invitation is not approval to supply. Your business application still needs review.</p>
    @endif
    <p class="auth-footnote">An invitation is optional. <a class="inline-link" href="{{ route('supplier.register') }}">Apply independently</a> or <a class="inline-link" href="{{ route('supplier.login') }}">sign in</a>.</p>
</x-auth-shell>
