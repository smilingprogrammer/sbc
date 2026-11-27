<x-layout title="Test settlement">
    <div class="page workflow-page">
        @if($workspace === 'supplier')<x-workspace-nav workspace="supplier" />@endif
        <header class="workflow-heading"><h1>{{ $workspace === 'admin' ? 'Test settlement' : 'Supplier test statements' }}</h1><p>Simulated funding and order balances. No funds are moved.</p></header>
        <div class="table-scroll" role="region" aria-label="Settlement statements" tabindex="0">
            <table class="data-table">
                <thead><tr><th scope="col">Order</th><th scope="col">Status</th><th scope="col">Simulated funding</th><th scope="col">Held for disputes</th><th scope="col">Available to prepare</th></tr></thead>
                <tbody>
                    @forelse($orders as $order)
                        @php($money = fn (int $value) => \App\Models\Product::formatMoney($value, $order->offer['currency']))
                        @php($balance = $balances[$order->id])
                        <tr>
                            <td><a class="back-link" href="{{ route($workspace.'.settlements.show', $order) }}">{{ $order->reference }}</a></td>
                            <td><x-status-badge :status="$balance['mismatch'] ? 'funding_mismatch' : $order->status" /></td>
                            <td>{{ $money($balance['funded']) }}</td>
                            <td>{{ $money($balance['held']) }}</td>
                            <td>{{ $money($balance['available']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No simulated funding records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $orders->links() }}
    </div>
</x-layout>
