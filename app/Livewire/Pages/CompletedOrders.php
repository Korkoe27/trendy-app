<?php

namespace App\Livewire\Pages;

use App\Models\Order;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every paid or cancelled order the user may see, with totals computed over that same list.
 * Visibility is decided by Order::scopeVisibleTo: a waiter sees the orders they took, admins,
 * managers and the bartender see all in-person orders, and online orders go to those who may see them.
 */
class CompletedOrders extends Component
{
    use WithPagination;

    public string $searchTerm = '';

    public function updatedSearchTerm(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $base = Order::query()
            ->visibleTo(Auth::user())
            ->whereIn('status', [Order::STATUS_CLOSED, Order::STATUS_CANCELLED])
            ->when(trim($this->searchTerm) !== '', fn ($q) => $this->applySearch($q));

        $paid = (clone $base)->where('status', Order::STATUS_CLOSED);

        $summary = [
            'paid' => (clone $paid)->count(),
            'cancelled' => (clone $base)->where('status', Order::STATUS_CANCELLED)->count(),
            'sales' => (float) (clone $paid)->sum('total'),
            'momo' => (float) (clone $paid)->where('payment_method', 'momo')->sum('total'),
            'cash' => (float) (clone $paid)->where('payment_method', 'cash')->sum('total'),
        ];

        $orders = (clone $base)->with('items')->orderByDesc('id')->paginate(15);

        return view('livewire.pages.completed-orders', [
            'orders' => $orders,
            'summary' => $summary,
        ]);
    }

    private function applySearch($query)
    {
        $term = trim($this->searchTerm);

        return $query->where(function ($q) use ($term) {
            // LOWER() because LIKE is case-sensitive on PostgreSQL.
            $needle = '%'.mb_strtolower($term).'%';

            $q->whereRaw('LOWER(customer_name) LIKE ?', [$needle])->orWhereRaw('LOWER(code) LIKE ?', [$needle]);
        });
    }
}
