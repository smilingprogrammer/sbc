<x-layout title="Demand pools">
    <div class="page workflow-page">
        @if($workspace === 'supplier')<x-workspace-nav workspace="supplier" />@endif
        <header class="workflow-heading">
            <h1>{{ $workspace === 'supplier' ? 'Pool purchase orders' : 'Demand pools' }}</h1>
            <p>Fixed-price group orders with simulated funding.</p>
        </header>
        @if($workspace === 'admin')
            <p class="form-actions"><a class="button button-primary" href="{{ route('admin.pools.create') }}">Publish a fixed offer</a></p>
        @endif
        <div class="table-scroll" role="region" aria-label="Demand pool offers" tabindex="0">
            <table class="data-table">
                <thead><tr><th scope="col">Offer</th><th scope="col">Fixed unit price</th><th scope="col">Target</th><th scope="col">Deadline (UTC)</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse($pools as $pool)
                        <tr>
                            <td><a class="back-link" href="{{ route($workspace.'.pools.show', $pool) }}">{{ $pool->offer['product_name'] }}</a><small>Offer #{{ $pool->id }} · {{ $pool->offer['supplier_name'] }}</small></td>
                            <td>{{ \App\Models\Product::formatMoney($pool->offer['unit_price_minor'], $pool->offer['currency']) }}</td>
                            <td>{{ number_format($pool->target) }} {{ Str::plural($pool->offer['unit'], $pool->target) }}</td>
                            <td>{{ $pool->deadline->utc()->format('j M Y, H:i') }}</td>
                            <td><x-status-badge :status="$pool->displayStatus()" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No pool offers to show.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $pools->links() }}
    </div>
</x-layout>
