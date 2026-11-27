<?php

namespace App\Livewire;

use App\Models\Product;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Catalog extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $category = '';

    #[Url]
    public array $comparison = [];

    public function updatedComparison(): void
    {
        $this->resetErrorBag('comparison');
        $this->comparison = array_values(array_unique(array_filter($this->comparison, fn ($id) => is_scalar($id) && ctype_digit((string) $id))));
        if (count($this->comparison) > 3) {
            $this->comparison = array_slice($this->comparison, 0, 3);
            $this->addError('comparison', 'Compare up to three materials at a time. Remove one to choose another.');
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'category');
        $this->resetPage();
    }

    public function render()
    {
        $category = array_key_exists($this->category, Product::CATEGORIES) ? $this->category : '';
        $search = mb_substr(trim($this->search), 0, 100);
        $products = Product::visibleToBuyers()->with(['supplier', 'images'])
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('specification', 'like', '%'.$search.'%')))
            ->orderBy('name')->paginate(9);

        $selection = array_slice(array_values(array_unique(array_filter($this->comparison, fn ($id) => is_scalar($id) && ctype_digit((string) $id)))), 0, 3);
        $selectedProducts = Product::visibleToBuyers()->with('supplier')->whereIn('id', $selection)->get();

        return view('livewire.catalog', ['products' => $products, 'selectedProducts' => $selectedProducts])->layout('components.layout', ['title' => 'Materials']);
    }
}
