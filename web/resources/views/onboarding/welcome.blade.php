{{-- N05 Buyer welcome --}}
<x-auth-shell workspace="buyer" heading="You're ready to explore" lead="Your buyer account is set up. Start with the materials you need." :step="5">
    <div class="welcome-summary"><h3>Your next steps</h3><p>Browse materials and review specifications. You can request a direct order on eligible listings.</p></div>
    <form method="post" action="{{ route('buyer.onboarding.complete') }}">@csrf<button class="button button-primary sign-in-submit" type="submit">Explore materials <span aria-hidden="true">→</span></button></form>
    <a class="back-link" href="{{ route('buyer.onboarding.profile') }}">Review your profile</a>
</x-auth-shell>
