{{-- The waiter's menu for customers: pictures, prices and the buttons to pick what to look at. --}}
<div class="space-y-5 pt-14 lg:pt-0">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-2xl font-bold text-gray-900">Menu</h2>
            <p class="text-sm text-gray-500">Show this to the customer. Prices are the prices right now.</p>
        </div>

        <div class="inline-flex rounded-full bg-gray-100 p-1" role="group" aria-label="Food or drinks">
            <button type="button" wire:click="$set('tab', 'food')" aria-pressed="{{ $tab === 'food' ? 'true' : 'false' }}"
                class="px-5 py-2 text-sm font-semibold rounded-full {{ $tab === 'food' ? 'bg-gray-900 text-white' : 'text-gray-700 hover:bg-gray-200' }}">Food</button>
            <button type="button" wire:click="$set('tab', 'drinks')" aria-pressed="{{ $tab === 'drinks' ? 'true' : 'false' }}"
                class="px-5 py-2 text-sm font-semibold rounded-full {{ $tab === 'drinks' ? 'bg-gray-900 text-white' : 'text-gray-700 hover:bg-gray-200' }}">Drinks</button>
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        <button type="button" wire:click="$set('category', 'all')" aria-pressed="{{ $category === 'all' ? 'true' : 'false' }}"
            class="px-4 py-1.5 text-sm font-semibold rounded-full {{ $category === 'all' ? 'bg-amber-500 text-white' : 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50' }}">All</button>
        @foreach ($categories as $id => $name)
            <button type="button" wire:click="$set('category', '{{ $id }}')" aria-pressed="{{ (string) $category === (string) $id ? 'true' : 'false' }}"
                class="px-4 py-1.5 text-sm font-semibold rounded-full capitalize {{ (string) $category === (string) $id ? 'bg-amber-500 text-white' : 'bg-white border border-gray-300 text-gray-700 hover:bg-gray-50' }}">{{ $name }}</button>
        @endforeach
    </div>

    @forelse ($sections as $section => $items)
        <section class="space-y-3">
            @if ($category === 'all')
                <h3 class="text-sm font-bold uppercase tracking-wide text-gray-500">{{ $section }}</h3>
            @endif

            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-4 gap-4">
                @foreach ($items as $product)
                    @php($quote = $quotes[$product->id] ?? null)
                    <article class="bg-white rounded-xl border border-gray-200 overflow-hidden flex flex-col {{ $product->isUnavailable() ? 'opacity-60' : '' }}" wire:key="menu-{{ $product->id }}">
                        <div class="relative aspect-[4/3] bg-gray-100">
                            @if ($product->imageUrl())
                                <img src="{{ $product->imageUrl() }}" alt="{{ $product->name }}" loading="lazy" class="w-full h-full object-cover">
                            @else
                                <div class="w-full h-full flex items-center justify-center text-gray-400 text-sm">No picture</div>
                            @endif
                            @if ($product->isUnavailable())
                                <span class="absolute top-2 left-2 px-2 py-0.5 rounded-full bg-red-600 text-white text-xs font-bold">Sold out</span>
                            @endif
                        </div>

                        <div class="p-4 flex flex-col gap-3 flex-1">
                            <div>
                                <p class="font-bold text-gray-900 uppercase leading-tight">{{ $product->name }}</p>
                                <p class="text-xs text-gray-500 capitalize">{{ $product->category?->name }}</p>
                            </div>

                            <div class="mt-auto">
                                {{-- Only the current price is shown. Admins also see the regular price, so waiters cannot
                                     compare the two to the customer's advantage. --}}
                                <p class="text-xl font-bold text-gray-900">
                                    GH₵ {{ number_format($quote['price'] ?? (float) $product->selling_price, 2) }}
                                    @if ($showRegularPrice && $quote && $quote['event'])
                                        <span class="text-sm font-normal text-gray-400 line-through">{{ number_format($quote['base'], 2) }}</span>
                                    @endif
                                </p>
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @empty
        <p class="text-sm text-gray-500 py-10 text-center">Nothing on the {{ $tab }} menu yet.</p>
    @endforelse
</div>
