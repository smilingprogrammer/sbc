{{-- N04 Delivery location --}}
<x-auth-shell workspace="buyer" heading="Where do you need materials?" lead="Save a delivery area now, or add it when you are ready to buy." :step="auth()->user()->buyer_onboarded_at ? null : 4">
    <form method="post" action="{{ route('buyer.onboarding.location.store') }}">@csrf
        <x-form-field name="city" label="City or area" :value="$profile->city" required maxlength="120" autocomplete="address-level2" />
        <x-form-field name="address_line" label="Street or site address (optional)" :value="$profile->address_line" maxlength="255" autocomplete="street-address" />
        <button class="button button-primary sign-in-submit" type="submit" name="action" value="save">{{ auth()->user()->buyer_onboarded_at ? 'Save location' : 'Save and continue' }} <span aria-hidden="true">→</span></button>
    </form>
    @unless(auth()->user()->buyer_onboarded_at)<form class="resend-form" method="post" action="{{ route('buyer.onboarding.location.store') }}">@csrf<button class="text-button" name="action" value="skip" type="submit">Skip for now</button></form>@else<a class="back-link" href="{{ route('buyer.home') }}">← Back to account</a>@endunless
</x-auth-shell>
