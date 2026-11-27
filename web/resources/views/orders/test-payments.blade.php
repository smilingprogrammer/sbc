<x-layout title="Test payments">
    <div class="page workflow-page">
        <header class="workflow-heading">
            <p class="eyebrow">Admin operations</p>
            <h1>Test payments</h1>
            <p>Record simulated payments against accepted orders. These records do not move funds.</p>
        </header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        @forelse($orders as $order)
            <section class="workflow-panel test-payment-panel">
                <div class="section-heading">
                    <h2>{{ $order->reference }}</h2>
                    <strong>{{ \App\Models\Product::formatMoney($order->offer['order_total_minor'], $order->offer['currency']) }}</strong>
                </div>
                <p>{{ $order->offer['product_name'] }} · {{ $order->offer['supplier_name'] }}</p>
                @if($order->test_payment_recorded_at)
                    <p><strong>Test payment recorded</strong> · {{ $order->test_payment_reference }} · {{ $order->test_payment_recorded_at->format('j M Y') }}</p>
                @else
                    <form method="post" action="{{ route('admin.test-payments.store', $order) }}">
                        @csrf
                        <input type="hidden" name="payment_order" value="{{ $order->id }}">
                        <div class="listing-fields">
                            <div>
                                <label class="field-label" for="reference-{{ $order->id }}">Test reference</label>
                                <input id="reference-{{ $order->id }}" name="reference" placeholder="TEST-001" maxlength="80" value="{{ old('payment_order') === $order->id ? old('reference') : '' }}" aria-describedby="reference-help-{{ $order->id }}" required>
                                <p id="reference-help-{{ $order->id }}" class="field-help">Start with TEST-; use letters, numbers and hyphens.</p>
                            </div>
                            <div>
                                <label class="field-label" for="amount-{{ $order->id }}">Simulated amount ({{ $order->offer['currency'] }})</label>
                                <input id="amount-{{ $order->id }}" name="amount" inputmode="decimal" maxlength="20" value="{{ old('payment_order') === $order->id ? old('amount') : '' }}" required>
                            </div>
                        </div>
                        <button class="button button-primary">Record test payment</button>
                    </form>
                @endif
            </section>
        @empty
            <section class="workflow-panel"><p>No accepted orders with reserved stock and a saved total.</p></section>
        @endforelse
        {{ $orders->links() }}
    </div>
</x-layout>
