@props(['product','headingLevel'=>3])
<div class="pricing-summary">@if($headingLevel === 2)<h2>Quantity pricing</h2>@else<h3>Quantity pricing</h3>@endif<p class="field-hint">One unit price applies to the whole quantity. Goods only; delivery and any applicable charges are separate.</p><table class="tier-table"><thead><tr><th scope="col">Quantity ({{ $product->unit }})</th><th scope="col">Price per {{ $product->unit }}</th></tr></thead><tbody>
@php($bands = array_merge([['minimum_quantity'=>$product->minimum_quantity,'price_minor'=>$product->price_minor]],$product->price_tiers ?? []))
@foreach($bands as $index=>$band)<tr><td>{{ $band['minimum_quantity'] }}{{ isset($bands[$index+1]) ? '–'.($bands[$index+1]['minimum_quantity']-1) : '+' }}</td><td>{{ $product->formattedPrice($band['price_minor']) }}</td></tr>@endforeach
</tbody></table></div>
