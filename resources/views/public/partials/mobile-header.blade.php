{{-- Phone header: a floating pill that expands into a full-height menu. Hidden from md up, where the normal header shows. --}}
<header class="group fixed top-3 left-1/2 z-50 block h-14 w-[95%] max-w-[1440px] -translate-x-1/2 overflow-hidden rounded-[1.75rem] border border-white/60 bg-white/80 font-sans shadow-[0_18px_60px_rgba(0,0,0,.18)] backdrop-blur-md transition-[height,border-radius,background-color] duration-500 ease-in-out motion-reduce:transition-none data-[open=true]:h-[calc(100dvh-1.5rem)] data-[open=true]:rounded-2xl data-[open=true]:bg-white md:hidden"
        data-header-panel data-open="false">

    <div class="flex h-14 items-center justify-between px-2">
        <button
            type="button"
            class="flex size-10 cursor-pointer items-center justify-center rounded-full border-0 bg-transparent p-0 text-gray-900 transition-colors duration-150 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-600"
            data-menu-toggle
            aria-expanded="false"
            aria-controls="site-mobile-menu"
            aria-label="Open menu"
        >
            <svg class="block size-5 group-data-[open=true]:hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <path d="M4 7h16M4 12h16M4 17h16" />
            </svg>
            <svg class="hidden size-5 group-data-[open=true]:block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                <path d="M6 6l12 12M18 6L6 18" />
            </svg>
        </button>

        <a href="{{ route('home') }}" class="block h-10" aria-label="Trendy home">
            <img src="{{ asset('assets/logo.svg') }}" alt="" class="h-full w-auto">
        </a>

        <a href="{{ route('online.menu') }}"
           class="flex h-10 w-10 items-center justify-center mr-2 rounded-full bg-black text-white"
           data-menu-close
           aria-label="Cart">
            <svg class="block size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M3 3h2l2.4 11.2a1 1 0 0 0 1 .8h9.2a1 1 0 0 0 1-.8L21 7H6"/>
                <circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>
            </svg>
            <span class="absolute right-1 top-1 hidden min-w-5 z-60 rounded-full bg-orange-500 px-1 text-center text-xs font-bold leading-5 text-white" data-cart-badge>0</span>
        </a>
    </div>

    <nav
        id="site-mobile-menu"
        class="invisible h-[calc(100%-3.5rem)] px-6 pb-6 text-center opacity-0 transition-[opacity,visibility] duration-300 ease-in-out group-data-[open=true]:visible group-data-[open=true]:opacity-100 group-data-[open=true]:delay-150 motion-reduce:transition-none"
        aria-label="Mobile"
        aria-hidden="true"
        inert
    >
        <ul class="m-0 flex h-full list-none flex-col items-center justify-center gap-7 p-0">
            <li>
                <a href="{{ route('home') }}" data-menu-close class="text-2xl leading-[1.2] text-gray-900 hover:font-bold focus-visible:outline-2 focus-visible:outline-red-600">Home</a>
            </li>
            <li>
                <a href="{{ route('online.menu') }}" data-menu-close class="text-2xl leading-[1.2] text-gray-900 hover:font-bold focus-visible:outline-2 focus-visible:outline-red-600">Menu</a>
            </li>
            <li>
                <a href="{{ route('online.menu') }}#track" data-menu-close class="text-2xl leading-[1.2] text-gray-900 hover:font-bold focus-visible:outline-2 focus-visible:outline-red-600">Track order</a>
            </li>

            <li class="mt-3">
                <a href="{{ route('online.menu') }}" data-menu-close
                   class="flex h-[52px] items-center gap-4 rounded-full bg-black px-8 text-sm font-bold leading-none text-white focus-visible:outline-2 focus-visible:outline-red-600">
                    Start an order
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M5 12h14M13 6l6 6-6 6" />
                    </svg>
                </a>
            </li>
        </ul>
    </nav>
</header>

<script>
    (() => {
        const panel = document.querySelector('[data-header-panel]');
        const toggle = panel.querySelector('[data-menu-toggle]');
        const nav = panel.querySelector('#site-mobile-menu');

        const setOpen = (open) => {
            panel.dataset.open = String(open);
            toggle.setAttribute('aria-expanded', String(open));
            toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
            nav.inert = !open;
            nav.setAttribute('aria-hidden', String(!open));
        };

        toggle.addEventListener('click', () => setOpen(panel.dataset.open !== 'true'));
        panel.querySelectorAll('[data-menu-close]').forEach((link) => link.addEventListener('click', () => setOpen(false)));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') setOpen(false);
        });
    })();
</script>
