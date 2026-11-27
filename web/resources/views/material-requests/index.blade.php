<x-layout title="Material requests">
    <div class="page workflow-page">
        <header class="workflow-heading"><h1>Material requests</h1></header>
        @if($workspace === 'buyer')
            <p class="form-actions"><a class="button button-primary" href="{{ route('buyer.material-requests.create') }}">Request a material</a></p>
        @endif
        <div class="table-scroll" role="region" aria-label="Material requests" tabindex="0">
            <table class="data-table">
                <thead><tr><th scope="col">Material</th><th scope="col">Quantity</th><th scope="col">Destination</th><th scope="col">Needed by</th><th scope="col">Status</th></tr></thead>
                <tbody>
                    @forelse($requests as $material)
                        <tr>
                            <td><a class="back-link" href="{{ route($workspace.'.material-requests.show', $material) }}">{{ $material->material }}</a></td>
                            <td>{{ number_format($material->quantity) }} {{ $material->unit }}</td>
                            <td>{{ $material->destination }}</td>
                            <td>{{ $material->needed_on->format('j M Y') }}</td>
                            <td><x-status-badge :status="$material->status" /></td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No material requests yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $requests->links() }}
    </div>
</x-layout>
