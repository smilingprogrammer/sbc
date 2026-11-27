<x-layout :title="$pool->offer['product_name']">
    <div class="page workflow-page">
        @if($workspace === 'supplier')<x-workspace-nav workspace="supplier" />@endif
        <a class="back-link" href="{{ route($workspace.'.pools.index') }}">← Demand pools</a>
        <header class="workflow-heading">
            <p class="eyebrow">Fixed offer #{{ $pool->id }}</p>
            <h1>{{ $pool->offer['product_name'] }}</h1>
            <p>{{ $pool->offer['supplier_name'] }} · {{ $pool->offer['specification'] }}</p>
        </header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        <div class="case-grid">
            <section class="workflow-panel">
                <div class="section-heading"><h2>Offer details</h2><x-status-badge :status="$pool->displayStatus()" /></div>
                <dl class="spec-list">
                    <div><dt>Fixed unit price</dt><dd>{{ \App\Models\Product::formatMoney($pool->offer['unit_price_minor'], $pool->offer['currency']) }} / {{ $pool->offer['unit'] }}</dd></div>
                    <div><dt>Buyer minimum</dt><dd>{{ number_format($pool->buyer_minimum) }} {{ Str::plural($pool->offer['unit'], $pool->buyer_minimum) }}</dd></div>
                    <div><dt>Depot pickup</dt><dd>{{ $pool->offer['dispatch_origin'] }} · {{ $pool->offer['market'] }}</dd></div>
                    <div><dt>Deadline (UTC)</dt><dd>{{ $pool->deadline->utc()->format('j M Y, H:i') }}</dd></div>
                    @if($pool->replaces_id)<div><dt>Replaces</dt><dd>Offer #{{ $pool->replaces_id }}</dd></div>@endif
                </dl>
                @if($pool->closure_reason)<p class="review-note">{{ $pool->closure_reason }}</p>@endif
            </section>
            <section class="workflow-panel">
                <h2>Pool progress</h2>
                <p><strong>{{ number_format($progress) }} of {{ number_format($pool->target) }}</strong> {{ Str::plural($pool->offer['unit'], $pool->target) }} with simulated funding.</p>
                <progress aria-label="Simulated funding progress" value="{{ $progress }}" max="{{ $pool->target }}"></progress>
                @if($workspace === 'buyer' && $pool->isOpen() && $pool->target - $progress >= $pool->buyer_minimum)
                    <form method="post" action="{{ route('buyer.pools.review', $pool) }}">
                        @csrf
                        <x-form-field name="quantity" label="Your quantity" type="number" :min="$pool->buyer_minimum" :max="$pool->target - $progress" required />
                        <button class="button button-primary">Review contribution</button>
                    </form>
                @elseif($workspace === 'buyer' && $pool->isOpen())
                    <p>{{ $progress === $pool->target ? 'This offer has reached its funding target.' : 'The remaining quantity is below the minimum contribution.' }}</p>
                @endif
                @if(in_array($pool->status, ['locked', 'converted'], true))
                    <h3>Consolidated purchase order PO-POOL-{{ $pool->id }}</h3>
                    <p>{{ number_format($pool->target) }} {{ Str::plural($pool->offer['unit'], $pool->target) }} · {{ \App\Models\Product::formatMoney($pool->target * $pool->offer['unit_price_minor'], $pool->offer['currency']) }}</p>
                @endif
                @if($workspace !== 'buyer')
                    <form method="post" action="{{ route($workspace.'.pools.transition', $pool) }}">
                        @csrf
                        @if($workspace === 'admin' && $pool->isOpen())
                            <button class="button button-secondary" name="action" value="pause">Pause offer</button>
                            @if($progress === $pool->target)
                                <fieldset class="review-checks">
                                    <legend>Closing checks</legend>
                                    <label><input type="checkbox" name="quote_confirmed" value="1" @checked(old('quote_confirmed'))> The supplier confirmed the fixed terms.</label>
                                    <label><input type="checkbox" name="logistics_confirmed" value="1" @checked(old('logistics_confirmed'))> The depot can handle this quantity.</label>
                                </fieldset>
                                <button class="button button-primary" name="action" value="lock">Reserve stock and create purchase order</button>
                            @endif
                        @elseif($workspace === 'admin' && $pool->displayStatus() === 'paused')
                            <button class="button button-secondary" name="action" value="resume">Resume offer</button>
                        @elseif($workspace === 'supplier' && $pool->displayStatus() === 'locked')
                            <button class="button button-primary" name="action" value="accept">Accept consolidated order</button>
                        @endif
                    </form>
                    @if(in_array($pool->status, ['open', 'paused', 'locked'], true))
                        <details class="document-manage">
                            <summary>{{ $workspace === 'admin' ? 'Close offer' : 'Withdraw offer' }}</summary>
                            <form method="post" action="{{ route($workspace.'.pools.transition', $pool) }}">
                                @csrf
                                <label class="field-label" for="reason">Reason shared with buyers</label>
                                <textarea name="reason" id="reason" rows="3" maxlength="500" required></textarea>
                                <button class="button button-secondary" name="action" value="{{ $workspace === 'admin' ? 'close' : 'withdraw' }}">Release contributions</button>
                            </form>
                        </details>
                    @elseif($workspace === 'admin' && in_array($pool->status, ['closed', 'expired'], true))
                        <p><a class="back-link" href="{{ route('admin.pools.create', ['replaces_id' => $pool->id]) }}">Publish a revised offer</a></p>
                    @endif
                @endif
            </section>
        </div>
        @if($workspace !== 'supplier')
            <section class="workflow-panel history-section">
                <h2>{{ $workspace === 'buyer' ? 'Your contributions' : 'Contributions' }}</h2>
                <div class="table-scroll" role="region" aria-label="Pool contributions" tabindex="0">
                    <table class="data-table">
                        <thead><tr><th scope="col">Contribution</th><th scope="col">Quantity</th><th scope="col">Amount</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                        <tbody>
                            @forelse($contributions as $entry)
                                <tr>
                                    <td>#{{ $entry->id }}</td>
                                    <td>{{ number_format($entry->quantity) }}</td>
                                    <td>{{ \App\Models\Product::formatMoney($entry->amount_minor, $pool->offer['currency']) }}</td>
                                    <td><x-status-badge :status="$entry->status" /></td>
                                    <td>
                                        @if($workspace === 'buyer' && $entry->direct_order_id)
                                            <a class="back-link" href="{{ route('buyer.orders.show', $entry->direct_order_id) }}">View order</a>
                                        @elseif($workspace === 'buyer' && in_array($pool->status, ['open', 'paused'], true) && in_array($entry->status, ['pending', 'funded'], true))
                                            <form method="post" action="{{ route('buyer.pools.release', [$pool, $entry]) }}">@csrf<button class="button button-secondary">Cancel contribution</button></form>
                                        @elseif($workspace === 'admin' && $pool->isOpen() && $entry->status === 'pending' && $progress + $entry->quantity <= $pool->target)
                                            <form method="post" action="{{ route('admin.pools.fund', [$pool, $entry]) }}">@csrf<button class="button button-secondary">Record test funding</button></form>
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5">No contributions yet.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $contributions->links() }}
            </section>
        @endif
    </div>
</x-layout>
