<x-layout title="Request a material">
    <div class="page workflow-page">
        <a class="back-link" href="{{ route('buyer.material-requests.index') }}">← Material requests</a>
        <header class="workflow-heading"><h1>Request a material</h1><p>Tell us what you need so the sourcing team can review it.</p></header>
        <x-validation-summary />
        <section class="workflow-panel">
            <form method="post" action="{{ route('buyer.material-requests.store') }}" enctype="multipart/form-data">
                @csrf
                <x-form-field name="material" label="Material name" maxlength="180" required />
                <label class="field-label" for="specification">Specification</label>
                <textarea name="specification" id="specification" rows="4" maxlength="3000" required>{{ is_string(old('specification')) ? old('specification') : '' }}</textarea>
                <div class="listing-fields">
                    <div><x-form-field name="quantity" label="Quantity" type="number" min="1" max="100000000" required /></div>
                    <div><x-form-field name="unit" label="Unit" maxlength="32" required hint="For example, bags or tonnes." /></div>
                </div>
                <x-form-field name="destination" label="Destination" maxlength="255" required />
                <x-form-field name="needed_on" label="Needed by" type="date" required />
                <label class="field-label" for="substitutions">Acceptable substitutions (optional)</label>
                <textarea name="substitutions" id="substitutions" rows="3" maxlength="1000">{{ is_string(old('substitutions')) ? old('substitutions') : '' }}</textarea>
                <label class="field-label" for="attachment">Specification file (optional)</label>
                <input type="file" name="attachment" id="attachment" accept="application/pdf,image/jpeg,image/png,image/webp" aria-describedby="attachment-hint">
                <p class="field-hint" id="attachment-hint">PDF, JPG, PNG or WebP, up to 2 MB.</p>
                <button class="button button-primary">Submit material request</button>
            </form>
        </section>
    </div>
</x-layout>
