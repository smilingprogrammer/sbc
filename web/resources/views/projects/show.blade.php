<x-layout :title="$project->name">
    <div class="page workflow-page">
        <a class="back-link" href="{{ route('buyer.projects.index') }}">← Projects</a>
        <header class="workflow-heading"><h1>{{ $project->name }}</h1></header>
        @if(session('status'))<p class="form-status" role="status">{{ session('status') }}</p>@endif
        <x-validation-summary />
        <div class="case-grid">
            <section class="workflow-panel">
                <div class="section-heading"><h2>Bill of quantities</h2><a class="back-link" href="{{ route('buyer.projects.export', $project) }}">Export CSV</a></div>
                @if ($lines->total() > 0)
                    @if ($unpricedLines < $lines->total())
                        <p>Estimated project cost <strong>{{ $estimateTotal }}</strong></p>
                    @endif
                    @if ($unpricedLines > 0)
                        <p>{{ trans_choice('{1} 1 line has no estimate.|[2,*] :count lines have no estimate.', $unpricedLines) }}</p>
                    @endif
                @endif
                <ul class="history-list">
                    @forelse($lines as $line)
                        <li>
                            <strong>{{ $line->material }}</strong> · {{ number_format($line->quantity) }} {{ $line->unit }}
                            <p>{{ $line->specification }}</p>
                            @if($line->estimated_unit_minor !== null)
                                <p>Estimate {{ \App\Models\Product::formatMoney($line->estimated_unit_minor * $line->quantity, 'NGN') }} for this line</p>
                            @endif
                            @if($line->revision)
                                <details class="document-manage"><summary>Revision history ({{ $line->revision }})</summary>
                                    <ul class="history-list">
                                        @foreach(array_reverse($line->revision_history ?? []) as $snapshot)
                                            <li>Version {{ $snapshot['revision'] + 1 }} · {{ $snapshot['material'] }} · {{ $snapshot['quantity'] }} {{ $snapshot['unit'] }}<p>{{ $snapshot['specification'] }}</p></li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                            @if($line->material_request_id)
                                <p><a class="back-link" href="{{ route('buyer.material-requests.show', $line->material_request_id) }}">View sourcing request</a></p>
                            @else
                                <details class="document-manage">
                                    <summary>Revise material line</summary>
                                    <form method="post" action="{{ route('buyer.projects.lines.revise', [$project, $line]) }}">
                                        @csrf
                                        <input type="hidden" name="revision" value="{{ $line->revision }}">
                                        <label class="field-label" for="material-{{ $line->id }}">Material name</label>
                                        <input name="material" id="material-{{ $line->id }}" value="{{ $line->material }}" maxlength="180" required>
                                        <label class="field-label" for="specification-{{ $line->id }}">Specification</label>
                                        <textarea name="specification" id="specification-{{ $line->id }}" rows="3" maxlength="3000" required>{{ $line->specification }}</textarea>
                                        <label class="field-label" for="quantity-{{ $line->id }}">Quantity</label>
                                        <input name="quantity" id="quantity-{{ $line->id }}" type="number" min="1" max="100000000" value="{{ $line->quantity }}" required>
                                        <label class="field-label" for="unit-{{ $line->id }}">Unit</label>
                                        <input name="unit" id="unit-{{ $line->id }}" value="{{ $line->unit }}" maxlength="32" required>
                                        <label class="field-label" for="estimate-{{ $line->id }}">Estimated unit price (NGN, optional)</label>
                                        <input name="estimated_unit_price" id="estimate-{{ $line->id }}" inputmode="decimal" value="{{ $line->estimated_unit_minor === null ? '' : number_format($line->estimated_unit_minor / 100, 2, '.', '') }}">
                                        <button class="button button-secondary">Save revision</button>
                                    </form>
                                </details>
                                <details class="document-manage" @if(is_scalar(old('line_id')) && (string) old('line_id') === (string) $line->id) open @endif>
                                    <summary>Request this material</summary>
                                    <form method="post" action="{{ route('buyer.projects.lines.request', [$project, $line]) }}">
                                        @csrf
                                        <input type="hidden" name="line_id" value="{{ $line->id }}">
                                        <input type="hidden" name="revision" value="{{ $line->revision }}">
                                        <label class="field-label" for="destination-{{ $line->id }}">Destination</label>
                                        <input id="destination-{{ $line->id }}" name="destination" value="{{ is_scalar(old('line_id')) && (string) old('line_id') === (string) $line->id && is_string(old('destination')) ? old('destination') : '' }}" maxlength="255" required>
                                        <label class="field-label" for="needed-{{ $line->id }}">Needed by</label>
                                        <input id="needed-{{ $line->id }}" name="needed_on" type="date" value="{{ is_scalar(old('line_id')) && (string) old('line_id') === (string) $line->id && is_string(old('needed_on')) ? old('needed_on') : '' }}" required>
                                        <button class="button button-secondary">Submit sourcing request</button>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @empty
                        <li>Add your first material to start the bill of quantities.</li>
                    @endforelse
                </ul>
                {{ $lines->links() }}
            </section>
            <section class="workflow-panel">
                <h2>Add a material</h2>
                <form method="post" action="{{ route('buyer.projects.lines.store', $project) }}">
                    @csrf
                    <x-form-field name="material" label="Material name" maxlength="180" required />
                    <label class="field-label" for="specification">Specification</label>
                    <textarea id="specification" name="specification" rows="3" maxlength="3000" required>{{ is_string(old('specification')) ? old('specification') : '' }}</textarea>
                    <div class="listing-fields">
                        <div><x-form-field name="quantity" label="Quantity" type="number" min="1" max="100000000" required /></div>
                        <div><x-form-field name="unit" label="Unit" maxlength="32" required /></div>
                    </div>
                    <x-form-field name="estimated_unit_price" label="Estimated unit price (NGN, optional)" inputmode="decimal" hint="Planning estimate only. Enter an amount without commas." />
                    <button class="button button-primary">Add material</button>
                </form>
                <details class="document-manage" @if($errors->has('csv')) open @endif>
                    <summary>Import material lines from CSV</summary>
                    <form method="post" enctype="multipart/form-data" action="{{ route('buyer.projects.import', $project) }}">
                        @csrf
                        <label class="field-label" for="csv">BOQ CSV file</label>
                        <input id="csv" name="csv" type="file" accept=".csv,text/csv" aria-describedby="csv-help" required>
                        <p class="field-hint" id="csv-help">Use the columns in the export. Import appends up to 200 lines and does not submit sourcing requests.</p>
                        <button class="button button-secondary">Import CSV</button>
                    </form>
                </details>
            </section>
        </div>
    </div>
</x-layout>
