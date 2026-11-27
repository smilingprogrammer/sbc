<x-layout title="Order disputes">
    <div class="page workflow-page">
        @if($workspace === 'supplier')<x-workspace-nav workspace="supplier" />@endif
        <header class="workflow-heading"><h1>{{ $workspace === 'admin' ? 'Support cases' : 'Order disputes' }}</h1><p>Review reported shipment problems and their outcomes.</p></header>
        <form method="get" class="form-actions">
            <div>
                <label class="field-label" for="case-status">Case status</label>
                <select name="status" id="case-status">
                    <option value="">All cases</option>
                    @foreach(['open' => 'Open', 'proposed' => 'Awaiting approval', 'closed' => 'Closed'] as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <button class="button button-secondary">Filter cases</button>
        </form>
        <div class="table-scroll" role="region" aria-label="Order disputes" tabindex="0">
            <table class="data-table">
                <thead><tr><th scope="col">Case</th><th scope="col">Order</th><th scope="col">Affected quantity</th><th scope="col">Status</th><th scope="col">Response due (UTC)</th></tr></thead>
                <tbody>
                    @forelse($cases as $case)
                        <tr>
                            <td><a class="back-link" href="{{ route($workspace.'.disputes.show', $case) }}">Case #{{ $case->id }}</a></td>
                            <td>{{ $case->order->reference }}</td>
                            <td>{{ number_format($case->affected_quantity) }} {{ Str::plural($case->order->offer['unit'], $case->affected_quantity) }}</td>
                            <td><x-status-badge :status="$case->status" /></td>
                            <td>{{ $case->response_due_at->utc()->format('j M Y, H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No disputes yet. Buyers can open a dispute from a shipment exception.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $cases->links() }}
    </div>
</x-layout>
