@php
    $update = route($workspace.'.disputes.update', $case);
    $money = fn (int $value) => \App\Models\Product::formatMoney($value, $case->order->offer['currency']);
    $staff = $workspace === 'admin';
    $userId = auth()->id();
@endphp
<x-layout :title="'Case #'.$case->id">
    <div class="page workflow-page">
        @if($workspace === 'supplier')<x-workspace-nav workspace="supplier" />@endif
        <a class="back-link" href="{{ route($workspace.'.disputes.index') }}">← Disputes</a>
        <header class="workflow-heading"><h1>Case #{{ $case->id }}</h1><p>{{ $case->order->reference }} · {{ $case->order->offer['product_name'] }}</p></header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        <div class="case-grid">
            <section class="workflow-panel">
                <div class="section-heading"><h2>Shipment exception</h2><x-status-badge :status="$case->status" /></div>
                <dl class="spec-list">
                    <div><dt>Issue</dt><dd>{{ ucfirst(str_replace('_', ' ', $event['issue'] ?? $event['type'] ?? 'Shipment exception')) }}</dd></div>
                    <div><dt>Affected quantity</dt><dd>{{ number_format($case->affected_quantity) }} {{ Str::plural($case->order->offer['unit'], $case->affected_quantity) }}</dd></div>
                    <div><dt>Supplier response due</dt><dd>{{ $case->response_due_at->utc()->format('j M Y, H:i') }} UTC</dd></div>
                    <div><dt>Owner</dt><dd>{{ $case->assigned_to ? ($actors->get($case->assigned_to) ?? 'Assigned to staff') : 'Awaiting assignment' }}</dd></div>
                </dl>
                @if(!empty($event['note']))<p class="review-note">{{ $event['note'] }}</p>@endif
                <p><a class="back-link" href="{{ route($workspace.'.shipments.show', $case->order) }}">View shipment</a></p>
                @if(!empty($event['document_path']))
                    <p><a class="back-link" href="{{ route($workspace.'.shipments.download', [$case->order, $case->shipment_event]) }}">Download exception evidence</a></p>
                @endif
                @if($staff && \App\Support\SimulatedCommerce::enabled())
                    @if(auth()->user()->canOperate('finance'))
                        <p><a class="back-link" href="{{ route('admin.settlements.show', $case->order) }}">View test settlement</a></p>
                    @endif
                @endif
            </section>
            <section class="workflow-panel">
                <h2>{{ $case->status === 'closed' ? 'Decision' : 'Case review' }}</h2>
                @if($case->proposal)
                    <p><strong>{{ ucfirst(str_replace('_', ' ', $case->proposal['outcome'])) }}</strong></p>
                    <p>{{ $case->proposal['note'] }}</p>
                    @if($case->proposal['amount_minor'])
                        <p>{{ $money($case->proposal['amount_minor']) }} · simulated adjustment</p>
                    @endif
                @elseif($case->status !== 'closed')
                    <p>{{ $case->assigned_to ? 'Staff are reviewing the evidence and responses.' : 'This case is waiting for a staff owner.' }}</p>
                @endif
                @if($case->status !== 'closed')
                    @if($workspace === 'supplier' || ($staff && (($case->status === 'open' && (!$case->assigned_to || $case->assigned_to === $userId)) || ($case->status === 'proposed' && $case->proposed_by !== $userId))))
                        <form method="post" action="{{ $update }}">
                            @csrf
                            <input type="hidden" name="version" value="{{ count($case->history) }}">
                            @if($staff && !$case->assigned_to)
                                <button class="button button-primary" name="action" value="claim">Assign to me</button>
                            @else
                                @if($staff && $case->status === 'open')
                                    <label class="field-label" for="outcome">Proposed outcome</label>
                                    <select name="outcome" id="outcome" required>
                                        <option value="">Choose an outcome</option>
                                        <option value="replacement">Replacement</option>
                                        @if(\App\Support\SimulatedCommerce::enabled())
                                            <option value="partial_refund">Simulated partial refund</option>
                                            <option value="refund">Simulated full refund</option>
                                        @endif
                                        <option value="no_adjustment">Close without adjustment</option>
                                    </select>
                                    @if(\App\Support\SimulatedCommerce::enabled())
                                        <x-form-field name="amount" :label="'Partial refund amount ('.$case->order->offer['currency'].')'" inputmode="decimal" hint="For a partial refund only. Enter the amount without commas." />
                                    @endif
                                @endif
                                <label class="field-label" for="note">{{ $workspace === 'supplier' ? 'Supplier response' : 'Reason shared with both parties' }}</label>
                                <textarea id="note" name="note" rows="3" maxlength="2000" required>{{ is_string(old('note')) ? old('note') : '' }}</textarea>
                                <div class="form-actions">
                                    @if($workspace === 'supplier')
                                        <button class="button button-primary" name="action" value="respond">Send response</button>
                                    @elseif($case->status === 'open')
                                        <button class="button button-primary" name="action" value="propose">Send for approval</button>
                                    @else
                                        <button class="button button-primary" name="action" value="approve">Approve outcome</button>
                                        <button class="button button-secondary" name="action" value="return">Return for review</button>
                                    @endif
                                </div>
                            @endif
                        </form>
                    @elseif($case->status === 'proposed')
                        <p>A second staff member must approve the outcome.</p>
                    @endif
                @endif
            </section>
        </div>
        <section class="workflow-panel history-section">
            <h2>Case history</h2>
            <ol class="history-list">
                @foreach($case->history as $event)
                    <li><strong>{{ ucfirst($event['action']) }}</strong> @if($staff)· {{ $actors->get($event['actor_id'], 'Former account') }} @endif · {{ \Illuminate\Support\Carbon::parse($event['at'])->utc()->format('j M Y, H:i') }} UTC
                        @if($event['note'])<p>{{ $event['note'] }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</x-layout>
