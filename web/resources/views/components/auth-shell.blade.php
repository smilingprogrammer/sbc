@props(['workspace', 'heading', 'lead' => '', 'step' => null])
<x-layout :title="$heading">
@if($workspace === 'supplier' && auth()->check() && auth()->user()->hasVerifiedEmail() && auth()->user()->canEnterWorkspace('supplier'))<div class="page"><x-workspace-nav workspace="supplier" /></div>@endif
<div class="page auth-layout">
    <section class="auth-story">
        <p class="eyebrow">SBC · {{ ucfirst($workspace) }} {{ $workspace === 'buyer' ? 'account' : 'portal' }}</p>
        <h1>{{ match($workspace) { 'supplier' => 'Build your business with the right buyers.', 'admin' => 'Keep every decision accountable.', default => 'Your next build starts here.' } }}</h1>
        <p>{{ match($workspace) { 'supplier' => 'Apply independently or accept an invitation. Our team reviews your business before selling access is enabled.', 'admin' => 'Staff access is assigned by invitation. Your account only has the permissions assigned to your role.', default => 'Find construction materials, compare specifications and bring your purchasing together.' } }}</p>
        @if($workspace === 'supplier' && request()->routeIs('supplier.application.edit'))
            <ol class="onboarding-steps" aria-label="Supplier application progress"><li><span>✓</span><span>Supplier account</span></li><li aria-current="step"><span>02</span><span>Business essentials</span></li><li><span>03</span><span>Review & workspace access</span></li></ol>
        @elseif($step)
            <ol class="onboarding-steps" aria-label="Account setup progress">
                @foreach(['Account details', 'Verify email', 'Buying profile', 'Delivery location', 'Ready to explore'] as $label)
                    <li @if($loop->iteration === $step) aria-current="step" @endif><span>{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span>{{ $label }}</span></li>
                @endforeach
            </ol>
        @else
            <div class="auth-step"><span>01</span><div><strong>Your own workspace</strong><p>Account access stays within this portal.</p></div></div>
            <div class="auth-step"><span>02</span><div><strong>{{ $workspace === 'supplier' ? 'Approval before selling' : 'Clear next steps' }}</strong><p>{{ $workspace === 'supplier' ? 'Creating an account does not approve your business or publish products.' : 'Review your account details and continue where you left off.' }}</p></div></div>
        @endif
    </section>
    <section class="auth-panel" aria-labelledby="form-heading">
        <h2 id="form-heading">{{ $heading }}</h2>
        @if($step)<p class="mobile-step">Step {{ $step }} of 5 · {{ ['Account details','Verify email','Buying profile','Delivery location','Ready to explore'][$step-1] }}</p>@endif
        @if($lead)<p>{{ $lead }}</p>@endif
        <x-validation-summary />
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        {{ $slot }}
    </section>
</div>
</x-layout>
