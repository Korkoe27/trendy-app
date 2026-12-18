<?php

namespace App\Livewire\Pages;

use App\Models\Categories;
use App\Models\Product;
use App\Services\PriceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * A simple menu for a waiter to turn towards the customer: each item's picture, name and price, with
 * the food and drinks tabs and category buttons. It only shows what can be ordered (the same rules as
 * the online menu, minus games) and marks anything sold out. It does not change any order.
 */
class WaiterMenu extends Component
{
    /** food or drinks */
    public string $tab = 'food';

    /** "all" or a category id within the tab */
    public string $category = 'all';

    public function mount(): void
    {
        abort_unless(Auth::user()?->hasPermission('view', 'orders'), 403);
    }

    public function updatedTab(): void
    {
        $this->category = 'all';
    }

    public function render(PriceService $prices)
    {
        $food = Categories::foodIds();

        $products = Product::withoutImageData()
            ->with(['category', 'currentStock'])
            ->where('is_active', true)
            ->where('selling_price', '>', 0)
            ->whereNotIn('category_id', Categories::gamesIds() ?: [0])
            ->orderBy('name')
            ->get();

        $inTab = $products->filter(fn (Product $product) => $this->inTab($product, $food));

        $categories = $inTab
            ->groupBy('category_id')
            ->map(fn (Collection $group) => $group->first()->category?->name ?? 'Other')
            ->sort()
            ->all();

        $shown = $this->category === 'all'
            ? $inTab
            : $inTab->where('category_id', (int) $this->category);

        $quotes = $prices->quotesNow($shown);

        $sections = $shown
            ->groupBy(fn (Product $product) => $product->category?->name ?? 'Other')
            ->sortKeys()
            ->map(fn (Collection $group) => $group->values());

        return view('livewire.pages.waiter-menu', [
            'sections' => $sections,
            'categories' => $categories,
            'quotes' => $quotes,
            'showRegularPrice' => Auth::user()?->isAdmin() ?? false,
        ]);
    }

    private function inTab(Product $product, array $foodIds): bool
    {
        $isFood = in_array((int) $product->category_id, $foodIds, true);

        return $this->tab === 'food' ? $isFood : ! $isFood;
    }
}
