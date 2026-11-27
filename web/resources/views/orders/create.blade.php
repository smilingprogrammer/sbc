<x-layout title="Request a direct order">
    <div class="page workflow-page">
        <a class="back-link" href="{{ route('products.show', $product->slug) }}">← Back to material</a>
        <header class="workflow-heading"><h1>Request a direct order</h1></header>
        <x-validation-summary />
        <div class="case-grid">
            <section class="workflow-panel">
                <div class="section-heading">
                    @if($product->imageUrl(true))
                        <img class="order-thumb" src="{{ $product->imageUrl(true) }}" alt="{{ $product->images->first()?->alt ?: $product->name }}" width="96" height="96">
                    @endif
                    <div><p class="eyebrow">{{ $product->supplier->name }}</p><h2>{{ $product->name }}</h2></div>
                </div>
                <p>{{ $product->specification }}</p>
                <p>Base price {{ $product->formattedPrice() }} per {{ $product->unit }}.</p>
                <x-price-tiers :product="$product" :heading-level="3" />
            </section>
            <section class="workflow-panel">
                <h2>Order details</h2>
                @if($product->stock_quantity >= $product->minimum_quantity)
                    <form method="post" x-data="{ fulfillment: @js(old('fulfillment', request()->query('fulfillment')) === 'delivery' && $product->delivery_fee_minor !== null ? 'delivery' : 'pickup') }" action="{{ route('buyer.orders.review', $product) }}">
                        @csrf
                        <label class="field-label" for="quantity">Quantity ({{ Str::plural($product->unit) }})</label>
                        <input type="number" name="quantity" id="quantity" min="{{ $product->minimum_quantity }}" max="{{ $product->stock_quantity }}" value="{{ is_scalar(old('quantity', request()->query('quantity'))) ? old('quantity', request()->query('quantity')) : $product->minimum_quantity }}" required aria-describedby="order-minimum">
                        <p id="order-minimum">Minimum {{ number_format($product->minimum_quantity) }}. Available stock {{ number_format($product->stock_quantity) }}.</p>
                        <label class="field-label" for="market">Service market</label>
                        <select id="market" name="market" required>
                            <option value="">Choose a market</option>
                            @foreach($product->served_markets as $market)
                                <option value="{{ $market }}" @selected(old('market', request()->query('market')) === $market || (!old('market', request()->query('market')) && count($product->served_markets) === 1))>{{ $market }}</option>
                            @endforeach
                        </select>
                        <label class="field-label" for="fulfillment">Receive your order</label>
                        <select id="fulfillment" name="fulfillment" x-model="fulfillment">
                            <option value="pickup">Pickup at {{ $product->location }}</option>
                            @if($product->delivery_fee_minor !== null)
                                <option value="delivery" @selected(old('fulfillment', request()->query('fulfillment')) === 'delivery')>Delivery · {{ $product->formattedPrice($product->delivery_fee_minor) }}</option>
                            @endif
                        </select>
                        @if($product->delivery_fee_minor !== null)
                            <div x-show="fulfillment === 'delivery'">
                                <label class="field-label" for="delivery_address">Delivery address</label>
                                <textarea id="delivery_address" name="delivery_address" rows="3" maxlength="500" autocomplete="street-address" :required="fulfillment === 'delivery'" :disabled="fulfillment !== 'delivery'">{{ is_string(old('delivery_address')) ? old('delivery_address') : '' }}</textarea>
                                <p class="field-hint">Enter an address in the selected market.</p>
                            </div>
                        @endif
                        <button class="button button-primary">Review request</button><button class="button button-secondary" formaction="{{ route('buyer.cart.save', $product) }}">Add to cart</button>
                    </form>
                @else
                    <p>There is currently insufficient stock for a direct order.</p>
                @endif
            </section>
        </div>
    </div>
</x-layout>
