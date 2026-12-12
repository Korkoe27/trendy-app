<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order online</title>
    @vite('resources/css/app.css')
</head>
<body class="font-sans antialiased bg-[#f6f6f4] text-gray-900 min-h-screen pb-28 md:pb-10">

<div class="mx-auto max-w-[1280px] p-3 md:p-6">
    <form method="POST" action="{{ route('online.store') }}" id="order-form" data-has-errors="{{ $errors->any() ? '1' : '0' }}"
          class="rounded-3xl bg-white shadow-sm border border-gray-200 lg:grid lg:grid-cols-[minmax(0,1fr)_380px]">
        @csrf

        {{-- Menu column --}}
        <section class="p-4 md:p-8 min-w-0">
            <div class="flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="{{ route('home') }}" class="text-sm font-semibold text-gray-500 hover:text-gray-900 whitespace-nowrap">&larr; Home</a>
                </div>
                <a href="#checkout" class="relative inline-flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 lg:hidden" aria-label="Your order">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L21 7H6"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/></svg>
                    <span class="absolute -right-1 -top-1 hidden min-w-5 rounded-full bg-orange-500 px-1 text-center text-xs font-bold leading-5 text-white" data-cart-badge>0</span>
                </a>
            </div>

            <h1 class="mt-4 text-2xl md:text-3xl font-extrabold">Order something</h1>

            <label class="mt-4 flex items-center gap-2 rounded-full border border-gray-200 bg-[#fafafa] px-4 py-2.5">
                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="M20 20l-4-4"/></svg>
                <span class="sr-only">Search the menu</span>
                <input type="search" placeholder="Search the menu" autocomplete="off" data-search
                       class="w-full bg-transparent text-sm focus:outline-none">
            </label>

            @unless ($enabled)
                <div class="mt-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 px-4 py-3 text-sm" data-testid="online-closed">
                    Online ordering is closed right now. Please try again later.
                </div>
            @endunless

            @if (session('reorder_skipped'))
                <div class="mt-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 px-4 py-3 text-sm" data-testid="reorder-skipped">
                    Left out of your order because they are not available right now: {{ implode(', ', session('reorder_skipped')) }}.
                </div>
            @endif

            @if ($errors->any())
                <div class="mt-4 rounded-xl bg-red-50 border border-red-300 text-red-800 px-4 py-3 text-sm" role="alert" data-testid="order-error">
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            @if ($menu->isNotEmpty())
                {{-- Category chips --}}
                <div class="mt-5 -mx-1 flex gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="tablist" aria-label="Categories">
                    <button type="button" data-category="all" data-active="true" aria-pressed="true"
                            class="flex-none rounded-2xl border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold data-[active=true]:border-emerald-600 data-[active=true]:text-emerald-700">
                        All
                    </button>
                    @foreach ($menu as $section)
                        <button type="button" data-category="{{ \Illuminate\Support\Str::slug($section['category']) }}" aria-pressed="false"
                                class="flex-none rounded-2xl capitalize border border-gray-200 bg-white px-4 py-2.5 text-sm font-semibold data-[active=true]:border-emerald-600 data-[active=true]:text-emerald-700">
                            {{ $section['category'] }}
                        </button>
                    @endforeach
                </div>
            @endif

            <div class="mt-8 flex items-center justify-between gap-3">
                <h2 class="text-lg font-bold">Food and drinks</h2>
                <a href="#checkout" class="inline-flex flex-none items-center gap-1.5 rounded-full bg-gray-900 px-4 py-2 text-sm font-semibold text-white hover:bg-black lg:hidden" data-testid="go-to-checkout">
                    Checkout
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14m0 0l-6-6m6 6l6-6"/></svg>
                </a>
            </div>

            @forelse ($menu as $section)
                @php($categorySlug = \Illuminate\Support\Str::slug($section['category']))
                <div class="mt-3 grid grid-cols-2 gap-3 capitalize md:gap-4 xl:grid-cols-3" data-menu-group data-category-group="{{ $categorySlug }}">
                    @foreach ($section['items'] as $item)
                        <article class="flex flex-col rounded-2xl border border-gray-200 bg-white p-3 {{ $item['sold_out'] ? 'opacity-60' : '' }}"
                                 data-testid="menu-item" data-menu-item data-name="{{ mb_strtolower($item['name']) }}"
                                 data-category="{{ $categorySlug }}">
                            @if ($item['image_url'])
                                <img src="{{ $item['image_url'] }}" alt="" loading="lazy" data-image="{{ $item['image_url'] }}"
                                     class="aspect-[4/3] w-full rounded-xl object-cover">
                            @else
                                <div class="flex aspect-[4/3] w-full items-center justify-center rounded-xl bg-gray-100 text-2xl font-bold text-gray-400" data-image="">
                                    {{ mb_substr($item['name'], 0, 1) }}
                                </div>
                            @endif

                            <div class="mt-3 min-w-0 flex-1">
                                <p class="truncate font-semibold">{{ $item['name'] }}</p>
                                <p class="text-xs text-gray-500">{{ $section['category'] }}</p>
                                @if ($item['sold_out'])
                                    <p class="mt-1 text-xs font-semibold text-red-600">Sold out</p>
                                @endif
                            </div>

                            <div class="mt-3 flex items-center justify-between gap-2">
                                <p class="font-bold">GH₵ {{ number_format($item['price'], 2) }}</p>

                                @if (! $item['sold_out'] && $enabled)
                                    <div class="flex items-center gap-1.5" data-stepper>
                                        <button type="button" data-step="-1" data-id="{{ $item['id'] }}" data-price="{{ $item['price'] }}" data-name="{{ $item['name'] }}"
                                                class="flex h-8 w-8 items-center justify-center rounded-full border border-gray-300 text-lg leading-none hover:bg-gray-100"
                                                aria-label="Remove one {{ $item['name'] }}">−</button>
                                        <span class="w-5 text-center text-sm font-semibold" data-count="{{ $item['id'] }}">0</span>
                                        <button type="button" data-step="1" data-id="{{ $item['id'] }}" data-price="{{ $item['price'] }}" data-name="{{ $item['name'] }}"
                                                class="flex h-8 w-8 items-center justify-center rounded-full bg-orange-500 text-lg leading-none text-white hover:bg-orange-600"
                                                aria-label="Add one {{ $item['name'] }}">+</button>
                                        <input type="hidden" name="items[{{ $item['id'] }}]" value="0" data-input="{{ $item['id'] }}">
                                    </div>
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @empty
                <p class="mt-3 text-sm text-gray-500">The menu is empty right now.</p>
            @endforelse

            <p class="mt-6 hidden text-sm text-gray-500" data-no-results>No dishes match your search.</p>
        </section>

        {{-- Checkout column --}}
        <aside id="checkout" class="scroll-mt-4 border-t border-gray-200 bg-[#fafafa] p-4 md:p-6 lg:border-l lg:border-t-0 lg:rounded-r-3xl lg:sticky lg:top-6 lg:self-start">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold">My order</h2>
                <span class="text-sm text-gray-500"><span data-cart-count>0</span> items</span>
            </div>

            @if ($enabled)
                <p class="mt-4 text-sm text-gray-500 hidden" data-cart-empty>Add dishes from the menu to start your order.</p>
                <ul class="mt-4 space-y-3" data-cart-lines></ul>

                <div class="my-5 border-t border-dashed border-gray-300"></div>

                <fieldset class="space-y-2">
                    <legend class="text-sm font-semibold">How will you get it?</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer rounded-2xl border border-gray-200 bg-white p-3 text-sm font-semibold has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="fulfilment" value="pickup" class="sr-only" @checked(old('fulfilment', 'pickup') === 'pickup') data-fulfilment>
                            Pickup
                            <span class="block text-xs font-normal text-gray-500">At the bar</span>
                        </label>
                        <label class="cursor-pointer rounded-2xl border border-gray-200 bg-white p-3 text-sm font-semibold has-[:checked]:border-emerald-600 has-[:checked]:bg-emerald-50">
                            <input type="radio" name="fulfilment" value="delivery" class="sr-only" @checked(old('fulfilment') === 'delivery') data-fulfilment>
                            Delivery
                            <span class="block text-xs font-normal text-gray-500">To your door</span>
                        </label>
                    </div>
                </fieldset>

                <div class="mt-4 space-y-3">
                    <label class="block">
                        <span class="text-sm font-medium">Name</span>
                        <input name="name" value="{{ old('name') }}" required maxlength="80" autocomplete="name"
                               class="mt-1 w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-gray-900 focus:outline-none">
                    </label>

                    <label class="block">
                        <span class="text-sm font-medium">Mobile number (MoMo)</span>
                        <input name="phone" value="{{ old('phone') }}" required maxlength="20" inputmode="tel" autocomplete="tel"
                               placeholder="024 123 4567"
                               class="mt-1 w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-gray-900 focus:outline-none">
                    </label>

                    <label class="block" data-address>
                        <span class="text-sm font-medium">Delivery address</span>
                        <textarea name="address" rows="2" maxlength="300"
                                  class="mt-1 w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-gray-900 focus:outline-none">{{ old('address') }}</textarea>
                    </label>

                    <label class="block">
                        <span class="text-sm font-medium">Note for the kitchen (optional)</span>
                        <input name="notes" value="{{ old('notes') }}" maxlength="300"
                               class="mt-1 w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 focus:border-gray-900 focus:outline-none">
                    </label>
                </div>

                {{-- Honeypot: hidden from people, filled in only by bots. --}}
                <div class="hidden" aria-hidden="true">
                    <label>Leave this empty <input name="website" tabindex="-1" autocomplete="off"></label>
                </div>

                <label class="mt-6 block">
                    <span class="text-sm font-medium">Promo code (optional)</span>
                    <input name="promo_code" value="{{ old('promo_code') }}" maxlength="30" autocomplete="off" data-promo-input
                           placeholder="e.g. SAVE10"
                           class="mt-1 w-full rounded-xl border border-gray-300 bg-white px-3 py-2.5 uppercase focus:border-gray-900 focus:outline-none">
                    <span class="mt-1 block text-xs text-gray-500" data-promo-status aria-live="polite"></span>
                </label>

                <div class="mt-4 space-y-1">
                    <div class="hidden items-center justify-between text-sm text-emerald-700" data-promo-discount-row>
                        <span>Promo <span data-promo-label></span></span>
                        <span>− GH₵ <span data-promo-discount>0.00</span></span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-gray-600">Total amount</span>
                        <span class="text-2xl font-extrabold">GH₵ <span data-cart-total>0.00</span></span>
                    </div>
                </div>

                <button type="submit" id="pay-button" disabled
                        class="mt-4 w-full rounded-full bg-emerald-600 px-6 py-3.5 text-base font-semibold text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-40">
                    Pay with MoMo
                </button>
                <p class="mt-2 text-center text-xs text-gray-500">Payment is by mobile money through Paystack.</p>
            @else
                <p class="mt-4 text-sm text-gray-600">You can browse the menu, but ordering is closed right now.</p>
            @endif
        </aside>
    </form>

    {{-- Track an existing order. Separate form: it cannot sit inside the order form. --}}
    <section id="track" class="mt-6 scroll-mt-6 rounded-3xl border border-gray-200 bg-white p-5 md:p-8 md:max-w-xl">
        <div>
            <h2 class="font-bold">Track your order</h2>
            <p class="text-sm text-gray-600">Enter the order number from your confirmation and the mobile number you ordered with.</p>
        </div>

        <form method="POST" action="{{ route('online.find') }}" class="mt-4 space-y-3">
            @csrf
            <input name="code" value="{{ old('code') }}" required maxlength="20" placeholder="Order number, e.g. ONL-2026-12001"
                   autocapitalize="characters" autocomplete="off"
                   class="w-full rounded-xl border border-gray-300 px-3 py-2.5 uppercase focus:border-gray-900 focus:outline-none">
            <input name="phone" type="tel" value="{{ old('phone') }}" required maxlength="20" placeholder="Mobile number"
                   autocomplete="tel" inputmode="tel"
                   class="w-full rounded-xl border border-gray-300 px-3 py-2.5 focus:border-gray-900 focus:outline-none">
            <button type="submit" class="w-full rounded-full bg-gray-900 px-6 py-3 text-sm font-semibold text-white hover:bg-black" data-testid="track-submit">
                Track order
            </button>
        </form>
    </section>
