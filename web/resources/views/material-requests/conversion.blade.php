@if($material->direct_order_id || $material->demand_pool_id)
    <section class="workflow-panel history-section">
        <h2>{{ $material->direct_order_id ? 'Order created' : 'Pool offer published' }}</h2>
        @if($material->direct_order_id)
            <a class="back-link" href="{{ route($workspace === 'buyer' ? 'buyer.orders.show' : 'admin.shipments.show', $material->direct_order_id) }}">View {{ $workspace === 'buyer' ? 'order' : 'shipment workspace' }}</a>
        @else
            <p>Joining this pool requires separate consent. Your accepted quote does not count toward its target.</p>
            <a class="back-link" href="{{ route($workspace.'.pools.show', $material->demand_pool_id) }}">View pool offer</a>
        @endif
    </section>
@elseif($workspace === 'admin' && $material->status === 'quote_accepted')
    <section class="workflow-panel history-section">
        <h2>Convert accepted quote</h2>
        @if(!$material->selectedQuote?->valid_until?->isFuture())
            <p class="review-note">The accepted quote expired. Reopen the request to obtain fresh terms and consent.</p>
        @endif
        @if($conversionListings->isEmpty())
            <p>Publish a matching listing with the quoted specification, unit and dispatch depot before conversion.</p>
        @elseif($material->selectedQuote?->valid_until?->isFuture())
            <form method="post" action="{{ route('admin.material-requests.convert', $material) }}">
                @csrf
                <label class="field-label" for="order-listing">Inventory listing</label>
                <select name="product_id" id="order-listing" required>
                    @foreach($conversionListings as $listing)<option value="{{ $listing->id }}">{{ $listing->name }} · {{ number_format($listing->stock_quantity) }} available</option>@endforeach
                </select>
                <button class="button button-primary">Create order and reserve stock</button>
            </form>
            @if($groupCandidates->isNotEmpty() && \App\Support\SimulatedCommerce::enabled())
                <details class="document-manage">
                    <summary>Group compatible requests into a pickup pool</summary>
                    <form method="post" action="{{ route('admin.material-requests.group', $material) }}">
                        @csrf
                        <label class="field-label" for="pool-listing">Pool inventory listing</label>
                        <select name="product_id" id="pool-listing" required>
                            @foreach($conversionListings as $listing)<option value="{{ $listing->id }}">{{ $listing->name }}</option>@endforeach
                        </select>
                        <fieldset class="review-checks">
                            <legend>Other requests</legend>
                            @foreach($groupCandidates as $candidate)
                                <label><input type="checkbox" name="group[]" value="{{ $candidate->id }}"> #{{ $candidate->id }} · {{ $candidate->material }} · {{ number_format($candidate->quantity) }} {{ $candidate->unit }}</label>
                            @endforeach
                        </fieldset>
                        <x-form-field name="deadline" label="Pool deadline (UTC)" type="datetime-local" required />
                        <button class="button button-secondary">Publish pool for fresh consent</button>
                    </form>
                </details>
            @endif
        @endif
        <details class="document-manage">
            <summary>Reopen for a new quote</summary>
            <form method="post" action="{{ route('admin.material-requests.respond', $material) }}">
                @csrf
                <label class="field-label" for="reopen-message">Reason shared with the buyer</label>
                <textarea name="message" id="reopen-message" maxlength="3000" rows="3" required></textarea>
                <button class="button button-secondary" name="action" value="reopen">Reopen request</button>
            </form>
        </details>
    </section>
@endif
