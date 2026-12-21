{{-- Snooker count: every count done so far, and a modal to take a new one. The money the coins stand for is for the admin only. --}}
<div class="space-y-6 pt-14 lg:pt-0">
    @if (session()->has('message'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded" role="alert">{{ session('message') }}</div>
    @endif

    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div>
                <h2 class="text-xl font-semibold text-gray-900">Snooker Count</h2>
                <p class="text-base text-gray-600 mt-1">When business ends, count the coins left in the snooker board and record the number.</p>
            </div>
            <button type="button" wire:click="openModal" data-testid="open-snooker-count"
                class="bg-black text-white px-5 py-3 rounded-lg font-medium whitespace-nowrap">
                Count coins
            </button>
        </div>

        <div class="mt-6 overflow-x-auto">
            <table class="min-w-full text-sm" data-testid="snooker-count-history">
                <thead>
                    <tr class="text-left text-xs uppercase text-gray-500 border-b">
                        <th class="py-2 pr-4 font-semibold">Date</th>
                        <th class="py-2 pr-4 font-semibold text-right">Coins counted</th>
                        @if ($isAdmin)
                            <th class="py-2 pr-4 font-semibold text-right" data-testid="expected-amount-heading">Expected amount (GH₵)</th>
                        @endif
                        <th class="py-2 pr-4 font-semibold">Counted by</th>
                        <th class="py-2 pr-4 font-semibold">Note</th>
                        @if ($isAdmin)
                            <th class="py-2 font-semibold"></th>
                        @endif
                    </tr>
                </thead>
                <tbody class="capitalize">
                    @forelse ($history as $row)
                        <tr class="border-b" wire:key="count-{{ $row['date'] }}">
                            <td class="py-2 pr-4 whitespace-nowrap">{{ \Carbon\Carbon::parse($row['date'])->format('D j M Y') }}</td>
                            <td class="py-2 pr-4 text-right font-semibold">{{ number_format($row['coins']) }}</td>
                            @if ($isAdmin)
                                <td class="py-2 pr-4 text-right" data-testid="expected-amount">{{ number_format($row['amount'], 2) }}</td>
                            @endif
                            <td class="py-2 pr-4 whitespace-nowrap">
                                {{ $row['by'] }}
                                <span class="block text-xs text-gray-500">{{ $row['at']?->format('j M, H:i') }}</span>
                            </td>
                            <td class="py-2 pr-4 text-gray-600">{{ $row['note'] ?: '—' }}</td>
                            @if ($isAdmin)
                                <td class="py-2 text-right">
                                    <button type="button" wire:click="openModal('{{ $row['date'] }}')" class="text-sm text-blue-700 hover:underline" data-testid="correct-count">Edit</button>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $isAdmin ? 6 : 4 }}" class="py-6 text-center text-gray-500">No counts have been done yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-3">{{ $history->links() }}</div>
    </div>

    @if ($showModal)
        <div class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 px-4 py-6" role="dialog" aria-modal="true" data-testid="snooker-count-modal">
            <div class="bg-white rounded-lg p-4 sm:p-6 w-full max-w-md max-h-full overflow-y-auto space-y-4">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-lg font-semibold text-gray-900">Count the coins</h3>
                    <button type="button" wire:click="closeModal" class="px-3 py-1.5 text-sm border border-gray-300 rounded-lg text-gray-700 hover:bg-gray-50">Close</button>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Business day</label>
                    <input type="date" wire:model.live="date" class="w-full px-4 py-3 border border-gray-300 rounded-lg" />
                    @error('date') <span class="text-red-500 text-sm">{{ $message }}</span> @enderror
                </div>

                @if ($saved)
                    <div class="rounded-lg border border-green-300 bg-green-50 p-4">
                        <p class="text-sm text-gray-600">Saved at {{ $saved->counted_at->format('H:i') }} by {{ $saved->counted_by_name }}</p>
                        <p class="text-2xl font-bold text-green-700 mt-1">{{ $saved->counted_coins }} {{ $saved->counted_coins === 1 ? 'coin' : 'coins' }} left</p>
                    </div>
                @else
                    <div class="rounded-lg border border-dashed border-gray-300 p-4">
                        <p class="text-sm text-gray-600">Not counted yet for this day.</p>
                    </div>
                @endif

                <form wire:submit="record" class="space-y-3">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Coins left in the board</label>
                        <input type="text" inputmode="numeric" pattern="[0-9]*" wire:model="counted" placeholder="0"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" />
                        @error('counted') <span class="text-red-500 text-sm">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Note (optional)</label>
                        <input type="text" wire:model="note" maxlength="255"
                            class="w-full px-4 py-3 border border-gray-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-transparent" />
                    </div>
                    <button type="submit" class="bg-black text-white px-5 py-3 rounded-lg font-medium">
                        {{ $saved ? 'Update the count' : 'Save the count' }}
                    </button>
                </form>
            </div>
        </div>
    @endif
</div>
