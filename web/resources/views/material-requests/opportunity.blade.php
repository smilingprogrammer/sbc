<x-workflow-shell workspace="supplier" :title="$material->material">
    <a class="back-link" href="{{ route('supplier.sourcing.index') }}">← Sourcing opportunities</a>
    <div class="case-grid">
        <section class="workflow-panel">
            <h2>Requested material</h2>
            <dl class="spec-list">
                <div><dt>Specification</dt><dd class="order-address">{{ $material->specification }}</dd></div>
                <div><dt>Quantity</dt><dd>{{ number_format($material->quantity) }} {{ $material->unit }}</dd></div>
                <div><dt>Service market</dt><dd>{{ $match->market }}</dd></div>
                <div><dt>Needed by</dt><dd>{{ $material->needed_on->format('j M Y') }}</dd></div>
                <div><dt>Acceptable substitutions</dt><dd>{{ $material->substitutions ?: 'None specified' }}</dd></div>
            </dl>
            @foreach($material->updates()->where('actor_id', $material->buyer_id)->where('status', 'submitted')->orderBy('id')->get() as $update)
                <p class="review-note"><strong>Buyer clarification</strong><br>{{ $update->message }}</p>
            @endforeach
        </section>
        @if($canQuote)
            <section class="workflow-panel">
                <h2>{{ $quotes->isEmpty() ? 'Submit a quote' : 'Submit a revised quote' }}</h2>
                <form method="post" action="{{ route('supplier.sourcing.quote', $match) }}">
                    @csrf
                    <input type="hidden" name="previous_version" value="{{ $quotes->first()?->version ?? 0 }}">
                    <input type="hidden" name="request_revision" value="{{ $material->sourcing_revision }}">
                    <label class="field-label" for="specification">Offered specification</label>
                    <textarea id="specification" name="specification" maxlength="3000" rows="3" required>{{ is_string(old('specification', $match->draft['specification'] ?? '')) ? old('specification', $match->draft['specification'] ?? '') : '' }}</textarea>
                    <x-form-field name="price" :value="$match->draft['price'] ?? ''" label="Unit price (NGN)" inputmode="decimal" required />
                    <x-form-field name="delivery_fee" :value="$match->draft['delivery_fee'] ?? ''" label="Delivery fee (NGN)" inputmode="decimal" hint="Use 0 for free delivery or pickup. Leave blank if the cost is unknown." />
                    <x-form-field name="delivery_terms" :value="$match->draft['delivery_terms'] ?? ''" label="Fulfillment terms" maxlength="1000" required hint="State pickup location or the area covered by delivery." />
                    <x-form-field name="available_on" :value="$match->draft['available_on'] ?? ''" label="Available on" type="date" required />
                    <x-form-field name="valid_until" :value="$match->draft['valid_until'] ?? ''" label="Valid until (UTC)" type="datetime-local" required />
                    <label class="field-label" for="fulfillment">Fulfillment method</label>
                    <select name="fulfillment" id="fulfillment" required>
                        <option value="">Choose a method</option>
                        @foreach(['pickup' => 'Depot pickup', 'delivery' => 'Delivery'] as $method => $label)
                            <option value="{{ $method }}" @selected(old('fulfillment', $match->draft['fulfillment'] ?? null) === $method)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <x-form-field name="dispatch_origin" :value="$match->draft['dispatch_origin'] ?? ''" label="Dispatch depot" maxlength="255" required />
                    <div class="form-actions">
                        <button class="button button-secondary" name="intent" value="draft" formnovalidate>Save private draft</button>
                        <button class="button button-primary" name="intent" value="submit">Submit quote</button>
                    </div>
                </form>
            </section>
        @endif
    </div>
    @if($quotes->isNotEmpty())
        <section class="workflow-panel history-section">
            <h2>Quote history</h2>
            <ul class="history-list">
                @foreach($quotes as $quote)
                    <li>
                        <h3>Version {{ $quote->version }}</h3>
                        <p>Valid until {{ $quote->valid_until->format('j M Y, H:i') }} UTC</p>
                        @if($material->accepted_at)
                            <x-status-badge :status="$material->selected_quote_id === $quote->id ? 'accepted' : 'not_selected'" />
                        @elseif($quote->withdrawn_at)
                            <x-status-badge status="withdrawn" />
                        @elseif(!$quote->isAvailable())
                            <x-status-badge status="inactive" />
                        @endif
                        <x-sourcing-terms :terms="$quote->terms" />
                        @if($canQuote && $quote->isAvailable())
                            <form method="post" action="{{ route('supplier.sourcing.withdraw', $quote) }}">@csrf<button class="button button-secondary">Withdraw quote</button></form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</x-workflow-shell>
