<nav class="-mx-3 flex flex-1 justify-end items-center gap-2">
    @auth
        <a
            href="{{ url('/dashboard') }}"
            class="rounded-md px-4 py-2 text-sm font-medium text-white bg-primary-700 ring-1 ring-transparent transition hover:bg-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-400"
        >
            Dashboard
        </a>
    @else
        <a
            href="{{ route('login') }}"
            class="rounded-md px-4 py-2 text-sm font-medium text-primary-100 ring-1 ring-transparent transition hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-400"
        >
            Log in
        </a>

        @if (Route::has('register'))
            <a
                href="{{ route('register') }}"
                class="rounded-md px-4 py-2 text-sm font-medium text-white bg-primary-700 ring-1 ring-transparent transition hover:bg-primary-600 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-400"
            >
                Register
            </a>
        @endif
    @endauth
</nav>
