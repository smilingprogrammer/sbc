<x-layout title="Shipment operations">
    <div class="page workflow-page">
        <header class="workflow-heading"><h1>Shipment operations</h1><p>Plan dispatch and track each buyer’s allocation.</p></header>
        <div class="table-scroll" role="region" aria-label="Shipment orders" tabindex="0">
            <table class="data-table">
                <thead><tr><th scope="col">Order</th><th scope="col">Material</th><th scope="col">Route</th><th scope="col">Received</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse($orders as $order)
                        <tr>
                            <td><a class="back-link" href="{{ route('admin.shipments.show', $order) }}">{{ $order->reference }}</a></td>
                            <td>{{ $order->offer['product_name'] }}<small>{{ $order->offer['supplier_name'] }}</small></td>
                            <td>{{ $order->offer['dispatch_origin'] }} · {{ $order->offer['market'] }}</td>
                            <td>{{ $order->shipment?->received_quantity ?? '—' }} / {{ $order->offer['quantity'] }}</td>
                            <td><x-status-badge :status="$order->status" />@if($order->shipment?->openExceptions())<small>{{ count($order->shipment->openExceptions()) }} open {{ Str::plural('exception', count($order->shipment->openExceptions())) }}</small>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No orders ready for shipment planning.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    </div>
</x-layout>
