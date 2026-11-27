<x-layout :title="$material->material">
    <div class="page workflow-page">
        <a class="back-link" href="{{ route($workspace.'.material-requests.index') }}">← Material requests</a>
        <header class="workflow-heading">
            <p class="eyebrow">Request #{{ $material->id }}</p>
            <h1>{{ $material->material }}</h1>
        </header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        <div class="case-grid">
            <section class="workflow-panel">
                <div class="section-heading"><h2>Requirements</h2><x-status-badge :status="$material->status" /></div>
                <dl class="spec-list">
                    <div><dt>Specification</dt><dd class="order-address">{{ $material->specification }}</dd></div>
                    <div><dt>Quantity</dt><dd>{{ number_format($material->quantity) }} {{ $material->unit }}</dd></div>
                    <div><dt>Destination</dt><dd>{{ $material->destination }}</dd></div>
                    <div><dt>Needed by</dt><dd>{{ $material->needed_on->format('j M Y') }}</dd></div>
                    <div><dt>Substitutions</dt><dd>{{ $material->substitutions ?: 'None specified' }}</dd></div>
                </dl>
                @if($material->attachment_path)
                    <p><a class="back-link" href="{{ route($workspace.'.material-requests.attachment', $material) }}">Download specification file</a></p>
                @endif
            </section>
            <section class="workflow-panel">
                <h2>Request activity</h2>
                <ul class="history-list">
                    <li><strong>Submitted</strong> · {{ $material->created_at->format('j M Y') }}</li>
                    @foreach($material->updates as $update)
                        <li><x-status-badge :status="$update->status" /> · {{ $update->created_at->format('j M Y') }}<p>{{ $update->message }}</p></li>
                    @endforeach
                </ul>
                @if(in_array($material->status, ['submitted', 'needs_clarification'], true))
                    <form method="post" action="{{ route($workspace.'.material-requests.respond', $material) }}">
                        @csrf
                        <label class="field-label" for="message">{{ $workspace === 'admin' ? 'Message to the buyer' : 'Message to the sourcing team' }}</label>
                        <textarea name="message" id="message" rows="3" maxlength="3000" required>{{ is_string(old('message')) ? old('message') : '' }}</textarea>
                        <div class="form-actions">
                            @if($workspace === 'admin')
                                @if($material->status === 'submitted')
                                    <button class="button button-primary" name="action" value="needs_clarification">Ask for clarification</button>
                                @endif
                                <button class="button button-secondary" name="action" value="unmatched">Close as unmatched</button>
                            @else
                                @if($material->status === 'needs_clarification')
                                    <button class="button button-primary" name="action" value="submitted">Send clarification</button>
                                @endif
                                <button class="button button-secondary" name="action" value="withdrawn">Withdraw request</button>
                            @endif
                        </div>
                    </form>
                @endif
            </section>
        </div>
        @include('material-requests.quotes')
        @include('material-requests.conversion')
    </div>
</x-layout>
