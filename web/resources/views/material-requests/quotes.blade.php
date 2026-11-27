@if($workspace === 'admin')
    @if($material->status === 'submitted')
        <section class="workflow-panel history-section">
            <h2>Match a supplier</h2>
            <form method="post" action="{{ route('admin.material-requests.match', $material) }}">
                @csrf
                <label class="field-label" for="supplier_id">Approved supplier</label>
                <select name="supplier_id" id="supplier_id" required>
                    <option value="">Choose a supplier</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}">{{ $supplier->name }} · {{ implode(', ', $supplier->approved_markets ?? []) }}</option>
                    @endforeach
                </select>
                <label class="field-label" for="category">Material category</label>
                <select name="category" id="category" required>
                    @foreach(\App\Models\Product::CATEGORIES as $key => $category)
                        <option value="{{ $key }}">{{ $category }}</option>
                    @endforeach
                </select>
                <x-form-field name="market" label="Approved service market" maxlength="255" required />
                <x-form-field name="reason" label="Why this supplier fits" maxlength="1000" required />
                <button class="button button-primary">Create opportunity</button>
            </form>
        </section>
    @endif
    @if($material->matches->isNotEmpty())
        <section class="workflow-panel history-section">
            <h2>Compare supplier quotes</h2>
            <div class="table-scroll" role="region" aria-label="Supplier quotes" tabindex="0">
                <table class="data-table">
                    <thead><tr><th scope="col">Supplier</th><th scope="col">Quote and specification</th><th scope="col">Goods / delivery / total</th><th scope="col">Availability and scope</th><th scope="col">Review</th></tr></thead>
                    <tbody>
                        @foreach($material->matches as $match)
                            @forelse($match->quotes->sortByDesc('version') as $quote)
                                @php($terms = $quote->terms)
                                <tr>
                                    <td>{{ $terms['supplier_name'] }}<small>{{ $match->reason }}</small></td>
                                    <td>Version {{ $quote->version }}<small>{{ $terms['specification'] }}</small></td>
                                    <td>
                                        {{ \App\Models\Product::formatMoney($terms['goods_total_minor'], $terms['currency']) }}
                                        <small>{{ $terms['delivery_fee_minor'] === null ? 'Delivery cost missing' : 'Delivery '.\App\Models\Product::formatMoney($terms['delivery_fee_minor'], $terms['currency']) }}</small>
                                        @if($terms['total_minor'] !== null)<strong>{{ \App\Models\Product::formatMoney($terms['total_minor'], $terms['currency']) }}</strong>@endif
                                    </td>
                                    <td>{{ $terms['available_on'] }}<small>{{ $terms['delivery_terms'] }}</small><small>Expires {{ $quote->valid_until->format('j M, H:i') }} UTC</small></td>
                                    <td>
                                        @if($material->selected_quote_id === $quote->id)
                                            <x-status-badge :status="$material->accepted_at ? 'accepted' : ($quote->isAvailable() ? 'selected' : 'inactive')" />
                                        @elseif($material->status === 'submitted' && $quote->isAvailable() && $terms['total_minor'] !== null)
                                            <form method="post" action="{{ route('admin.material-requests.award', [$material, $quote]) }}">
                                                @csrf
                                                <label class="field-label" for="selection-{{ $quote->id }}">Selection reason</label>
                                                <input id="selection-{{ $quote->id }}" name="reason" maxlength="1000" required>
                                                <button class="button button-secondary">Send for buyer review</button>
                                            </form>
                                        @elseif(!$quote->isAvailable())
                                            <x-status-badge status="inactive" />
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td>{{ $match->supplier->name }}<small>{{ $match->reason }}</small></td><td colspan="4">Awaiting quote</td></tr>
                            @endforelse
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
@elseif($material->accepted_terms || $material->selectedQuote)
    @php($terms = $material->accepted_terms ?? $material->selectedQuote->terms)
    <section class="workflow-panel history-section">
        <h2>{{ $material->accepted_at ? 'Accepted quote' : 'Quote for your review' }}</h2>
        <p>{{ $terms['supplier_name'] }} · Version {{ $material->selectedQuote->version }}</p>
        <x-sourcing-terms :terms="$terms" />
        @if($material->status === 'submitted' && $material->selectedQuote->isAvailable())
            <p>Valid until {{ $material->selectedQuote->valid_until->format('j M Y, H:i') }} UTC. Check the specification, delivery terms, and total before accepting.</p>
            <form method="post" action="{{ route('buyer.material-requests.accept', [$material, $material->selectedQuote]) }}">
                @csrf
                <fieldset class="review-checks">
                    <legend>Confirm the quoted terms</legend>
                    <label><input type="checkbox" name="consent" value="1" required> I accept this quote version and its terms.</label>
                </fieldset>
                <button class="button button-primary">Accept quote</button>
            </form>
        @elseif(!$material->accepted_at)
            <p>This quote is no longer available.</p>
        @endif
    </section>
@endif
