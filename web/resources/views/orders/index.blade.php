@php
    $supplierWorkspace = request()->routeIs('supplier.orders.*');
    $title = $supplierWorkspace ? 'Order requests' : 'My orders';
    $detailRoute = $supplierWorkspace ? 'supplier.orders.show' : 'buyer.orders.show';
@endphp
<x-layout :title="$title">
    <div class="page workflow-page">@if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        @if($supplierWorkspace)<x-workspace-nav workspace="supplier" />@endif
        <header class="workflow-heading"><h1>{{ $title }}</h1></header>
        @if($orders->isEmpty())
            <section class="workflow-panel">
                <h2>No order requests yet</h2>
                @if(!$supplierWorkspace)
                    <p><a class="back-link" href="{{ route('catalog') }}">Browse materials</a></p>
                @endif
            </section>
        @else
            <div class="table-scroll" role="region" aria-label="Order requests" tabindex="0">
                <table class="data-table">
                    <thead><tr><th scope="col">Request</th><th scope="col">Material</th><th scope="col">Quantity</th><th scope="col">Total</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach($orders as $order)
                            <tr>
                                <td><a class="back-link" href="{{ route($detailRoute, $order) }}">{{ $order->reference }}</a>@if($unreadOrderIds->has($order->id))<small><strong>New activity</strong></small>@endif<small>{{ $order->created_at->format('j M Y') }}</small></td>
                                <td>{{ $order->offer['product_name'] }}@if(!$supplierWorkspace)<small>{{ $order->offer['supplier_name'] }}</small>@endif</td>
                                <td>{{ number_format($order->offer['quantity']) }} {{ Str::plural($order->offer['unit'], $order->offer['quantity']) }}</td>
                                <td>{{ \App\Models\Product::formatMoney($order->offer['order_total_minor'] ?? $order->offer['goods_total_minor'], $order->offer['currency']) }}</td>
                                <td><x-status-badge :status="$order->status" /></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $orders->links() }}
        @endif
    </div>
</x-layout>
