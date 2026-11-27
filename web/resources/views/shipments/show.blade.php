@php
    $shipment = $order->shipment;
    $events = $shipment?->events ?? [];
    $viaHub = !empty($shipment?->plan['hub']);
    $hubReceived = $shipment?->quantityFor('hub_received') ?? 0;
    $hubDispatched = $shipment?->quantityFor('hub_dispatched') ?? 0;
    $receiptAvailable = $viaHub ? $hubDispatched - ($shipment?->received_quantity ?? 0) : $order->offer['quantity'] - ($shipment?->received_quantity ?? 0);
    $active = in_array($order->status, ['accepted', 'ready_for_pickup', 'dispatched'], true);
    $pickup = ($order->offer['fulfillment'] ?? null) === 'pickup';
    $remaining = $order->offer['quantity'] - ($shipment?->received_quantity ?? 0);
    $openExceptions = $shipment?->openExceptions() ?? [];
    $update = route($workspace.'.shipments.update', $order);
@endphp
<x-layout :title="'Shipment '.$order->reference">
    <div class="page workflow-page">
        <a class="back-link" href="{{ $workspace === 'admin' ? route('admin.shipments.index') : route($workspace.'.orders.show', $order) }}">← {{ $workspace === 'admin' ? 'All shipments' : 'Back to order' }}</a>
        <header class="workflow-heading">
            <p class="eyebrow">{{ $pickup ? 'Depot pickup' : 'Domestic delivery' }}</p>
            <h1>Shipment {{ $order->reference }}</h1>
        </header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        <div class="case-grid">
            <x-order-offer :offer="$order->offer" />
            <section class="workflow-panel">
                <div class="section-heading"><h2>Allocation</h2><x-status-badge :status="$order->status" /></div>
                @if(!$shipment)
                    <p>{{ $order->status === 'accepted' ? 'Waiting for the supplier to record the packed allocation.' : 'There is no tracking record for this order.' }}</p>
                    @if($workspace === 'supplier' && $order->canStartHandoff())
                        <form method="post" action="{{ $update }}">
                            @csrf
                            <input type="hidden" name="version" value="0">
                            <x-form-field name="batch_reference" label="Batch or lot reference" maxlength="100" required />
                            <x-form-field name="packed_quantity" label="Packed quantity" type="number" min="1" :max="$order->offer['quantity']" :value="$order->offer['quantity']" required />
                            <button class="button button-primary" name="action" value="pack">Record packing</button>
                        </form>
                    @endif
                @else
                    <dl class="spec-list">
                        <div><dt>Batch or lot</dt><dd>{{ $shipment->batch_reference }}</dd></div>
                        <div><dt>Packed</dt><dd>{{ number_format($shipment->packed_quantity) }} {{ Str::plural($order->offer['unit'], $shipment->packed_quantity) }}</dd></div>
                        <div><dt>Received in good condition</dt><dd>{{ number_format($shipment->received_quantity) }}</dd></div>
                        <div><dt>Outstanding</dt><dd>{{ number_format($remaining) }}</dd></div>
                    </dl>
                    @if($openExceptions)
                        <p class="review-note"><a class="back-link" href="#shipment-exceptions">{{ count($openExceptions) }} open {{ Str::plural('exception', count($openExceptions)) }}</a></p>
                    @endif
                    @if($shipment->plan)
                        <h3>Route plan</h3>
                        <dl class="spec-list">
                            @if($shipment->plan['carrier'])<div><dt>Carrier</dt><dd>{{ $shipment->plan['carrier'] }}</dd></div>@endif
                            @if($viaHub)
                                <div><dt>Intermediate hub</dt><dd>{{ $shipment->plan['hub'] }}</dd></div>
                                <div><dt>Received at hub</dt><dd>{{ number_format($hubReceived) }}</dd></div>
                                <div><dt>Sent on final leg</dt><dd>{{ number_format($hubDispatched) }}</dd></div>
                            @endif
                            <div><dt>Instructions</dt><dd class="order-address">{{ $shipment->plan['instructions'] }}</dd></div>
                            @if($shipment->plan['estimate'])<div><dt>Estimated arrival or collection date</dt><dd>{{ $shipment->plan['estimate'] }}</dd></div>@endif
                        </dl>
                    @endif
                    @include('shipments.actions')
                @endif
            </section>
        </div>
        @include('shipments.reconciliation')
        @if($openExceptions)
            <section id="shipment-exceptions" class="workflow-panel history-section">
                <h2>Open shipment exceptions</h2>
                <ul class="history-list">
                    @foreach($openExceptions as $index => $exception)
                        <li>
                            <strong>Event {{ $index + 1 }} · {{ ucfirst($exception['issue'] ?? str_replace('_', ' ', $exception['type'])) }}</strong>
                            @if(isset($exception['quantity'])) · {{ number_format($exception['quantity']) }} {{ Str::plural($order->offer['unit'], $exception['quantity']) }} @endif
                            <p>{{ $exception['note'] }}</p>
                            @php($case = $order->disputes->firstWhere('shipment_event', $index))
                            @if($case)
                                <p><a class="back-link" href="{{ route($workspace.'.disputes.show', $case) }}">View dispute #{{ $case->id }}</a></p>
                            @elseif($workspace === 'buyer')
                                <details class="document-manage">
                                    <summary>Open a dispute</summary>
                                    <form method="post" action="{{ route('buyer.disputes.store', $order) }}">
                                        @csrf
                                        <input type="hidden" name="event" value="{{ $index }}">
                                        <label class="field-label" for="dispute-note-{{ $index }}">What would resolve this?</label>
                                        <textarea id="dispute-note-{{ $index }}" name="note" rows="2" maxlength="2000" required></textarea>
                                        <button class="button button-secondary">Submit dispute</button>
                                    </form>
                                </details>
                            @endif
                            @if($workspace === 'admin')
                                <details class="document-manage">
                                    <summary>Record resolution</summary>
                                    <form method="post" action="{{ $update }}">
                                        @csrf
                                        <input type="hidden" name="version" value="{{ count($events) }}">
                                        <input type="hidden" name="exception" value="{{ $index }}">
                                        <label class="field-label" for="resolution-{{ $index }}">Resolution note</label>
                                        <textarea id="resolution-{{ $index }}" name="note" rows="2" maxlength="1000" required></textarea>
                                        <button class="button button-secondary" name="action" value="resolve">Close exception</button>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
        @if($events)
            <section class="workflow-panel history-section">
                <h2>Confirmed tracking events</h2>
                <ol class="history-list">
                    @foreach($events as $index => $event)
                        <li>
                            <strong>{{ match($event['type']) { 'pack' => 'Packing recorded', 'plan' => 'Route planned', 'handoff' => $pickup ? 'Ready for pickup' : 'Dispatched', 'receipt' => 'Buyer receipt confirmed', 'resolve' => 'Exception resolved', 'hub_received' => 'Hub received', 'document' => 'Shipment document added', default => ucfirst(str_replace('_', ' ', $event['type'])) } }}</strong>
                            · {{ \Illuminate\Support\Carbon::parse($event['at'])->utc()->format('j M Y, H:i') }} UTC
                            @if(isset($event['quantity']))<p>{{ number_format($event['quantity']) }} {{ $order->offer['unit'] }} @if(isset($event['issue']))· {{ $event['issue'] }}@endif</p>@endif
                            @if($event['case_open'] ?? false)<p><x-status-badge :status="array_key_exists($index, $openExceptions) ? 'exception_reported' : 'resolved'" /></p>@endif
                            @if(isset($event['exception']))<p>Resolves event {{ $event['exception'] + 1 }}</p>@endif
                            @if($event['note'])<p>{{ $event['note'] }}</p>@endif
                            @if($event['document_path'])
                                <p><a class="back-link" href="{{ route($workspace.'.shipments.download', [$order, $index]) }}">Download {{ str_replace('_', ' ', $event['document_type'] ?? 'receipt evidence') }}</a></p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif
    </div>
</x-layout>
