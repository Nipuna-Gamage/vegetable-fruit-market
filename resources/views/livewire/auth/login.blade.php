<div class="rounded-2xl bg-slate-800 p-8 shadow-2xl border border-slate-700">
    <div class="text-center mb-8">
        <div class="text-4xl mb-2">🥬</div>
        <h1 class="text-2xl font-bold text-white tracking-tight">වෙළඳපොළ කළමනාකරණ පද්ධතිය</h1>
        <p class="text-sm text-slate-400 mt-1">එළවළු සහ පලතුරු තොග හා සිල්ලර POS</p>
    </div>

    <form wire:submit.prevent="login" class="space-y-5">
        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">විද්‍යුත් තැපෑල (Email)</label>
            <input type="email" wire:model="email" autofocus
                   class="w-full rounded-lg bg-slate-900 border border-slate-700 px-4 py-2.5 text-white placeholder-slate-500 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 transition"
                   placeholder="admin@market.com">
            @error('email') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <div>
            <label class="block text-sm font-medium text-slate-300 mb-1">මුරපදය (Password)</label>
            <input type="password" wire:model="password"
                   class="w-full rounded-lg bg-slate-900 border border-slate-700 px-4 py-2.5 text-white placeholder-slate-500 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 transition"
                   placeholder="••••••••">
            @error('password') <p class="mt-1 text-sm text-red-400">{{ $message }}</p> @enderror
        </div>

        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center text-slate-400 select-none cursor-pointer">
                <input type="checkbox" wire:model="remember" class="rounded border-slate-700 bg-slate-900 text-emerald-600 focus:ring-emerald-500 mr-2">
                මතක තබාගන්න
            </label>
        </div>

        <button type="submit" wire:loading.attr="disabled"
                class="w-full rounded-lg bg-emerald-600 py-3 font-semibold text-white shadow-lg hover:bg-emerald-500 transition duration-150 disabled:opacity-50">
            <span wire:loading.remove>ඇතුළු වන්න</span>
            <span wire:loading>ඇතුළු වෙමින්...</span>
        </button>
    </form>

    <div class="mt-6 border-t border-slate-700 pt-4 text-xs text-slate-400">
        <p class="font-semibold text-slate-300 mb-1">පරීක්ෂණ ගිණුම් (Demo):</p>
        <div class="space-y-1">
            <p>👑 Admin: <code class="text-emerald-400">admin@market.com</code> / <code class="text-emerald-400">password</code></p>
            <p>👔 Manager: <code class="text-emerald-400">manager@market.com</code> / <code class="text-emerald-400">password</code></p>
            <p>💳 Cashier: <code class="text-emerald-400">cashier@market.com</code> / <code class="text-emerald-400">password</code></p>
        </div>
    </div>
</div>
