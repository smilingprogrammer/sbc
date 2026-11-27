<div class="page">
    <section class="catalog-intro" aria-labelledby="catalog-title">
        <div><p class="eyebrow">The materials desk</p><h1 id="catalog-title">Materials for your next build</h1><p class="intro-copy">Explore specifications and supplier offers for your next project.</p></div>
        <div class="intro-note"><span class="status-dot" aria-hidden="true"></span><span>Direct order requests<br><strong>Available for approved listings</strong></span></div>
    </section>
    <aside class="compare-tray" aria-label="Material comparison"><div><strong>{{ $selectedProducts->count() }} of 3 selected</strong>@if($selectedProducts->isNotEmpty())<button class="text-button" wire:click="$set('comparison', [])" type="button">Clear selection</button>@endif<p>Choose two or three listings to compare specifications, quantity pricing and delivery coverage.</p>@if($selectedProducts->isNotEmpty())<p>{{ $selectedProducts->pluck('name')->implode(' · ') }}</p>@endif @error('comparison')<p class="field-error" role="alert">{{ $message }}</p>@enderror</div>@if($selectedProducts->count()>=2)<a class="button button-primary" href="{{ route('products.compare',['products'=>$selectedProducts->pluck('id')->all()]) }}">Compare selected →</a>@else<span class="field-hint">Select {{ 2-$selectedProducts->count() }} more to compare</span>@endif</aside>
    <div class="catalog-layout">
        <aside class="filters" aria-labelledby="filter-heading">
            <div class="filter-heading"><h2 id="filter-heading">Find materials</h2><button class="text-button" wire:click="clearFilters" type="button">Reset</button></div>
            <label class="field-label" for="material-search">Search catalog</label>
            <div wire:ignore data-voice-search hidden>
                <button type="button" class="button button-secondary" data-voice-start>Search by voice</button>
                <p role="status" data-voice-status></p>
                <div data-voice-review hidden>
                    <label class="field-label" for="voice-search-transcript">Review your search</label>
                    <input id="voice-search-transcript" maxlength="100">
                    <button type="button" class="button button-secondary" data-voice-apply>Use this search</button>
                </div>
            </div>
            <div class="search-field"><span aria-hidden="true">⌕</span><input id="material-search" type="search" wire:model.live.debounce.300ms="search" maxlength="100" placeholder="Cement, grade, size…" autocomplete="off"></div>
            <label class="field-label" for="material-category">Material category</label>
            <select id="material-category" wire:model.live="category"><option value="">All materials</option>@foreach(\App\Models\Product::CATEGORIES as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
            <p><a class="button button-secondary" href="{{ route('search.guided') }}">Guided search / photo search</a></p><div class="filter-note"><p class="eyebrow">Before you choose</p><p>Check the grade, unit and delivery scope. Compare the same specification across offers.</p></div>
        </aside>
        <section class="catalog-results" aria-labelledby="results-heading" aria-busy="false" wire:loading.attr="aria-busy">
            <div class="results-header"><h2 id="results-heading">{{ $category ? (\App\Models\Product::CATEGORIES[$category] ?? 'Materials') : 'All materials' }}</h2><span role="status" aria-live="polite">{{ $products->total() }} {{ Str::plural('material', $products->total()) }}</span></div>
            <p class="loading-text" wire:loading.delay role="status">Updating materials…</p>
            <div class="product-list" wire:loading.class="is-loading">
                @forelse($products as $product)
                    <article class="product-row" wire:key="product-{{ $product->id }}">
                        <a class="product-image" href="{{ route('products.show', array_merge(['slug'=>$product->slug], array_filter(['search'=>$search,'category'=>$category,'comparison'=>$selectedProducts->pluck('id')->all()]))) }}" tabindex="-1" aria-hidden="true">
                            @if($product->imageUrl(true))<img src="{{ asset($product->imageUrl(true)) }}" alt="" loading="lazy">@else<span>Image coming soon</span>@endif
                        </a>
                        <div class="product-copy"><label class="compare-choice"><input type="checkbox" wire:model.live="comparison" value="{{ $product->id }}">Compare {{ $product->name }}</label><p class="eyebrow">{{ \App\Models\Product::CATEGORIES[$product->category] ?? $product->category }}</p><h3><a href="{{ route('products.show', array_merge(['slug'=>$product->slug], array_filter(['search'=>$search,'category'=>$category,'comparison'=>$selectedProducts->pluck('id')->all()]))) }}">{{ $product->name }}</a></h3><p class="specification">{{ $product->specification }}</p><p class="supplier-name">{{ $product->supplier->name }}</p><div class="product-meta"><span>{{ $product->location }}</span><span>Min. {{ $product->minimum_quantity }} {{ Str::plural($product->unit, $product->minimum_quantity) }}</span></div></div>
                        <div class="product-offer"><span class="offer-label">{{ $product->is_demo ? 'Sample unit price' : 'Unit price' }}</span><p class="price">{{ $product->formattedPrice() }}<span>/ {{ $product->unit }}</span></p><p class="freight-note">Delivery priced separately</p><a class="button button-primary" href="{{ route('products.show', array_merge(['slug'=>$product->slug], array_filter(['search'=>$search,'category'=>$category,'comparison'=>$selectedProducts->pluck('id')->all()]))) }}">View material <span aria-hidden="true">→</span></a></div>
                    </article>
                @empty
                    <div class="empty-state"><span class="empty-symbol" aria-hidden="true">⌕</span><h3>{{ $search || $category ? 'No matching materials' : 'The catalog is taking shape' }}</h3><p>{{ $search || $category ? 'Try a different material name or clear your filters.' : 'Products will appear here once supplier and listing checks are complete.' }}</p>@if($search || $category)<button class="button button-secondary" type="button" wire:click="clearFilters">Clear filters</button>@endif
                    @if(auth()->user()?->canEnterWorkspace('buyer') && auth()->user()->hasVerifiedEmail())
                        <p><a class="back-link" href="{{ route('buyer.material-requests.create') }}">Request a material you couldn’t find</a></p>
                    @endif
                    </div>
                @endforelse
            </div>
            {{ $products->links() }}
            @if($products->contains('is_demo', true))<p class="demo-notice"><strong>Development preview.</strong> Sample suppliers, prices and images are illustrative. Sample listings cannot be ordered.</p>@endif
        </section>
    </div>
</div>
