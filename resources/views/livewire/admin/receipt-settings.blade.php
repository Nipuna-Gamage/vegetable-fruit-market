<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">බිල්පත් සැකසුම් (Bill / Store Settings)</h1>
            <p class="text-sm text-slate-500">බිල්පතේ ඉහළින් සහ පහළින් මුද්‍රණය වන වෙළඳසැලේ නම, දුරකථන, ඊමේල් සහ ලිපිනය වෙනස් කරන්න</p>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-12 items-start">
        <!-- Settings Form -->
        <form wire:submit.prevent="save" class="lg:col-span-7 rounded-xl bg-white p-6 shadow-sm border border-slate-200 space-y-4">
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">වෙළඳසැලේ නම (Store Name) *</label>
                <input type="text" wire:model.live="store_name"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none" required>
                @error('store_name') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="grid sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">දුරකථන අංකය (Phone)</label>
                    <input type="text" wire:model.live="phone" placeholder="041 228 6666"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @error('phone') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">විද්‍යුත් තැපෑල (Email)</label>
                    <input type="text" wire:model.live="email" placeholder="shop@example.com"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @error('email') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">ලිපිනය - පේළිය 1 (Address Line 1)</label>
                <input type="text" wire:model.live="address_line_1" placeholder="11 කණුව, මාතර පාර, කිරින්ද,"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                @error('address_line_1') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">ලිපිනය - පේළිය 2 (Address Line 2)</label>
                <input type="text" wire:model.live="address_line_2" placeholder="පුහුල්වැල්ල"
                       class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                @error('address_line_2') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
            </div>

            <div class="grid sm:grid-cols-2 gap-4 pt-2 border-t border-slate-100">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">ස්තුති පණිවිඩය (Footer Greeting)</label>
                    <input type="text" wire:model.live="thank_you"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @error('thank_you') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">පහළ සටහන (Software By Credit)</label>
                    <input type="text" wire:model.live="software_by"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @error('software_by') <p class="text-xs text-rose-600 mt-1">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="flex justify-end pt-3 border-t border-slate-200">
                <button type="submit" wire:loading.attr="disabled"
                        class="rounded-lg bg-emerald-600 hover:bg-emerald-500 px-5 py-2.5 text-sm font-semibold text-white shadow disabled:opacity-50">
                    💾 සැකසුම් සුරකින්න (Save)
                </button>
            </div>
        </form>

        <!-- Live Bill Preview -->
        <div class="lg:col-span-5 rounded-xl bg-white p-5 shadow-sm border border-slate-200 space-y-3">
            <h2 class="text-sm font-bold text-slate-800 border-b pb-2">සජීවී බිල්පත් පෙරදසුන (Live Preview)</h2>
            <div class="mx-auto max-w-[330px] border border-slate-300 rounded-lg p-4 bg-white text-slate-950 font-sans text-[12px] leading-snug">
                <div class="text-center pb-2">
                    <div class="text-[17px] font-bold tracking-wide uppercase">{{ $store_name ?: 'STORE NAME' }}</div>
                    @if($phone)<div class="text-[13px] font-semibold mt-0.5">{{ $phone }}</div>@endif
                    @if($email)<div class="text-[11px] text-slate-900">{{ $email }}</div>@endif
                    @if($address_line_1)<div class="text-[11px] text-slate-900 mt-1">{{ $address_line_1 }}</div>@endif
                    @if($address_line_2)<div class="text-[11px] text-slate-900">{{ $address_line_2 }}</div>@endif
                </div>
                <div class="border-t border-slate-900 my-1.5"></div>
                <div class="text-[11px] font-sans tabular-nums space-y-0.5 py-0.5">
                    <div class="flex justify-between"><span>{{ now()->format('Y-M-d') }}</span><span>{{ now()->format('h:i:s A') }}</span></div>
                    <div class="flex justify-between"><span>INV-PREVIEW-001</span><span>{{ strtoupper(auth()->user()?->name ?? 'ADMIN') }}</span></div>
                </div>
                <div class="border-t border-slate-900 my-1.5"></div>
                <div class="text-[11px] text-slate-500 text-center py-2">[ භාණ්ඩ සහ මුදල් විස්තර මෙහි දිස්වේ ]</div>
                <div class="border-t border-b border-slate-900 h-[3px] my-1.5"></div>
                @if($thank_you)
                    <div class="text-center text-[11px] font-semibold py-0.5">........... {{ $thank_you }} ...........</div>
                    <div class="border-t border-slate-900 my-1.5"></div>
                @endif
                @if($software_by)
                    <div class="text-center text-[10px] font-sans tabular-nums text-slate-900">{{ $software_by }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
