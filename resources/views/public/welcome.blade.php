<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Trendy</title>
    @vite('resources/css/app.css')
</head>
<body class="font-[Urbanist] text-gray-900 bg-white h-dvh overflow-hidden flex flex-col relative">

{{-- Background: the photo sits behind a white veil and a slight blur, so it is visible but never competes with the words. --}}
<div class="absolute inset-0 bg-cover bg-center" style="background-image: url('{{ asset('assets/welcome-bg.png') }}')" aria-hidden="true"></div>
<div class="absolute inset-0 bg-white/20 backdrop-blur-sm" aria-hidden="true"></div>

@include('public.partials.mobile-header')

<header class="relative z-10 hidden w-11/12 max-w-[1440px] mx-auto h-16 top-4 md:flex items-center justify-between gap-4">
    <a href="{{ route('home') }}" class="w-16 shrink-0">
        <img src="{{ asset('assets/logo.svg') }}" alt="Trendy" class="w-full">
    </a>

    <nav class="flex items-center gap-5 text-sm font-medium sm:text-base">
        <a href="{{ route('home') }}" class="hover:underline">Home</a>
        <a href="{{ route('online.menu') }}" class="hover:underline">Menu</a>
        <a href="{{ route('online.menu') }}#track" class="hover:underline">Track order</a>
    </nav>

    <a href="{{ route('online.menu') }}" class="relative flex h-10 w-10 items-center justify-center rounded-full bg-white shadow-sm hover:bg-gray-50" aria-label="Cart">
        <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L21 7H6"/>
            <circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>
        </svg>
    </a>
</header>

<main class="relative z-10 flex-1 min-h-0 w-11/12 max-w-[1440px] mx-auto grid grid-cols-1 md:grid-cols-2 items-center gap-4">


    <div class="relative order-2 md:order-1 md:col-start-1 md:row-start-1 pt-[52%] max-md:z-5 md:pt-0">
        <p class="inline-flex items-center gap-2 rounded-full bg-white/80 px-3 py-1 text-xs font-medium shadow-sm" data-testid="ordering-status">
            <span class="h-2 w-2 rounded-full {{ $enabled ? 'bg-green-500' : 'bg-gray-400' }}"></span>
            {{ $enabled ? 'Ordering is open now' : 'Ordering is closed right now' }}
        </p>

        <h1 class="mt-3 text-4xl font-extrabold leading-tight sm:text-5xl md:text-6xl">Order your</h1>
        <p class="text-3xl font-light leading-tight sm:text-4xl max-md:w-fit max-md:px-3 max-md:py-2 max-md:rounded-full max-md:bg-black/10 backdrop-blur-md md:text-5xl max-md:text-white">favourite Foods</p>

        <p class="mt-3 max-w-md text-sm text-slate-800">
            Fresh food and cold drinks from our kitchen and bar. Pay with mobile money and collect it or have it delivered.
        </p>

        <div class="mt-5 flex flex-wrap items-center gap-3">
            <a href="{{ route('online.menu') }}"
               class="inline-flex items-center gap-2 rounded-full bg-black px-6 py-3 text-sm font-semibold text-white shadow-lg hover:bg-zinc-800"
               data-testid="cart-button">
                <span class="flex h-7 w-7 items-center justify-center rounded-full bg-yellow-300 text-black">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L21 7H6"/>
                    </svg>
                </span>
                Cart
            </a>
            <a href="{{ route('online.menu') }}"
               class="rounded-full border border-gray-400 bg-white/80 px-5 py-3 text-sm font-semibold hover:bg-white"
               data-testid="see-menu">
                Menu
            </a>
            <a href="{{ route('online.menu') }}#track"
               class="rounded-full border border-gray-400 bg-white/80 px-5 py-3 text-sm font-semibold hover:bg-white"
               data-testid="track-button">
                Track order
            </a>
        </div>
    </div>

    {{-- The food, placed on the arch. --}}
    <img src="{{ asset('assets/fried-rice.png') }}" alt="Fried rice"
         class="absolute left-1/2 top-[14%] w-[64vw] max-w-[360px] -translate-x-1/2 drop-shadow-2xl order-1 md:left-auto md:right-[-6%] md:top-1/3 xl:top-1/2 md:w-[40vw] md:max-w-[620px] md:-translate-y-1/2 md:translate-x-0 z-1 lg:z-20">

    {{-- Available foods with prices. --}}
    @if ($featured->isNotEmpty())
        <section class="order-3 md:col-span-1 md:col-start-1 capitalize md:row-start-2 w-full relative" aria-label="Available foods">
            <div class="flex items-center gap-2 w-full">
                <button type="button" data-slide="-1" class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-white shadow hover:bg-gray-50" aria-label="Previous">&#8249;</button>
                <div data-slider class="flex flex-1 gap-3 overflow-x-auto scroll-smooth w-full snap-x snap-mandatory [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach ($featured as $item)
                        @php($tones = ['bg-lime-100', 'bg-pink-100', 'bg-orange-100', 'bg-sky-100'])
                        <div class="snap-start flex w-24 flex-none flex-col items-center rounded-3xl {{ $tones[$loop->index % 4] }} p-3 text-center shadow-sm" data-testid="featured-item">
                            @if ($item['image_url'])
                                <img src="{{ $item['image_url'] }}" alt="" loading="lazy" class="h-12 w-12 rounded-full object-cover">
                            @else
                                <div class="flex h-12 w-12 items-center justify-center rounded-full bg-white text-lg font-bold text-gray-600">{{ mb_substr($item['name'], 0, 1) }}</div>
                            @endif
                            <p class="mt-2 w-full truncate text-xs font-semibold">{{ $item['name'] }}</p>
                            <p class="text-xs text-gray-700">GH₵ {{ number_format($item['price'], 2) }}</p>
                        </div>
                    @endforeach
                </div>
                <button type="button" data-slide="1" class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-white shadow hover:bg-gray-50" aria-label="Next">&#8250;</button>
            </div>
        </section>
    @endif
</main>

<footer class="relative z-10 w-11/12 max-w-[1440px] mx-auto h-14 flex items-center justify-between gap-4 text-xs text-gray-600">
    <span>&copy; {{ now()->year }} Trendy</span>
    <a href="{{ route('login') }}" class="font-medium text-gray-900 underline underline-offset-4 hover:text-black" data-testid="staff-login">Staff log in</a>
</footer>

<script>
    document.querySelectorAll('[data-slide]').forEach((button) => {
        button.addEventListener('click', () => {
            const slider = button.parentElement.querySelector('[data-slider]');
            slider.scrollBy({ left: parseInt(button.dataset.slide, 10) * 120, behavior: 'smooth' });
        });
    });
</script>
</body>
</html>
