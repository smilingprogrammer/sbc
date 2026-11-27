<x-workflow-shell workspace="supplier" title="Sourcing opportunities">
    <div class="table-scroll" role="region" aria-label="Sourcing opportunities" tabindex="0">
        <table class="data-table">
            <thead><tr><th scope="col">Material</th><th scope="col">Quantity</th><th scope="col">Market</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse($matches as $match)
                    <tr>
                        <td><a class="back-link" href="{{ route('supplier.sourcing.show', $match) }}">{{ $match->materialRequest->material }}</a></td>
                        <td>{{ number_format($match->materialRequest->quantity) }} {{ $match->materialRequest->unit }}</td>
                        <td>{{ $match->market }}</td>
                        <td><x-status-badge :status="$match->materialRequest->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="4">No matched opportunities yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $matches->links() }}
</x-workflow-shell>
