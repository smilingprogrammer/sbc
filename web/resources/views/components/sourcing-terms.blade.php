@props(['terms'])
<dl class="spec-list">
    <div><dt>Offered specification</dt><dd class="order-address">{{ $terms['specification'] }}</dd></div>
    <div><dt>Quantity</dt><dd>{{ number_format($terms['quantity']) }} {{ $terms['unit'] }}</dd></div>
    <div><dt>Unit price</dt><dd>{{ \App\Models\Product::formatMoney($terms['unit_price_minor'], $terms['currency']) }}</dd></div>
    <div><dt>Goods total</dt><dd>{{ \App\Models\Product::formatMoney($terms['goods_total_minor'], $terms['currency']) }}</dd></div>
    <div><dt>Delivery cost</dt><dd>{{ $terms['delivery_fee_minor'] === null ? 'Unquoted' : \App\Models\Product::formatMoney($terms['delivery_fee_minor'], $terms['currency']) }}</dd></div>
    <div><dt>Quote total</dt><dd>{{ $terms['total_minor'] === null ? 'Incomplete' : \App\Models\Product::formatMoney($terms['total_minor'], $terms['currency']) }}</dd></div>
    <div><dt>Available on</dt><dd>{{ $terms['available_on'] }}</dd></div>
    <div><dt>Service market</dt><dd>{{ $terms['market'] }}</dd></div>
    @if($terms['fulfillment'] ?? null)
        <div><dt>Method</dt><dd>{{ $terms['fulfillment'] === 'pickup' ? 'Depot pickup' : 'Delivery' }}</dd></div>
        <div><dt>Dispatch depot</dt><dd>{{ $terms['dispatch_origin'] }}</dd></div>
    @endif
    <div><dt>Fulfillment terms</dt><dd class="order-address">{{ $terms['delivery_terms'] }}</dd></div>
</dl>
