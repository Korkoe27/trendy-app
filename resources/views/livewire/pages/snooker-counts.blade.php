{{-- End-of-day snooker count: the coins on the table against the coins the bar gave out. --}}
<div class="space-y-6 pt-14 lg:pt-0">
    @if (session()->has('message'))
        <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded" role="alert">{{ session('message') }}</div>
    @endif

    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-6">
        <h2 class="text-xl font-semibold text-gray-900">Snooker Count</h2>
        <p class="text-base text-gray-600 mt-1">When business ends, count the coins on the snooker table and enter the number. The app checks it against the coins given out that day and shows any difference.</p>

        <div class="mt-6 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="space-y-3">
                <label class="block text-sm font-medium text-gray-700">Business day</label>
                <input type="date" wire:model.live="date" class="w-full px-4 py-3 border border-gray-300 rounded-lg" />

                <div class="rounded-lg bg-gray-50 border border-gray-200 p-4 space-y-1">
                    <p class="text-sm text-gray-600">Expected from the bar</p>
                    <p class="text-2xl font-bold text-gray-900">{{ $day['expected_coins'] }} coins</p>
                    <p class="text-sm text-gray-600">GH₵ {{ number_format($day['expected_amount'], 2) }}</p>
                </div>
            </div>

            <div class="space-y-3">
                @if ($day['count'])
                    @php($diff = $day['count']->difference_coins)
                    <div class="rounded-lg border p-4 {{ $diff === 0 ? 'border-green-300 bg-green-50' : ($diff > 0 ? 'border-red-300 bg-red-50' : 'border-amber-300 bg-amber-50') }}">
                        <p class="text-sm text-gray-600">Counted {{ $day['count']->counted_coins }} coins on {{ $day['count']->counted_at->format('j M, H:i') }} by {{ $day['count']->counted_by_name }}</p>
                        <p class="text-2xl font-bold {{ $diff === 0 ? 'text-green-700' : ($diff > 0 ? 'text-red-700' : 'text-amber-700') }} mt-1" data-testid="snooker-difference">
                            @if ($diff === 0) The coins tally
                            @elseif ($diff > 0) Short by {{ $diff }} {{ $diff === 1 ? 'coin' : 'coins' }}
                            @else Over by {{ abs($diff) }} {{ abs($diff) === 1 ? 'coin' : 'coins' }}
                            @endif
                        </p>
                        @if ($diff !== 0)
                            <p class="text-sm text-gray-700">GH₵ {{ number_format(abs($day['count']->difference_amount), 2) }} at the price the coins were given</p>
                        @endif
                    </div>
                @else
                    <div class="rounded-lg border border-dashed border-gray-300 p-4">
                        <p class="text-sm text-gray-600">Not counted yet for this day.</p>
                    </div>
                @endif

                @if ($canCount)
                    <form wire:submit="record" class="space-y-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Coins counted in the table</label>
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
                            {{ $day['count'] ? 'Correct the count' : 'Save the count' }}
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg border border-gray-200 p-4 sm:p-6">
        <h3 class="text-lg font-semibold text-gray-900 mb-3">Recent days</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="text-left text-gray-500 border-b">
                        <th class="py-2 pr-4">Day</th>
                        <th class="py-2 pr-4 text-right">Expected</th>
                        <th class="py-2 pr-4 text-right">Counted</th>
                        <th class="py-2 pr-4">Difference</th>
                        <th class="py-2 pr-4 text-right">GH₵</th>
                        <th class="py-2">Counted by</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($days as $row)
                        <tr class="border-b hover:bg-gray-50 cursor-pointer" wire:click="selectDay('{{ $row['date'] }}')">
                            <td class="py-2 pr-4">{{ \Carbon\Carbon::parse($row['date'])->format('D j M') }}</td>
                            <td class="py-2 pr-4 text-right">{{ $row['expected_coins'] }}</td>
                            <td class="py-2 pr-4 text-right">{{ $row['count']?->counted_coins ?? '—' }}</td>
                            <td class="py-2 pr-4">
                                @if (! $row['count']) <span class="text-gray-400">Not counted</span>
                                @elseif ($row['count']->difference_coins === 0) <span class="text-green-700">Tallies</span>
                                @elseif ($row['count']->difference_coins > 0) <span class="text-red-700">Short {{ $row['count']->difference_coins }}</span>
                                @else <span class="text-amber-700">Over {{ abs($row['count']->difference_coins) }}</span>
                                @endif
                            </td>
                            <td class="py-2 pr-4 text-right">{{ $row['count'] ? number_format($row['count']->difference_amount, 2) : '—' }}</td>
                            <td class="py-2">{{ $row['count']?->counted_by_name ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-4 text-center text-gray-500">No snooker coins have been given yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