</div>

{{-- Mobile: total and a shortcut to the checkout, always visible while choosing. --}}
@if ($enabled)
    <div class="fixed inset-x-0 bottom-0 border-t border-gray-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur lg:hidden" data-mobile-bar>
        <div class="mx-auto flex max-w-[1280px] items-center justify-between gap-3">
            <div>
                <p class="text-xs text-gray-500"><span data-cart-count>0</span> items</p>
                <p class="font-bold">GH₵ <span data-cart-total>0.00</span></p>
            </div>
            <a href="#checkout" class="rounded-full bg-orange-500 px-5 py-3 text-sm font-semibold text-white">View order</a>
        </div>
    </div>
@endif

<script>
(() => {
    const max = {{ (int) $maxLines }};
    const quantities = {};
    const details = {};

    const cartCount = document.querySelectorAll('[data-cart-count]');
    const cartTotal = document.querySelectorAll('[data-cart-total]');
    const cartBadge = document.querySelector('[data-cart-badge]');
    const cartLines = document.querySelector('[data-cart-lines]');
    const cartEmpty = document.querySelector('[data-cart-empty]');
    const payButton = document.getElementById('pay-button');
    const addressBox = document.querySelector('[data-address]');
    const fulfilment = document.querySelectorAll('[data-fulfilment]');
    const search = document.querySelector('[data-search]');
    const noResults = document.querySelector('[data-no-results]');
    const chips = document.querySelectorAll('button[data-category]');
    const items = document.querySelectorAll('[data-menu-item]');

    const money = (value) => value.toFixed(2);

    // Promo codes: checked as the customer types, so the total shows the discount before they pay.
    const promoInput = document.querySelector('[data-promo-input]');
    const promoStatus = document.querySelector('[data-promo-status]');
    const promoRow = document.querySelector('[data-promo-discount-row]');
    const promoDiscount = document.querySelector('[data-promo-discount]');
    const promoLabel = document.querySelector('[data-promo-label]');
    const promoUrl = @json(route('online.promo'));
    const csrfToken = document.querySelector('#order-form input[name="_token"]')?.value ?? '';
    let promoPercent = 0;
    let promoRequest = 0;
    let promoTimer = null;

    const checkPromo = async () => {
        const request = ++promoRequest;
        const code = promoInput.value.trim();

        if (code === '') {
            promoPercent = 0;
            promoStatus.textContent = '';
            refresh();
            return;
        }

        try {
            const response = await fetch(promoUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken },
                body: JSON.stringify({ code }),
            });
            const data = await response.json();

            if (request !== promoRequest) return; // a newer check has started since

            promoPercent = data.valid ? Number(data.percent) : 0;
            promoStatus.textContent = data.message || '';
            promoStatus.className = 'mt-1 block text-xs ' + (data.valid ? 'text-emerald-700' : 'text-red-600');
        } catch (error) {
            promoPercent = 0;
            promoStatus.textContent = 'We could not check that code. It will be checked again when you pay.';
            promoStatus.className = 'mt-1 block text-xs text-gray-500';
        }

        refresh();
    };

    // The cart survives moving between pages: it is kept in this browser until the order is submitted.
    const CART_KEY = 'trendy_cart';
    const CART_BACKUP_KEY = 'trendy_cart_backup';
    const readCart = (key) => {
        try { return JSON.parse(localStorage.getItem(key)) || {}; } catch (e) { return {}; }
    };
    const saveCart = () => {
        const saved = Object.fromEntries(Object.entries(quantities).filter(([, qty]) => qty > 0));
        localStorage.setItem(CART_KEY, JSON.stringify(saved));
    };
    const setQty = (id, qty) => {
        quantities[id] = Math.min(200, Math.max(0, parseInt(qty, 10) || 0));
        document.querySelector(`[data-count="${id}"]`).textContent = quantities[id];
        document.querySelector(`[data-input="${id}"]`).value = quantities[id];
    };

    // The − and + buttons in the checkout list change the same quantity as the menu cards.
    const stepButton = (id, step, name) => {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = step > 0 ? '+' : '−';
        button.className = 'flex h-7 w-7 items-center justify-center rounded-full text-sm font-bold hover:bg-gray-100';
        button.setAttribute('aria-label', (step > 0 ? 'Add one ' : 'Remove one ') + name);
        button.addEventListener('click', () => {
            setQty(id, quantities[id] + step);
            refresh();
        });
        return button;
    };

    const refresh = () => {
        saveCart();
        let count = 0;
        let total = 0;
        let lines = 0;

        Object.keys(quantities).forEach((id) => {
            count += quantities[id];
            total += quantities[id] * details[id].price;
            if (quantities[id] > 0) lines += 1;
        });

        cartCount.forEach((el) => el.textContent = count);
        // The promo discount is shown here; the server works out the price again when the order is placed.
        const discounted = promoPercent > 0 ? Math.round(Math.round(total * 100) * (100 - promoPercent) / 100) / 100 : total;
        cartTotal.forEach((el) => el.textContent = money(discounted));
        if (promoRow) {
            promoRow.classList.toggle('hidden', promoPercent === 0);
            promoRow.classList.toggle('flex', promoPercent > 0);
            promoDiscount.textContent = money(total - discounted);
            promoLabel.textContent = promoPercent + '% off';
        }
        if (cartBadge) {
            cartBadge.textContent = count;
            cartBadge.classList.toggle('hidden', count === 0);
        }

        if (cartLines) {
            cartLines.innerHTML = '';
            Object.keys(quantities).filter((id) => quantities[id] > 0).forEach((id) => {
                const d = details[id];
                const li = document.createElement('li');
                li.className = 'flex items-center gap-3 rounded-2xl bg-white p-2.5 border border-gray-200';

                const thumb = d.image
                    ? Object.assign(document.createElement('img'), { src: d.image, alt: '', className: 'h-12 w-12 rounded-xl object-cover flex-none' })
                    : Object.assign(document.createElement('div'), { textContent: d.name.charAt(0), className: 'h-12 w-12 rounded-xl bg-gray-100 flex-none flex uppercase items-center justify-center font-bold text-gray-400' });

                const info = document.createElement('div');
                info.className = 'min-w-0 flex-1';
                info.innerHTML = '<p class="truncate text-sm capitalize font-semibold"></p><p class="text-xs text-gray-500"></p>';
                info.querySelector('p').textContent = d.name;
                info.querySelectorAll('p')[1].textContent = quantities[id] + ' × GH₵ ' + money(d.price);

                const lineTotal = document.createElement('p');
                lineTotal.className = 'text-sm font-bold';
                lineTotal.textContent = 'GH₵ ' + money(quantities[id] * d.price);

                const controls = document.createElement('div');
                controls.className = 'flex flex-none items-center gap-0.5 rounded-full border border-gray-200 bg-white p-0.5';
                const count = document.createElement('span');
                count.className = 'min-w-5 text-center text-xs font-bold';
                count.textContent = quantities[id];
                controls.append(stepButton(id, -1, d.name), count, stepButton(id, 1, d.name));

                li.append(thumb, info, controls, lineTotal);
                cartLines.append(li);
            });
        }

        if (cartEmpty) cartEmpty.classList.toggle('hidden', count > 0);
        if (payButton) payButton.disabled = count === 0 || lines > max;
    };

    const syncAddress = () => {
        if (! addressBox) return;
        const delivery = [...fulfilment].find((r) => r.checked)?.value === 'delivery';
        addressBox.classList.toggle('hidden', !delivery);
        addressBox.querySelector('textarea').required = delivery;
    };

    document.querySelectorAll('[data-step]').forEach((button) => {
        const id = button.dataset.id;
        const card = button.closest('[data-menu-item]');
        details[id] = {
            name: button.dataset.name,
            price: parseFloat(button.dataset.price),
            image: card.querySelector('[data-image]')?.dataset.image || card.querySelector('img')?.src || null,
        };
        quantities[id] = 0;

        button.addEventListener('click', () => {
            setQty(id, quantities[id] + parseInt(button.dataset.step, 10));
            refresh();
        });
    });

    // Category chips and search both just hide cards; the order form still posts the same fields.
    let activeCategory = 'all';
    const applyFilters = () => {
        const query = (search?.value || '').trim().toLowerCase();
        let visible = 0;

        items.forEach((item) => {
            const matchesCategory = activeCategory === 'all' || item.dataset.category === activeCategory;
            const matchesSearch = query === '' || item.dataset.name.includes(query);
            const show = matchesCategory && matchesSearch;
            item.classList.toggle('hidden', !show);
            if (show) visible += 1;
        });

        noResults?.classList.toggle('hidden', visible > 0);
    };

    chips.forEach((chip) => chip.addEventListener('click', () => {
        activeCategory = chip.dataset.category;
        chips.forEach((c) => {
            const active = c === chip;
            c.dataset.active = String(active);
            c.setAttribute('aria-pressed', String(active));
        });
        applyFilters();
    }));

    search?.addEventListener('input', applyFilters);
    fulfilment.forEach((radio) => radio.addEventListener('change', syncAddress));

    const orderForm = document.getElementById('order-form');

    // A reload clears the cart. Moving between pages keeps it.
    if (performance.getEntriesByType('navigation')[0]?.type === 'reload') {
        localStorage.removeItem(CART_KEY);
    }

    // A submitted order clears the cart. If the server sent the form back with errors, the cart comes back.
    orderForm.addEventListener('submit', () => {
        localStorage.setItem(CART_BACKUP_KEY, JSON.stringify(readCart(CART_KEY)));
        localStorage.removeItem(CART_KEY);
    });
    if (orderForm.dataset.hasErrors === '1') {
        localStorage.setItem(CART_KEY, JSON.stringify(readCart(CART_BACKUP_KEY)));
    }
    localStorage.removeItem(CART_BACKUP_KEY);

    // Order again replaces the saved cart with the items of the earlier order.
    const reorder = @json($reorder);
    const restore = Object.keys(reorder).length > 0 ? reorder : readCart(CART_KEY);
    Object.entries(restore).forEach(([id, qty]) => {
        if (details[id]) setQty(id, qty);
    });

    // The checkout button scrolls smoothly down to the order summary.
    document.querySelector('[data-testid="go-to-checkout"]')?.addEventListener('click', (event) => {
        event.preventDefault();
        document.getElementById('checkout').scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    promoInput?.addEventListener('input', () => {
        clearTimeout(promoTimer);
        promoTimer = setTimeout(checkPromo, 400);
    });

    syncAddress();
    refresh();
    if (promoInput && promoInput.value.trim() !== '') checkPromo();
})();
</script>
</body>
</html>
