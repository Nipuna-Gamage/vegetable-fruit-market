<!doctype html>
<html lang="si" class="app-shell-html">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Vegetable Fruit Market') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="app-shell-body bg-slate-100 text-slate-800 antialiased font-sans">
    <div class="app-shell">
        <!-- Mobile Top Bar -->
        <header class="no-print md:hidden shrink-0 flex items-center justify-between bg-slate-900 px-4 py-3 text-white border-b border-slate-800 shadow-sm z-20">
            <div class="flex items-center gap-2.5">
                <span class="text-2xl">🥬</span>
                <div>
                    <div class="text-sm font-extrabold tracking-tight text-white leading-tight">Market Manager</div>
                    <div class="text-xs text-emerald-400 font-medium">Vegetable & Fruit System</div>
                </div>
            </div>
            <button type="button"
                    onclick="toggleAppSidebar()"
                    aria-label="Open navigation menu"
                    class="rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-2 text-sm font-semibold text-white transition">
                ☰ මෙනුව
            </button>
        </header>

        <!-- Mobile Drawer Backdrop -->
        <div id="sidebar-backdrop"
             onclick="toggleAppSidebar(false)"
             class="no-print fixed inset-0 z-30 bg-black/50 hidden md:hidden"></div>

        <!-- Fixed Left Sidebar -->
        <aside id="app-sidebar"
               class="app-sidebar bg-slate-900 text-white shadow-xl border-r border-slate-800 -translate-x-full md:translate-x-0 transition-transform duration-200 ease-in-out">
            <!-- Fixed Top Brand -->
            <div class="shrink-0 p-5 pb-4 flex items-center justify-between gap-3 border-b border-slate-800/60">
                <div class="flex items-center gap-3 min-w-0">
                    <span class="text-3xl shrink-0">🥬</span>
                    <div class="min-w-0">
                        <div class="text-base font-extrabold tracking-tight text-white leading-tight">Market Manager</div>
                        <div class="text-xs text-emerald-400 font-medium">Vegetable & Fruit System</div>
                    </div>
                </div>
                <button type="button"
                        onclick="toggleAppSidebar(false)"
                        aria-label="Close navigation menu"
                        class="md:hidden rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white">
                    ✕
                </button>
            </div>

            <!-- Scrollable Middle Navigation Links -->
            <nav class="app-sidebar-nav px-4 py-3 space-y-1 text-sm font-medium">
                @can('view dashboard')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('dashboard') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('dashboard') }}">
                    <span>📊</span> මුල් පිටුව
                </a>
                @endcan

                @can('manage pos')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('pos') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('pos') }}">
                    <span>💳</span> බිල්පත් / POS
                </a>
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('pos.unweighed') ? 'bg-amber-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('pos.unweighed') }}">
                    <span>🧺</span> නොමැන්න භාණ්ඩ POS
                </a>
                @endcan

                @canany(['manage pos', 'void sales'])
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('sales.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('sales.index') }}">
                    <span>🧾</span> විකුණුම් සහ බිල්පත්
                </a>
                @endcanany

                @canany(['manage stock', 'manage products'])
                <div class="pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-400 px-3">
                    තොග සහ භාණ්ඩ
                </div>
                @endcanany

                @can('manage stock')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('stock.receivings*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('stock.receivings') }}">
                    <span>📦</span> තොග ලබාගැනීම් (GRN)
                </a>

                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('stock.consignments') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('stock.consignments') }}">
                    <span>📋</span> නොමැන්න විකුණුම් / පියවීම්
                </a>

                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('stock.adjustments') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('stock.adjustments') }}">
                    <span>⚠️</span> තොග ගැලපීම්
                </a>
                @endcan

                @can('manage products')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('products.*') || request()->routeIs('categories-units') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('products.index') }}">
                    <span>🥕</span> භාණ්ඩ නාමාවලිය
                </a>
                @endcan

                @canany(['manage farmers', 'manage farmer payments', 'manage expenses', 'view reports', 'view customers'])
                <div class="pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-400 px-3">
                    ගොවීන් සහ මුදල්
                </div>
                @endcanany

                @canany(['view customers', 'manage customers', 'manage farmers', 'manage farmer payments', 'manage pos'])
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('credits.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('credits.index') }}">
                    <span>📋</span> ණය පොත (ණයට ගත් / දුන්)
                </a>
                @endcanany

                @can('view customers')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('customers.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('customers.index') }}">
                    <span>🛍️</span> ගැනුම්කරුවන්
                </a>
                @endcan

                @can('manage farmers')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('farmers.index') || request()->routeIs('farmers.show') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('farmers.index') }}">
                    <span>🧑‍🌾</span> සැපයුම්කරුවන් / ගොවීන්
                </a>
                @endcan

                @can('manage farmer payments')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('farmers.payments') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('farmers.payments') }}">
                    <span>💸</span> ගොවි ගෙවීම්
                </a>
                @endcan

                @can('manage expenses')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('expenses.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('expenses.index') }}">
                    <span>📉</span> වියදම්
                </a>
                @endcan

                @can('manage cash book')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('cash-book') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('cash-book') }}">
                    <span>💵</span> මුදල් පොත (Cash Book)
                </a>
                @endcan

                @can('close daily cash')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('cash-closing') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('cash-closing') }}">
                    <span>🔒</span> දෛනික මුදල් පියවීම
                </a>
                @endcan

                @can('manage bank register')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('bank-register') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('bank-register') }}">
                    <span>🏦</span> බැංකු ගෙවීම් ලේඛනය
                </a>
                @endcan

                @can('view reports')
                <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('reports.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                   href="{{ route('reports.index') }}">
                    <span>📈</span> වාර්තා සහ විශ්ලේෂණ
                </a>
                @endcan

                @canany(['manage users', 'manage backups', 'manage settings'])
                    <div class="pt-3 pb-1 text-xs font-bold uppercase tracking-wider text-slate-400 px-3">
                        පරිපාලනය
                    </div>
                    @can('manage users')
                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('users.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('users.index') }}">
                        <span>👥</span> පරිශීලකයින්
                    </a>
                    @endcan
                    @canany(['manage settings', 'manage users'])
                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('settings.receipt') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('settings.receipt') }}">
                        <span>🧾</span> බිල්පත් සැකසුම්
                    </a>
                    @endcanany
                    @can('manage backups')
                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('backups.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('backups.index') }}">
                        <span>💾</span> දත්ත ගබඩා පිටපත් (Backup)
                    </a>
                    @endcan
                @endcanany
            </nav>

            <!-- Fixed Bottom User Info & Logout -->
            <div class="shrink-0 border-t border-slate-800 p-5 pt-4 bg-slate-900">
                <div class="flex items-center justify-between mb-3">
                    <div class="truncate">
                        <p class="text-xs font-bold text-white truncate">{{ auth()->user()->name ?? 'System User' }}</p>
                        <p class="text-xs text-slate-400 capitalize">තනතුර: {{ auth()->user()->roles->first()?->name ?? 'Staff' }}</p>
                    </div>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="w-full rounded-lg bg-slate-800 hover:bg-slate-700 py-2 text-xs font-medium text-slate-300 hover:text-white transition">
                        ඉවත් වන්න (Sign Out)
                    </button>
                </form>
            </div>
        </aside>

        <!-- Independently Scrollable Main Content Area -->
        <main class="app-main p-5 md:p-8">
            {{ $slot }}
        </main>
    </div>

    <script>
        function toggleAppSidebar(forceState) {
            const sidebar = document.getElementById('app-sidebar');
            const backdrop = document.getElementById('sidebar-backdrop');
            if (!sidebar || !backdrop) return;

            const isClosed = sidebar.classList.contains('-translate-x-full');
            const shouldOpen = typeof forceState === 'boolean' ? forceState : isClosed;

            if (shouldOpen) {
                sidebar.classList.remove('-translate-x-full');
                backdrop.classList.remove('hidden');
            } else {
                sidebar.classList.add('-translate-x-full');
                backdrop.classList.add('hidden');
            }
        }
    </script>
    @livewireScripts
</body>
</html>
