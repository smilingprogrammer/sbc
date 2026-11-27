{{-- N12 Supplier business application --}}
<x-auth-shell workspace="supplier" heading="Complete your business application" lead="Tell us about your business, materials and markets. Save a draft or submit it for review.">

    @if($supplier?->status === 'needs_information')<p class="review-note"><strong>Information requested:</strong> {{ $supplier->decision_reason }}</p>@endif
    <form method="post" enctype="multipart/form-data" data-track-changes action="{{ route('supplier.application.store') }}">@csrf
        <input type="hidden" name="revision" value="{{ $supplier?->revision ?? 0 }}">
        <x-form-field name="name" label="Registered business name" :value="$supplier?->name" required maxlength="255" autocomplete="organization" hint="A business name is needed to save a draft." />
        <p class="field-hint">Contact: {{ auth()->user()->name }} · {{ auth()->user()->email }}</p>
        <x-form-field name="country" label="Country of registration" :value="$supplier?->country" maxlength="80" autocomplete="country-name" />
        <x-form-field name="registration_reference" label="Business registration reference" :value="$supplier?->registration_reference" maxlength="255" />
        <fieldset class="material-choices"><legend class="field-label">Primary materials supplied</legend>@foreach(\App\Models\Product::CATEGORIES as $key=>$label)<label><input type="checkbox" name="materials[]" value="{{ $key }}" @checked(in_array($key,old('materials',$supplier?->materials ?? [])))>{{ $label }}</label>@endforeach</fieldset>
        <label class="field-label" for="markets_text">Markets & depots served</label><textarea id="markets_text" name="markets_text" rows="3" maxlength="1500" placeholder="One market or delivery area per line">{{ old('markets_text',implode("\n",$supplier?->markets ?? [])) }}</textarea>
        <x-form-field name="capacity" label="Monthly capacity & stock availability" :value="$supplier?->capacity" maxlength="255" />
        <label class="field-label" for="evidence_notes">Evidence references & description</label><textarea id="evidence_notes" name="evidence_notes" rows="3" maxlength="3000">{{ old('evidence_notes',$supplier?->evidence_notes) }}</textarea>
        <label class="field-label" for="documents">Supporting files</label><input type="file" id="documents" name="documents[]" multiple accept="application/pdf,image/jpeg,image/png,image/webp" aria-describedby="files-hint"><p class="field-hint" id="files-hint">PDF, JPG, PNG or WebP, up to {{ config('suppliers.document_max_kb') / 1024 }} MB each. Maximum five active files. Keep the total upload below 6 MB per request. Files stay private to you and authorized reviewers. Add a file or evidence reference before submitting.</p>
        @if($supplier?->documents->isNotEmpty())<ul class="document-list">@foreach($supplier->documents as $document)<li><a class="inline-link" href="{{ route('supplier.documents.download',$document->id) }}">{{ $document->original_name }}</a></li>@endforeach</ul>@endif
        <div class="form-actions"><button class="button button-secondary" type="submit" name="action" value="save">Save draft</button><button class="button button-primary" type="submit" name="action" value="submit">Submit for review →</button></div>
    </form>
    @if($supplier?->documents->isNotEmpty())<details class="document-manage"><summary>Manage supporting files</summary>@foreach($supplier->documents as $document)<form method="post" action="{{ route('supplier.documents.remove',$document->id) }}">@csrf<input type="hidden" name="revision" value="{{ $supplier->revision }}"><span>{{ $document->original_name }}</span><button class="text-button" type="submit">Remove file</button></form>@endforeach</details>@endif
    <p class="auth-footnote">Submitting does not enable selling. Supplier approval and product listing review are separate steps.</p>
</x-auth-shell>
