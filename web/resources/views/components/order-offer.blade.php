@props(['offer'])
<section class="workflow-panel" aria-labelledby="order-material">
    <p class="eyebrow">Material &amp; delivery</p>
    <h2 id="order-material">{{ $offer['product_name'] }}</h2>
    <p>{{ $offer['specification'] }}</p>
    <dl class="spec-list">
        <div><dt>Supplier</dt><dd>{{ $offer['supplier_name'] }}</dd></div>
        <div><dt>Quantity</dt><dd>{{ number_format($offer['quantity']) }} {{ Str::plural($offer['unit'], $offer['quantity']) }}</dd></div>
        <div><dt>Dispatch origin</dt><dd>{{ $offer['dispatch_origin'] }}</dd></div>
        <div><dt>Service market</dt><dd>{{ $offer['market'] }}</dd></div>
        @if(isset($offer['fulfillment']))
            <div><dt>Receive by</dt><dd>{{ $offer['fulfillment'] === 'pickup' ? 'Depot pickup' : 'Delivery' }}</dd></div>
            @if($offer['fulfillment'] === 'delivery')
                <div><dt>Delivery address</dt><dd class="order-address">{{ $offer['delivery_address'] }}</dd></div>
            @endif
        @endif
        @if(isset($offer['available_on']))
            <div><dt>Quoted availability</dt><dd>{{ $offer['available_on'] }}</dd></div>
        @endif
        @if($offer['dispatch_days'] !== null)
            <div><dt>Estimated dispatch</dt><dd>{{ $offer['dispatch_days'] }} {{ Str::plural('day', $offer['dispatch_days']) }} after acceptance</dd></div>
        @endif
    </dl>
    <p>{{ $offer['delivery_terms'] }}</p>
</section>
