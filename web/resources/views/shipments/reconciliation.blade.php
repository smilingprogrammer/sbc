@if($poolOrders->isNotEmpty())
    <section class="workflow-panel history-section">
        <div class="section-heading">
            <h2>Purchase order allocations</h2>
            <a class="back-link" href="{{ route('admin.pools.show', $order->offer['pool_id']) }}">PO-POOL-{{ $order->offer['pool_id'] }}</a>
        </div>
        <div class="table-scroll" role="region" aria-label="Purchase order reconciliation" tabindex="0">
            <table class="data-table">
                <thead><tr><th scope="col">Buyer order</th><th scope="col">Allocated</th><th scope="col">Packed</th><th scope="col">Received</th><th scope="col">Outstanding</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @foreach($poolOrders as $allocation)
                        @php
                            $received = $allocation->shipment?->received_quantity ?? ($allocation->status === 'completed' ? $allocation->offer['quantity'] : 0);
                        @endphp
                        <tr>
                            <td><a class="back-link" href="{{ route('admin.shipments.show', $allocation) }}">{{ $allocation->reference }}</a></td>
                            <td>{{ number_format($allocation->offer['quantity']) }}</td>
                            <td>{{ $allocation->shipment ? number_format($allocation->shipment->packed_quantity) : '—' }}</td>
                            <td>{{ number_format($received) }}</td>
                            <td>{{ number_format($allocation->offer['quantity'] - $received) }}</td>
                            <td><x-status-badge :status="$allocation->status" /></td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    @php
                        $allocated = $poolOrders->sum('offer.quantity');
                        $received = $poolOrders->sum(fn ($allocation) => $allocation->shipment?->received_quantity ?? ($allocation->status === 'completed' ? $allocation->offer['quantity'] : 0));
                    @endphp
                    <tr><th scope="row">Total {{ Str::plural($order->offer['unit']) }}</th><td>{{ number_format($allocated) }}</td><td>{{ number_format($poolOrders->sum('shipment.packed_quantity')) }}</td><td>{{ number_format($received) }}</td><td>{{ number_format($allocated - $received) }}</td><td></td></tr>
                </tfoot>
            </table>
        </div>
    </section>
@endif
