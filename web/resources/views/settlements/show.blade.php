@php
    $money = fn (int $value) => \App\Models\Product::formatMoney($value, $order->offer['currency']);
    $update = $workspace === 'admin' ? route('admin.settlements.update', $order) : null;
@endphp
<x-layout :title="'Statement '.$order->reference">
    <div class="page workflow-page">
        @if($workspace === 'supplier')<x-workspace-nav workspace="supplier" />@endif
        <a class="back-link" href="{{ route($workspace.'.settlements.index') }}">← Test statements</a>
        <header class="workflow-heading">
            <h1>Statement {{ $order->reference }}</h1>
            <p>{{ $order->offer['supplier_name'] }} · Simulated settlement</p>
        </header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        <div class="case-grid">
            <section class="workflow-panel">
                <div class="section-heading"><h2>Reconciliation</h2><x-status-badge :status="$balance['mismatch'] ? 'funding_mismatch' : $order->status" /></div>
                <dl class="spec-list">
                    <div><dt>Order total</dt><dd>{{ $money($balance['gross']) }}</dd></div>
                    <div><dt>Simulated funding</dt><dd>{{ $money($balance['funded']) }}@if($order->test_payment_reference)<br>{{ $order->test_payment_reference }}@elseif(isset($order->offer['pool_id']))<br>Pool #{{ $order->offer['pool_id'] }} allocation @endif</dd></div>
                    <div><dt>Simulated refunds</dt><dd>{{ $money($balance['refunds']) }}</dd></div>
                    <div><dt>Simulated payouts</dt><dd>{{ $money($balance['paid']) }}</dd></div>
                    <div><dt>Held for open disputes</dt><dd>{{ $money($balance['held']) }}</dd></div>
                    <div><dt>Payout in preparation</dt><dd>{{ $money($balance['prepared']) }}</dd></div>
                    <div><dt>Eligible balance</dt><dd><strong>{{ $money($balance['available']) }}</strong></dd></div>
                </dl>
                @if($balance['mismatch'])
                    <p class="review-note">Recorded test funding differs from the order total. Review the funding record before settlement.</p>
                @elseif($order->status !== 'completed')
                    <p class="review-note">Payout eligibility begins after the buyer confirms the full allocation.</p>
                @endif
                @if($update && auth()->user()->canOperate('finance_initiate') && $balance['available'] > 0 && !$balance['prepared'])
                    <form method="post" action="{{ $update }}">
                        @csrf
                        <input type="hidden" name="amount_minor" value="{{ $balance['available'] }}">
                        <label class="field-label" for="prepare-note">Preparation note</label>
                        <textarea name="note" id="prepare-note" rows="2" maxlength="1000" required></textarea>
                        <button class="button button-primary" name="action" value="prepare">Prepare simulated payout</button>
                    </form>
                @endif
            </section>
            <section class="workflow-panel">
                <h2>Ledger entries</h2>
                <ul class="history-list">
                    @forelse($entries as $entry)
                        <li>
                            <div class="section-heading"><strong>{{ ucfirst($entry->kind) }} · {{ $money($entry->amount_minor) }}</strong><x-status-badge :status="$entry->status" /></div>
                            @if($entry->reference)<p>Reference {{ $entry->reference }}</p>@endif
                            @foreach($entry->history as $event)
                                <p>{{ ucfirst($event['action']) }} · {{ \Illuminate\Support\Carbon::parse($event['at'])->utc()->format('j M Y, H:i') }} UTC<br>{{ $event['note'] }}</p>
                            @endforeach
                            @if($update && $entry->kind === 'payout' && in_array($entry->status, ['prepared', 'approved', 'failed'], true) && (auth()->user()->canOperate('finance_initiate') || ($entry->status === 'prepared' && $entry->created_by !== auth()->id() && auth()->user()->canOperate('finance_approve'))))
                                <form method="post" action="{{ $update }}">
                                    @csrf
                                    <input type="hidden" name="entry_id" value="{{ $entry->id }}">
                                    <input type="hidden" name="version" value="{{ count($entry->history) }}">
                                    @if($entry->status === 'approved')
                                        <label class="field-label" for="reference-{{ $entry->id }}">Simulated confirmation reference</label>
                                        <input id="reference-{{ $entry->id }}" name="reference" placeholder="TEST-PAYOUT-001" maxlength="80">
                                    @endif
                                    <label class="field-label" for="entry-note-{{ $entry->id }}">Action note</label>
                                    <textarea name="note" id="entry-note-{{ $entry->id }}" rows="2" maxlength="1000" required></textarea>
                                    <div class="form-actions">
                                        @if($entry->status === 'prepared' && $entry->created_by !== auth()->id() && auth()->user()->canOperate('finance_approve'))
                                            <button class="button button-primary" name="action" value="approve">Approve preparation</button>
                                        @elseif($entry->status === 'prepared')
                                            <p>A second staff member must approve this payout.</p>
                                        @elseif($entry->status === 'approved' && auth()->user()->canOperate('finance_initiate'))
                                            <button class="button button-primary" name="action" value="confirm">Record simulated confirmation</button>
                                            <button class="button button-secondary" name="action" value="fail">Record simulated failure</button>
                                        @elseif($entry->status === 'failed' && auth()->user()->canOperate('finance_initiate'))
                                            <button class="button button-primary" name="action" value="retry">Retry approved preparation</button>
                                        @endif
                                        @if(auth()->user()->canOperate('finance_initiate'))<button class="button button-secondary" name="action" value="void">Void preparation</button>@endif
                                    </div>
                                </form>
                            @elseif($update && $entry->kind === 'payout' && in_array($entry->status, ['approved', 'failed'], true))
                                <p class="review-note">A finance initiator will record the simulated payout result.</p>
                            @endif
                        </li>
                    @empty
                        <li>No settlement entries yet.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    </div>
</x-layout>
