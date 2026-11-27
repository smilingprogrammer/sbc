<x-layout title="Publish a fixed offer">
    <div class="page workflow-page">
        <a class="back-link" href="{{ route('admin.pools.index') }}">← Demand pools</a>
        <header class="workflow-heading"><h1>Publish a fixed offer</h1><p>The price is the listing’s unit price at the target quantity. The published terms are fixed for this offer.</p></header>
        <x-validation-summary />
        <section class="workflow-panel">
            <form method="post" action="{{ route('admin.pools.store') }}">
                @csrf
                <label class="field-label" for="product_id">Approved listing</label>
                <select name="product_id" id="product_id" required>
                    <option value="">Choose a listing</option>
                    @foreach($listings as $listing)
                        <option value="{{ $listing->id }}" @selected((string) old('product_id') === (string) $listing->id)>{{ $listing->name }} · {{ $listing->supplier->name }} · {{ implode(', ', $listing->served_markets ?? []) }}</option>
                    @endforeach
                </select>
                <x-form-field name="market" label="Approved service market" required maxlength="255" />
                <div class="listing-fields">
                    <div><x-form-field name="target" label="Target quantity" type="number" min="1" max="100000000" required /></div>
                    <div><x-form-field name="buyer_minimum" label="Minimum per buyer" type="number" min="1" required /></div>
                </div>
                <x-form-field name="deadline" label="Deadline (UTC)" type="datetime-local" required />
                <x-form-field name="replaces_id" label="Previous closed offer number (optional)" type="number" min="1" :value="is_scalar(request()->query('replaces_id')) ? request()->query('replaces_id') : ''" hint="Buyers must review and join a revised offer again." />
                <button class="button button-primary">Publish offer</button>
            </form>
        </section>
    </div>
</x-layout>
