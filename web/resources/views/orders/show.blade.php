@php
    $supplierWorkspace = request()->routeIs('supplier.orders.*');
@endphp
<x-layout :title="$order->reference">
    <div class="page workflow-page">
        @if($supplierWorkspace)<x-workspace-nav workspace="supplier" />@endif
        <a class="back-link" href="{{ route($supplierWorkspace ? 'supplier.orders.index' : 'buyer.orders.index') }}">← All order requests</a>
        <header class="workflow-heading">
            <p class="eyebrow">{{ isset($order->offer['pool_id']) ? 'Pool order' : 'Direct order request' }}</p>
            <h1>{{ $order->reference }}</h1>
            <p>Submitted {{ $order->created_at->format('j M Y') }}</p>
        </header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        <div class="case-grid">
            <x-order-offer :offer="$order->offer" />
            <section class="workflow-panel">
                <div class="section-heading"><h2>Request status</h2><x-status-badge :status="$order->status" /></div>
                @if($order->status === 'pending')
                    <p>{{ $supplierWorkspace ? 'Review the quantity and pickup or delivery details before responding.' : 'Waiting for the supplier to respond.' }}</p>
                @else
                    <p>Updated {{ ($order->completed_at ?? $order->cancelled_at ?? $order->handoff_at ?? $order->decided_at ?? $order->updated_at)->format('j M Y') }}.</p>
                    @if($order->decline_reason)<p class="review-note">{{ $order->decline_reason }}</p>@endif
                @endif
                <x-order-cost :offer="$order->offer" />
                @if($order->stock_reserved_at && !$order->stock_released_at && $order->status !== 'completed')
                    <p><strong>Stock reserved:</strong> {{ number_format($order->offer['quantity']) }} {{ Str::plural($order->offer['unit'], $order->offer['quantity']) }}.</p>
                @endif
                @if(isset($order->offer['pool_id']))
                    <p class="review-note">Simulated funding recorded through pool #{{ $order->offer['pool_id'] }}.</p>
                @elseif($order->test_payment_recorded_at)
                    <p class="review-note"><strong>Test payment recorded</strong> · {{ $order->test_payment_reference }}<br>No funds were moved.@if($order->status === 'cancelled') This record is retained for test history.@endif</p>
                @elseif($order->canRecordTestPayment() && \App\Support\SimulatedCommerce::enabled())
                    <p class="review-note">Awaiting a test payment record from staff. No payment is due through this app.</p>
                @endif
                @if($order->disputes->isNotEmpty())
                    <h3>Disputes</h3>
                    <ul class="document-list">
                        @foreach($order->disputes as $case)
                            <li><a class="back-link" href="{{ route($supplierWorkspace ? 'supplier.disputes.show' : 'buyer.disputes.show', $case) }}">Case #{{ $case->id }}</a> <x-status-badge :status="$case->status" /></li>
                        @endforeach
                    </ul>
                @endif
                @if($order->cancellation_reason)
                    <p class="review-note">{{ $order->cancellation_reason }}</p>
                @endif
                @php($lifecycleRoute = route($supplierWorkspace ? 'supplier.orders.lifecycle' : 'buyer.orders.lifecycle', $order))
                @if($order->shipment || isset($order->offer['sourcing_request_id']) || ($supplierWorkspace && $order->canStartHandoff()))
                    <p><a class="button button-secondary" href="{{ route($supplierWorkspace ? 'supplier.shipments.show' : 'buyer.shipments.show', $order) }}">{{ $order->shipment || !$supplierWorkspace ? 'View shipment tracking' : 'Prepare tracked shipment' }}</a></p>
                @endif
                @if(!$order->shipment && !isset($order->offer['sourcing_request_id']) && (($supplierWorkspace && $order->canStartHandoff() && $canAccept) || (!$supplierWorkspace && $order->canConfirmReceipt())))
                    <form method="post" action="{{ $lifecycleRoute }}">
                        @csrf
                        <button class="button button-primary" name="action" value="{{ $supplierWorkspace ? 'handoff' : 'complete' }}">
                            {{ $supplierWorkspace ? ($order->offer['fulfillment'] === 'pickup' ? 'Mark ready for pickup' : 'Mark dispatched') : ($order->offer['fulfillment'] === 'pickup' ? 'Confirm collection' : 'Confirm receipt') }}
                        </button>
                    </form>
                @endif
                @if($order->canCancel())
                    <details class="document-manage" @if(old('action') === 'cancel') open @endif>
                        <summary>Cancel order</summary>
                        <form method="post" action="{{ $lifecycleRoute }}">
                            @csrf
                            <label class="field-label" for="cancellation-reason">Reason shared with the other party</label>
                            <textarea id="cancellation-reason" name="reason" rows="3" maxlength="500" required>{{ old('action') === 'cancel' && is_string(old('reason')) ? old('reason') : '' }}</textarea>
                            <button class="button button-secondary" name="action" value="cancel">Confirm cancellation</button>
                        </form>
                    </details>
                @endif
                @if($supplierWorkspace && $order->status === 'pending')
                    @if($canAccept)
                        <form method="post" action="{{ route('supplier.orders.decide', $order) }}">
                            @csrf
                            <p>Accept only if you can supply this quantity on the recorded terms.</p>
                            <button class="button button-primary" name="decision" value="accepted">Accept and reserve stock</button>
                        </form>
                    @else
                        <p>Your current approval does not cover this request.</p>
                    @endif
                    <details class="document-manage" @if(old('decision') === 'declined') open @endif>
                        <summary>Decline request</summary>
                        <form method="post" action="{{ route('supplier.orders.decide', $order) }}">
                            @csrf
                            <label class="field-label" for="reason">Reason shared with the buyer</label>
                            <textarea name="reason" id="reason" rows="3" maxlength="500" required>{{ is_string(old('reason')) ? old('reason') : '' }}</textarea>
                            <button class="button button-secondary" name="decision" value="declined">Decline request</button>
                        </form>
                    </details>
                @endif
            </section>
        </div>
    </div>
</x-layout>
