@if($workspace === 'admin' && $order->status === 'accepted')
    <details class="document-manage" @if(!$shipment->plan || $errors->any()) open @endif>
        <summary>{{ $shipment->plan ? 'Edit route plan' : 'Plan the route' }}</summary>
        <form method="post" action="{{ $update }}">
            @csrf
            <input type="hidden" name="version" value="{{ count($events) }}">
            @unless($pickup)
                <x-form-field name="carrier" label="Carrier" :value="$shipment->plan['carrier'] ?? ''" maxlength="180" required />
                <x-form-field name="hub" label="Intermediate hub (optional)" :value="$shipment->plan['hub'] ?? ''" maxlength="180" />
            @endunless
            <x-form-field name="capacity" label="Confirmed capacity" type="number" :min="$shipment->packed_quantity" max="100000000" :value="$shipment->plan['capacity'] ?? $shipment->packed_quantity" required />
            <x-form-field name="instructions" label="Handoff instructions" :value="$shipment->plan['instructions'] ?? ''" maxlength="1000" required />
            <x-form-field name="estimate" label="Estimated date (optional)" type="date" :value="$shipment->plan['estimate'] ?? ''" />
            <button class="button button-primary" name="action" value="plan">Save route plan</button>
        </form>
    </details>
@endif
@if($workspace === 'supplier' && $order->status === 'accepted')
    @if($shipment->plan)
        <form method="post" action="{{ $update }}">
            @csrf
            <input type="hidden" name="version" value="{{ count($events) }}">
            <button class="button button-primary" name="action" value="handoff">{{ $pickup ? 'Mark ready for pickup' : 'Mark dispatched' }}</button>
        </form>
    @else
        <p>Waiting for staff to confirm the route and capacity.</p>
    @endif
@endif
@if($workspace === 'supplier' && $active)
    <details class="document-manage">
        <summary>Add a shipment document</summary>
        <form method="post" action="{{ $update }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="version" value="{{ count($events) }}">
            <label class="field-label" for="document_type">Document type</label>
            <select name="document_type" id="document_type" required>
                <option value="packing_list">Packing list</option>
                <option value="invoice">Invoice</option>
                <option value="certificate">Certificate</option>
            </select>
            <label class="field-label" for="shipment-document">File</label>
            <input type="file" name="document" id="shipment-document" accept="application/pdf,image/jpeg,image/png,image/webp" required>
            <button class="button button-secondary" name="action" value="document">Attach document</button>
        </form>
    </details>
@endif
@if($workspace === 'admin' && $order->status === 'dispatched' && $viaHub)
    @if($hubReceived < $shipment->packed_quantity)
        <form method="post" action="{{ $update }}">
            @csrf
            <input type="hidden" name="version" value="{{ count($events) }}">
            <label class="field-label" for="hub-received-quantity">Units arriving at hub</label>
            <input id="hub-received-quantity" name="quantity" type="number" min="1" max="{{ $shipment->packed_quantity - $hubReceived }}" value="{{ $shipment->packed_quantity - $hubReceived }}" required>
            <button class="button button-primary" name="action" value="hub_received">Record hub arrival</button>
        </form>
    @endif
    @if($hubDispatched < $hubReceived)
        <form method="post" action="{{ $update }}">
            @csrf
            <input type="hidden" name="version" value="{{ count($events) }}">
            <label class="field-label" for="hub-dispatched-quantity">Units leaving hub</label>
            <input id="hub-dispatched-quantity" name="quantity" type="number" min="1" max="{{ $hubReceived - $hubDispatched }}" value="{{ $hubReceived - $hubDispatched }}" required>
            <button class="button button-primary" name="action" value="hub_dispatched">Start final delivery leg</button>
        </form>
    @endif
@endif
@if($workspace === 'buyer' && $order->canConfirmReceipt() && $receiptAvailable > 0)
    <form method="post" action="{{ $update }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="version" value="{{ count($events) }}">
        <x-form-field name="quantity" label="Quantity received in good condition" type="number" min="1" :max="$receiptAvailable" required />
        <label class="field-label" for="receipt-document">Proof of receipt (optional)</label>
        <input type="file" name="document" id="receipt-document" accept="application/pdf,image/jpeg,image/png,image/webp">
        <button class="button button-primary" name="action" value="receipt">Confirm received quantity</button>
    </form>
@endif
@if(($workspace !== 'buyer' && $active) || ($workspace === 'buyer' && $order->canConfirmReceipt() && (!$viaHub || $hubDispatched > 0)))
    <details class="document-manage">
        <summary>Report a shipment problem</summary>
        <form method="post" action="{{ $update }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="version" value="{{ count($events) }}">
            <label class="field-label" for="problem-note">What happened?</label>
            <textarea name="note" id="problem-note" rows="3" maxlength="1000" required></textarea>
            @if($workspace === 'buyer')
                <label class="field-label" for="shipment-issue">Issue</label>
                <select id="shipment-issue" name="issue" required><option value="missing">Missing units</option><option value="damaged">Damaged units</option></select>
                <label class="field-label" for="shortage-quantity">Affected quantity</label>
                <input type="number" id="shortage-quantity" name="quantity" min="1" max="{{ $remaining }}" required>
                <label class="field-label" for="shortage-document">Evidence (optional)</label>
                <input type="file" name="document" id="shortage-document" accept="application/pdf,image/jpeg,image/png,image/webp">
                <button class="button button-secondary" name="action" value="shortage">Report damaged or missing units</button>
            @else
                <div class="form-actions">
                    <button class="button button-secondary" name="action" value="delay">Report delay</button>
                    <button class="button button-secondary" name="action" value="failed_delivery">Report failed handoff</button>
                </div>
            @endif
        </form>
    </details>
@endif
