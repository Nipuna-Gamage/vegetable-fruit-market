<div class="mx-auto max-w-7xl space-y-6">
    <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-800">දත්ත ගබඩා පිටපත් (Database Backup / Restore)</h1>
            <p class="text-sm text-slate-500">ආරක්ෂිත SQL පිටපත් ලබා ගැනීම, බාගත කිරීම සහ ප්‍රතිසාධනය</p>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-800">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Create Backup Card -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm space-y-4">
            <h2 class="text-base font-bold text-slate-800">නව Backup පිටපතක් සාදන්න</h2>
            <p class="text-xs text-slate-500">සම්පූර්ණ වගු ව්‍යුහය සහ දත්ත `.sql` ගොනුවක් ලෙස සුරකිනු ඇත.</p>
            <form wire:submit.prevent="createBackup" class="flex flex-col sm:flex-row gap-3">
                <input type="text" wire:model="label" placeholder="විකල්ප නමක් (උදා: daily)"
                       class="flex-1 rounded-lg border border-slate-300 px-3 py-2 text-sm">
                <button type="submit"
                        class="rounded-lg bg-emerald-600 hover:bg-emerald-700 px-4 py-2 text-sm font-semibold text-white shadow">
                    💾 Backup සාදන්න
                </button>
            </form>
            @error('label') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        </div>

        <!-- Upload SQL Backup Card -->
        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm space-y-4">
            <h2 class="text-base font-bold text-slate-800">SQL ගොනුවක් උඩුගත කරන්න (Upload)</h2>
            <p class="text-xs text-slate-500">පෙර බාගත කළ `.sql` පිටපතක් Restore කිරීම සඳහා උඩුගත කරන්න.</p>
            <form wire:submit.prevent="uploadBackup" class="flex flex-col sm:flex-row gap-3 items-start sm:items-center">
                <input type="file" wire:model="uploadedSql" accept=".sql"
                       class="flex-1 text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:font-semibold file:text-slate-700">
                <button type="submit"
                        class="rounded-lg bg-slate-800 hover:bg-slate-900 px-4 py-2 text-sm font-semibold text-white">
                    ⬆️ උඩුගත කරන්න
                </button>
            </form>
            @error('uploadedSql') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
        </div>
    </div>

    <!-- Backup Files List -->
    <div class="rounded-xl border border-slate-200 bg-white shadow-sm overflow-hidden">
        <div class="border-b border-slate-200 px-5 py-3 flex items-center justify-between">
            <h3 class="font-bold text-slate-800">සුරැකි Backup ගොනු ({{ count($backups) }})</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-slate-600">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">ගොනු නාමය</th>
                        <th class="px-4 py-3 text-left font-semibold">ප්‍රමාණය</th>
                        <th class="px-4 py-3 text-left font-semibold">සෑදූ වේලාව</th>
                        <th class="px-4 py-3 text-right font-semibold">ක්‍රියා</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($backups as $backup)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-mono text-xs text-slate-800">{{ $backup['filename'] }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $backup['size_human'] }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $backup['created_at'] }}</td>
                            <td class="px-4 py-3 text-right space-x-2">
                                <a href="{{ route('backups.download', ['filename' => $backup['filename']]) }}"
                                   class="inline-flex items-center rounded-md border border-slate-300 bg-white hover:bg-slate-50 px-2.5 py-1 text-xs font-semibold text-slate-700">
                                    ⬇️ බාගත (Download)
                                </a>
                                <button type="button"
                                        wire:click="openRestoreModal('{{ $backup['filename'] }}')"
                                        class="inline-flex items-center rounded-md border border-amber-300 bg-amber-50 hover:bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">
                                    ♻️ Restore
                                </button>
                                <button type="button"
                                        wire:click="deleteBackup('{{ $backup['filename'] }}')"
                                        wire:confirm="මෙම Backup ගොනුව මකා දැමීමට විශ්වාසද?"
                                        class="inline-flex items-center rounded-md border border-red-200 bg-red-50 hover:bg-red-100 px-2.5 py-1 text-xs font-semibold text-red-700">
                                    🗑️ මකන්න
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-4 py-8 text-center text-slate-400">
                                තවමත් Backup ගොනු නොමැත. ඉහත බොත්තමෙන් නව පිටපතක් සාදන්න.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Restore Confirmation Modal -->
    @if($showRestoreModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl space-y-4">
                <h3 class="text-lg font-bold text-red-700">⚠️ දත්ත ගබඩාව Restore කිරීම</h3>
                <p class="text-sm text-slate-600">
                    ඔබ <span class="font-mono font-semibold text-slate-800">{{ $restoreFilename }}</span> ගොනුවෙන් සම්පූර්ණ දත්ත ගබඩාව ප්‍රතිසාධනය කිරීමට යයි.
                    දැනට පවතින දත්ත මෙම පිටපත මඟින් ප්‍රතිස්ථාපනය වනු ඇත.
                </p>

                <label class="flex items-start gap-2.5 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                    <input type="checkbox" wire:model="confirmRestore" class="mt-0.5 rounded border-amber-400 text-red-600">
                    <span>මෙම ක්‍රියාව මඟින් වත්මන් දත්ත ප්‍රතිස්ථාපනය වන බව මම තේරුම් ගෙන ඇති අතර Restore කිරීමට එකඟ වෙමි.</span>
                </label>
                @error('confirmRestore') <p class="text-xs text-red-600">{{ $message }}</p> @enderror

                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" wire:click="closeRestoreModal"
                            class="rounded-lg border border-slate-300 px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                        අවලංගු කරන්න
                    </button>
                    <button type="button" wire:click="executeRestore"
                            class="rounded-lg bg-red-600 hover:bg-red-700 px-4 py-2 text-xs font-semibold text-white">
                        තහවුරු කර Restore කරන්න
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
