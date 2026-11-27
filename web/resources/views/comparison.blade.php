{{-- B02: supplier comparison table and order-scenario sidebar, scoped to implemented features. --}}
<x-layout title="Supplier comparison & product selection">
<div class="page comparison-page comparison-workbench">
    <a class="back-link" href="{{ route('catalog',['comparison'=>$products->pluck('id')->all()]) }}">← Back to materials</a>
    <header class="workflow-heading"><p class="eyebrow">Materials / Supplier comparison</p><h1>Supplier comparison & product selection</h1><p>Compare material grades, packaging, minimum quantities and delivery coverage before choosing.</p></header>
    <x-validation-summary />
    @if($products->isEmpty())
        <section class="empty-state"><h2>Choose materials to compare</h2><p>Select two or three available listings in the catalog.</p><a class="button button-primary" href="{{ route('catalog') }}">Browse materials →</a></section>
    @else
    <div class="comparison-workspace">
        <aside class="comparison-scenario"><h2>Order scenario</h2>
            <form method="get">@foreach($products as $product)<input type="hidden" name="products[]" value="{{ $product->id }}">@endforeach
                <label class="field-label" for="quantity">Quantity{{ $comparable ? ' ('.$products->first()->unit.')' : '' }}</label><input id="quantity" name="quantity" type="number" min="1" max="100000000" required value="{{ $quantity }}">
                <button class="button button-secondary" type="submit">Update quantity</button>
            </form>
            <div class="filter-note"><p class="eyebrow">Comparable specifications</p><p>Check grade, packaging and delivery scope. A shared category or unit does not establish equivalence.</p></div>
        </aside>
        <section aria-labelledby="supplier-records">
            <div class="section-heading"><h2 id="supplier-records">{{ $products->count() }} supplier offers</h2><span class="case-reference">Goods-only estimates</span></div>
            @if(!$comparable)<p class="review-note">These listings use different categories, units or currencies. Shared-quantity totals are unavailable. Choose matching categories, units and currencies for quantity pricing.</p>@endif
            <p class="review-note">Prices cover goods only. Delivery and any applicable charges are separate. No payment or order is created here.</p>
            <div class="table-scroll comparison-table-wrap" role="region" aria-label="Supplier comparison" tabindex="0"><table class="data-table comparison-table">
                <thead><tr><th scope="col">Supplier record</th><th scope="col">Quoted unit price</th><th scope="col">Goods total</th><th scope="col">Delivered scope / origin</th><th scope="col">Buyer minimum</th><th scope="col">Dispatch estimate</th><th scope="col">Material specification</th><th scope="col">Action</th></tr></thead>
                <tbody>@foreach($products as $product)
                @php($price=$comparable ? $product->unitPriceForQuantity($quantity) : null)
                @php($total=$comparable ? $product->goodsTotalForQuantity($quantity) : null)
                <tr><td><div class="listing-identity">@if($product->imageUrl(true))<img class="listing-thumb" src="{{ $product->imageUrl(true) }}" alt="{{ $product->images->first()?->alt ?: $product->name }}">@endif<div><strong>{{ $product->supplier->name }}</strong><small>{{ $product->name }}</small>@if($product->is_demo)<small>Illustrative sample listing</small>@endif</div></div></td>
                    <td>@if($price !== null)<strong class="comparison-unit-price">{{ $product->formattedPrice($price) }}</strong><small>/ {{ $product->unit }} at {{ $quantity }} {{ Str::plural($product->unit,$quantity) }}</small>@else<span>{{ $comparable ? 'Below minimum order' : 'Different sale basis' }}</span>@endif<details class="comparison-tiers"><summary>Quantity tiers</summary><x-price-tiers :product="$product" /></details></td>
                    <td>{{ $total !== null ? $product->formattedPrice($total) : '—' }}@if($quantity>$product->stock_quantity && !$product->is_demo)<small>Availability needs confirmation</small>@endif</td>
                    <td>{{ implode(', ',$product->served_markets ?? []) ?: 'Not provided' }}<small>{{ $product->location }}</small></td>
                    <td>{{ $product->minimum_quantity }} {{ Str::plural($product->unit,$product->minimum_quantity) }}<small>{{ $quantity >= $product->minimum_quantity ? 'Quantity qualifies' : 'Below minimum order' }}</small></td>
                    <td>{{ $product->dispatch_days !== null ? $product->dispatch_days.' '.Str::plural('day',$product->dispatch_days) : 'Not provided' }}<small>After acceptance</small></td>
                    <td>{{ $product->specification }}<small>Sale unit: {{ $product->unit }}</small></td>
                    <td><a class="button button-secondary" href="{{ route('products.show',['slug'=>$product->slug,'comparison'=>$products->pluck('id')->all()]) }}">View material →</a></td></tr>
                @endforeach</tbody>
            </table></div>
        </section>
    </div>
    @endif
</div>
</x-layout>
