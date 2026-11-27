<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\VisualMaterialSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GuidedSearchController extends Controller
{
    public function show(): View
    {
        return view('search.guided', ['products' => null, 'data' => [], 'visual' => false]);
    }

    public function search(Request $request, VisualMaterialSearch $visualSearch): View
    {
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(array_keys(Product::CATEGORIES))],
            'market' => ['nullable', 'string', 'max:100'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:max_width=6000,max_height=6000'],
        ], ['photo.uploaded' => 'The photo could not be uploaded. Choose a JPG, PNG or WebP smaller than 2 MB.']);
        $matchingMarkets = empty($data['market']) ? collect() : Product::visibleToBuyers()->pluck('served_markets')
            ->flatten()->unique()->filter(fn ($market) => mb_strtolower(trim($market)) === mb_strtolower(trim($data['market'])));
        $query = Product::visibleToBuyers()->with(['supplier', 'images'])
            ->when($data['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->when($data['market'] ?? null, function ($q) use ($matchingMarkets) {
                if ($matchingMarkets->isEmpty()) {
                    $q->whereRaw('1 = 0');
                } else {
                    $q->where(function ($markets) use ($matchingMarkets) {
                        foreach ($matchingMarkets as $market) {
                            $markets->orWhereJsonContains('served_markets', $market);
                        }
                    });
                }
            })
            ->when($data['quantity'] ?? null, fn ($q, $quantity) => $q->where('minimum_quantity', '<=', $quantity)->where('stock_quantity', '>=', $quantity))
            ->when($data['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('specification', 'like', '%'.$search.'%')));
        $visual = $request->hasFile('photo');
        $products = $visual ? $visualSearch->rank($request->file('photo')->getRealPath(), $query->orderBy('name')->get()) : $query->orderBy('name')->get();
        unset($data['photo']);

        return view('search.guided', compact('products', 'data', 'visual'));
    }
}
