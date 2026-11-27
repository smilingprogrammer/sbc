<x-layout title="Review direct order request">
    <div class="page workflow-page">
        <form method="post" action="{{ route('buyer.orders.edit', $product) }}">
            @csrf
            <input type="hidden" name="confirmation" value="{{ $confirmation }}">
            <button class="text-button">← Edit order details</button>
        </form>
        <header class="workflow-heading"><h1>Review direct order request</h1></header>
        <div class="case-grid">
            <x-order-offer :offer="$offer" />
            <section class="workflow-panel">
                <x-order-cost :offer="$offer" />
                <p>The supplier reserves stock when they accept your request. No payment is collected.</p>
                <form method="post" action="{{ route('buyer.orders.store', $product) }}">
                    @csrf
                    <input type="hidden" name="confirmation" value="{{ $confirmation }}">
                    <button class="button button-primary">Submit order request</button>
                </form>
            </section>
        </div>
    </div>
</x-layout>
