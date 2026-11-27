<?php

namespace App\Http\Controllers;

use App\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class ProductComparisonController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $validation = Validator::make($request->query(), ['products' => ['nullable', 'array', 'min:2', 'max:3'], 'products.*' => ['required', 'integer', 'distinct', 'min:1'], 'quantity' => ['nullable', 'integer', 'min:1', 'max:100000000']]);
        if ($validation->fails()) {
            return redirect()->route('products.compare')->withErrors($validation);
        }
        $ids = $validation->validated()['products'] ?? [];
        $products = Product::visibleToBuyers()->with(['supplier', 'images'])->whereIn('id', $ids)->get()->sortBy(fn ($product) => array_search($product->id, array_map('intval', $ids), true))->values();
        if ($products->count() !== count($ids)) {
            return redirect()->route('products.compare')->withErrors(['products' => 'One or more selected listings are no longer available. Choose current listings from the catalog.']);
        }
        $quantity = (int) ($validation->validated()['quantity'] ?? max(1, $products->max('minimum_quantity') ?? 1));
        $comparable = $products->map(fn ($product) => $product->category.'|'.$product->unit.'|'.$product->currency)->unique()->count() <= 1;

        return view('comparison', compact('products', 'quantity', 'comparable'));
    }
}
