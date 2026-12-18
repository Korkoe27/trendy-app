{{-- Snooker count: the coins left on the table for a business day. Expected coins are not shown. --}}
<div class="space-y-6 pt-14 lg:pt-0">
    @if (session()->has('message'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded" role="alert">{{ session('message') }}</div>
    @endif

    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-6 max-w-xl">
        <h2 class="text-xl font-semibold text-gray-900">Snooker Count</h2>
        <p class="text-base text-gray-600 mt-1">When business ends, count the coins left on the snooker table and enter the number.</p>

        <div class="mt-6 space-y-4">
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
                    {{ $saved ? 'Correct the count' : 'Save the count' }}
                </button>
            </form>
        </div>
    </div>
</div>
