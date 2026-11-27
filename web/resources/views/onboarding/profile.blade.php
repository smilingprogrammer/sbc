{{-- N03 Buyer profile --}}
<x-auth-shell workspace="buyer" heading="Tell us how you buy" lead="This helps us use the right details for your purchases." :step="auth()->user()->buyer_onboarded_at ? null : 3">
    <form method="post" action="{{ route('buyer.onboarding.profile.store') }}" x-data="{ type: @js(old('type', $profile?->type ?? 'individual')) }">@csrf
        <fieldset class="profile-choices"><legend class="field-label">Buying as</legend>
            <label><input type="radio" name="type" value="individual" x-model="type" @checked(old('type', $profile?->type ?? 'individual') === 'individual')>Individual</label>
            <label><input type="radio" name="type" value="business" x-model="type" @checked(old('type', $profile?->type) === 'business')>Business</label>
        </fieldset>
        @error('type')<p class="field-error">{{ $message }}</p>@enderror
        <div x-show="type === 'business'"><x-form-field name="business_name" label="Business name" :value="$profile?->business_name" maxlength="255" autocomplete="organization" x-bind:required="type === 'business'" /></div>
        <button class="button button-primary sign-in-submit" type="submit">{{ auth()->user()->buyer_onboarded_at ? 'Save profile' : 'Continue' }} <span aria-hidden="true">→</span></button>
    </form>
    @if(auth()->user()->buyer_onboarded_at)<a class="back-link" href="{{ route('buyer.home') }}">← Back to account</a>@endif
</x-auth-shell>
