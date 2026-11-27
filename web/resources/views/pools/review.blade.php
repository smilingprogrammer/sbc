@php($amount = $quantity * $pool->offer['unit_price_minor'])
<x-layout title="Review contribution">
    <div class="page workflow-page">
        <a class="back-link" href="{{ route('buyer.pools.show', $pool) }}">← Offer details</a>
        <header class="workflow-heading"><h1>Review contribution</h1></header>
        <x-validation-summary />
        <div class="case-grid">
            <x-order-offer :offer="$pool->offer + ['quantity' => $quantity]" />
            <section class="workflow-panel">
                <x-order-cost :offer="$pool->offer + ['goods_total_minor' => $amount, 'order_total_minor' => $amount]" />
                <p>The group order needs the full target and supplier acceptance before the deadline. Funding is simulated.</p>
                <form method="post" action="{{ route('buyer.pools.contribute', $pool) }}">
                    @csrf
                    <input type="hidden" name="confirmation" value="{{ $confirmation }}">
                    <fieldset class="review-checks">
                        <legend>Consent</legend>
                        <label><input type="checkbox" name="consent" value="1" required> I agree to offer #{{ $pool->id }} and the quantity and total shown.</label>
                    </fieldset>
                    <button class="button button-primary">Submit contribution</button>
                </form>
            </section>
        </div>
    </div>
</x-layout>
