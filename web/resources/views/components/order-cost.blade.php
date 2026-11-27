@props(['offer'])
<h2>Order cost</h2>
<dl class="spec-list">
    <div><dt>Unit price</dt><dd>{{ \App\Models\Product::formatMoney($offer['unit_price_minor'], $offer['currency']) }}</dd></div>
    <div><dt>Goods total</dt><dd><strong>{{ \App\Models\Product::formatMoney($offer['goods_total_minor'], $offer['currency']) }}</strong></dd></div>
    @if(isset($offer['order_total_minor']))
        @if($offer['fulfillment'] === 'delivery')
            <div><dt>Delivery fee</dt><dd>{{ \App\Models\Product::formatMoney($offer['delivery_fee_minor'], $offer['currency']) }}</dd></div>
        @endif
        <div><dt>Order total</dt><dd><strong>{{ \App\Models\Product::formatMoney($offer['order_total_minor'], $offer['currency']) }}</strong></dd></div>
    @else
        <div><dt>Delivery cost</dt><dd>To be agreed</dd></div>
    @endif
</dl>
