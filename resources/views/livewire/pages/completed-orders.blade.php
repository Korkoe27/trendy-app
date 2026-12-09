{{-- Completed orders: paid and cancelled, with totals over the same list. --}}
<div class="flex-1 flex flex-col gap-6 pt-14 lg:pt-0" data-testid="completed-orders-page">
    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-6">
        <h2 class="text-xl font-semibold text-gray-900">Completed orders</h2>
        <p class="text-sm text-gray-600 mt-1">Paid and cancelled orders. Waiters see the orders they took.</p>
    </div>

    <!-- Totals over the list below -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4" data-testid="completed-totals">
        <div class="bg-white rounded-lg border border-gray-200 p-4">
            <p class="text-xs font-semibold uppercase text-gray-500">Paid orders</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($summary['paid']) }}</p>
        </div>
        <div class="bg-white rounded-lg border border-gray-200 p-4">
            <p class="text-xs font-semibold uppercase text-gray-500">Cancelled</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">{{ number_format($summary['cancelled']) }}</p>
        </div>
        <div class="bg-white rounded-lg border border-gray-200 p-4">
            <p class="text-xs font-semibold uppercase text-gray-500">Sales</p>
            <p class="text-2xl font-bold text-gray-900 mt-1">GH₵ {{ number_format($summary['sales'], 2) }}</p>
        </div>
        <div class="bg-white rounded-lg border border-gray-200 p-4">
            <p class="text-xs font-semibold uppercase text-gray-500">MoMo / Cash</p>
            <p class="text-sm font-semibold text-gray-900 mt-2">GH₵ {{ number_format($summary['momo'], 2) }} <span class="text-gray-400">/</span> GH₵ {{ number_format($summary['cash'], 2) }}</p>
        </div>
    </div>

    <div class="bg-white rounded-lg border border-gray-200 overflow-hidden">
        <div class="p-4 border-b border-gray-200">
            <label class="flex items-center gap-2 rounded-full border border-gray-200 bg-[#fafafa] px-4 py-2.5">
                <span class="sr-only">Search completed orders</span>
                <input type="search" wire:model.live.debounce.300ms="searchTerm" placeholder="Search by name or order number"
                       class="w-full bg-transparent text-sm focus:outline-none">
            </label>
        </div>

        <!-- Table (md and up) -->
        <div class="hidden md:block overflow-x-auto">
            <table class="w-full min-w-[40rem]">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Order</th>
                        <th class="px-4 py-3">Customer</th>
                        <th class="px-4 py-3">Waiter</th>
                        <th class="px-4 py-3">Items</th>
                        <th class="px-4 py-3">Total</th>
                        <th class="px-4 py-3">Payment</th>
                        <th class="px-4 py-3">Time</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($orders as $done)
                        <tr wire:key="done-{{ $done->id }}" class="hover:bg-gray-50">
                            <td class="px-4 py-3 text-sm font-bold text-gray-900 whitespace-nowrap">{{ $done->code }}</td>
                            <td class="px-4 py-3 capitalize">
                                <div class="text-sm font-semibold text-gray-900">{{ $done->customer_name }}</div>
                                <div class="text-xs text-gray-500">{{ \App\Support\Phone::local($done->customer_phone) ?? $done->customer_phone }}</div>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700 capitalize whitespace-nowrap">{{ $done->taken_by_name }}</td>
                            <td class="px-4 py-3 text-sm text-gray-600 max-w-xs">
                                {{ $done->items->sum('quantity') }} items
                                <span class="text-gray-400">({{ $done->items->take(2)->map(fn ($i) => $i->quantity.' '.$i->product_name)->join(', ') }}{{ $done->items->count() > 2 ? '…' : '' }})</span>
                            </td>
                            <td class="px-4 py-3 text-sm font-bold text-gray-900 whitespace-nowrap">{{ number_format((float) $done->total, 2) }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($done->payment_method)
                                    <span class="px-2.5 py-1 text-xs font-medium rounded-full {{ $done->payment_method === 'momo' ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-700' }}">{{ $done->payment_method === 'momo' ? 'MoMo' : 'Cash' }}</span>
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-500 whitespace-nowrap">{{ ($done->closed_at ?? $done->cancelled_at ?? $done->updated_at)->format('M j, H:i') }}</td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($done->status === 'closed')
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-green-100 text-green-700">✓ Paid</span>
                                @else
                                    <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-red-100 text-red-700" title="{{ $done->cancel_reason }}">Cancelled</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-right">
                                <a href="{{ route('orders.receipt', $done) }}" class="px-3 py-1.5 text-sm font-semibold text-blue-700 border border-blue-200 rounded-lg hover:bg-blue-50">Receipt</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="px-6 py-10 text-center text-sm text-gray-500">No completed orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Cards (small screens) -->
        <div class="md:hidden divide-y divide-gray-100">
            @forelse ($orders as $done)
                <a href="{{ route('orders.receipt', $done) }}" wire:key="done-m-{{ $done->id }}" class="p-3 sm:p-4 flex items-start justify-between gap-3 active:bg-gray-50">
                    <div>
                        <p class="font-semibold text-gray-900 capitalize">{{ $done->customer_name }}</p>
                        <p class="text-xs text-gray-500">{{ $done->code }} • {{ $done->items->sum('quantity') }} items • {{ $done->payment_method ? ($done->payment_method === 'momo' ? 'MoMo' : 'Cash') : '—' }}</p>
                        <p class="text-xs text-gray-400">{{ ($done->closed_at ?? $done->cancelled_at ?? $done->updated_at)->format('M j, H:i') }}</p>
                    </div>
                    <div class="text-right">
                        <p class="font-bold text-gray-900">GH₵ {{ number_format((float) $done->total, 2) }}</p>
                        <span class="text-xs font-semibold {{ $done->status === 'closed' ? 'text-green-700' : 'text-red-700' }}">{{ $done->status === 'closed' ? '✓ Paid' : 'Cancelled' }}</span>
                        <p class="text-xs font-semibold text-blue-700 mt-1">Receipt ›</p>
                    </div>
                </a>
            @empty
                <p class="p-6 text-center text-sm text-gray-500">No completed orders yet.</p>
            @endforelse
        </div>

        @if ($orders->hasPages())
            <div class="px-3 sm:px-6 py-3 sm:py-4 border-t border-gray-200">{{ $orders->links() }}</div>
        @endif
    </div>
</div>
