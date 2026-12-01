<!doctype html>
<html lang="si">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ config('app.name', 'Vegetable Fruit Market') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 antialiased font-sans">
    <div class="min-h-screen md:flex">
        <!-- Sidebar Navigation -->
        <aside class="w-full bg-slate-900 p-5 text-white md:min-h-screen md:w-64 flex flex-col justify-between shrink-0 shadow-xl border-r border-slate-800">
            <div>
                <!-- Brand -->
                <div class="mb-6 flex items-center gap-3">
                    <span class="text-3xl">🥬</span>
                    <div>
                        <div class="text-base font-extrabold tracking-tight text-white leading-tight">Market Manager</div>
                        <div class="text-[11px] text-emerald-400 font-medium">Vegetable & Fruit System</div>
                    </div>
                </div>

                <!-- Navigation Links -->
                <nav class="space-y-1 text-sm font-medium">
                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('dashboard') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('dashboard') }}">
                        <span>📊</span> මුල් පිටුව
                    </a>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('pos') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('pos') }}">
                        <span>💳</span> බිල්පත් / POS
                    </a>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('sales.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('sales.index') }}">
                        <span>🧾</span> විකුණුම් සහ බිල්පත්
                    </a>

                    <div class="pt-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400 px-3">
                        තොග සහ භාණ්ඩ
                    </div>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('stock.receivings*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('stock.receivings') }}">
                        <span>📦</span> තොග ලබාගැනීම් (GRN)
                    </a>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('stock.adjustments') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('stock.adjustments') }}">
                        <span>⚠️</span> තොග ගැලපීම්
                    </a>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('products.*') || request()->routeIs('categories-units') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('products.index') }}">
                        <span>🥕</span> භාණ්ඩ නාමාවලිය
                    </a>

                    <div class="pt-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400 px-3">
                        ගොවීන් සහ මුදල්
                    </div>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('farmers.index') || request()->routeIs('farmers.show') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('farmers.index') }}">
                        <span>🧑‍🌾</span> ගොවීන් සහ ගිණුම්
                    </a>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('farmers.payments') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('farmers.payments') }}">
                        <span>💸</span> ගොවි ගෙවීම්
                    </a>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('expenses.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('expenses.index') }}">
                        <span>📉</span> වියදම්
                    </a>

                    <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('reports.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                       href="{{ route('reports.index') }}">
                        <span>📈</span> වාර්තා සහ විශ්ලේෂණ
                    </a>

                    @hasrole('admin')
                        <div class="pt-3 pb-1 text-[11px] font-bold uppercase tracking-wider text-slate-400 px-3">
                            පරිපාලනය
                        </div>
                        <a class="flex items-center gap-2.5 rounded-lg px-3 py-2 transition {{ request()->routeIs('users.*') ? 'bg-emerald-600 text-white font-semibold shadow' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                           href="{{ route('users.index') }}">
                            <span>👥</span> පරිශීලකයින්
                        </a>
                    @endhasrole
                </nav>
            </div>

            <!-- User Info & Logout -->
            <div class="border-t border-slate-800 pt-4 mt-6">
                <div class="flex items-center justify-between mb-3">
                    <div class="truncate">
                        <p class="text-xs font-bold text-white truncate">{{ auth()->user()->name ?? 'System User' }}</p>
                        <p class="text-[10px] text-slate-400 capitalize">තනතුර: {{ auth()->user()->roles->first()?->name ?? 'Staff' }}</p>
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

        <!-- Main Content Area -->
        <main class="min-w-0 flex-1 p-5 md:p-8 overflow-y-auto">
            {{ $slot }}
        </main>
    </div>
    @livewireScripts
</body>
</html>
