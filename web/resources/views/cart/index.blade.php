<x-layout title="Your cart"><div class="page workflow-page"><header class="workflow-heading"><h1>Your cart</h1><p>Set quantities and delivery details for each material. Each listing becomes a separate order request, with its own supplier confirmation and delivery charge.</p></header>
@if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif<x-validation-summary />
@forelse($items as $id=>$item)
@php($product = $products->get($id))
<section class="workflow-panel">
@if($product)<div class="section-heading">@if($product->imageUrl(true))<img class="order-thumb" src="{{ $product->imageUrl(true) }}" alt="{{ $product->name }}" width="96" height="96">@endif<div><h2><a href="{{ route('products.show',$product->slug) }}">{{ $product->name }}</a></h2><p>{{ $product->supplier->name }} · {{ $product->formattedPrice($product->unitPriceForQuantity((int)$item['quantity'])) }} / {{ $product->unit }}</p></div></div>
<form data-track-changes method="post" action="{{ route('buyer.cart.save',$id) }}" x-data="{ delivery: @js($item['fulfillment']) }">@csrf
<label class="field-label" for="quantity-{{ $id }}">Quantity ({{ $product->unit }})</label><input id="quantity-{{ $id }}" name="quantity" type="number" min="{{ $product->minimum_quantity }}" max="{{ $product->stock_quantity }}" required value="{{ $item['quantity'] }}"><p>Minimum {{ $product->minimum_quantity }} · Available {{ $product->stock_quantity }}</p>
<label class="field-label" for="market-{{ $id }}">Service market</label><select id="market-{{ $id }}" name="market">@foreach($product->served_markets as $market)<option @selected($item['market'] === $market)>{{ $market }}</option>@endforeach</select>
<label class="field-label" for="fulfillment-{{ $id }}">Receive your order</label><select id="fulfillment-{{ $id }}" name="fulfillment" x-model="delivery"><option value="pickup">Pickup · {{ $product->location }}</option>@if($product->delivery_fee_minor !== null)<option value="delivery">Delivery · {{ $product->formattedPrice($product->delivery_fee_minor) }}</option>@endif</select>
@if($product->delivery_fee_minor !== null)<div x-show="delivery === 'delivery'"><label class="field-label" for="address-{{ $id }}">Delivery address</label><textarea id="address-{{ $id }}" name="delivery_address" maxlength="500" :required="delivery === 'delivery'" :disabled="delivery !== 'delivery'">{{ $item['delivery_address'] ?? '' }}</textarea></div>@endif
<button class="button button-secondary">Save item changes</button></form>
@else<h2>Material unavailable</h2><p>This listing is no longer available. Remove it to continue.</p>@endif
<form method="post" action="{{ route('buyer.cart.save',$id) }}">@csrf<button name="action" value="remove" class="text-button">Remove item</button></form></section>
@empty<section class="empty-state"><h2>Your cart is empty</h2><p>Choose a material, enter your quantity and add it to your cart.</p></section>@endforelse
<a class="button button-secondary" href="{{ route('catalog') }}">Continue browsing</a>
@if(count($items))<form method="post" action="{{ route('buyer.cart.review') }}">@csrf<p>Save any item changes before reviewing. Availability and prices are checked again at submission.</p><button class="button button-primary">Review all items</button></form>@endif
</div></x-layout>
