<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use App\Models\ReceiptSetting;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class ReceiptSettings extends Component
{
    public string $store_name = '';
    public string $phone = '';
    public string $email = '';
    public string $address_line_1 = '';
    public string $address_line_2 = '';
    public string $thank_you = '';
    public string $software_by = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->canAny(['manage settings', 'manage users']), 403);
        $this->loadCurrent();
    }

    protected function loadCurrent(): void
    {
        $current = ReceiptSetting::current();
        $this->store_name = $current['store_name'];
        $this->phone = $current['phone'];
        $this->email = $current['email'];
        $this->address_line_1 = $current['address_line_1'];
        $this->address_line_2 = $current['address_line_2'];
        $this->thank_you = $current['thank_you'];
        $this->software_by = $current['software_by'];
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->canAny(['manage settings', 'manage users']), 403);

        $validated = $this->validate([
            'store_name' => 'required|string|max:120',
            'phone' => 'nullable|string|max:60',
            'email' => 'nullable|string|max:120',
            'address_line_1' => 'nullable|string|max:160',
            'address_line_2' => 'nullable|string|max:160',
            'thank_you' => 'nullable|string|max:120',
            'software_by' => 'nullable|string|max:120',
        ]);

        DB::transaction(function () use ($validated) {
            $record = ReceiptSetting::query()->first();
            $payload = array_merge($validated, ['updated_by' => Auth::id()]);

            if ($record) {
                $record->update($payload);
            } else {
                $record = ReceiptSetting::create($payload);
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'receipt.settings_updated',
                'subject_type' => ReceiptSetting::class,
                'subject_id' => $record->id,
                'description' => "Updated bill receipt store details: {$record->store_name}",
                'created_at' => now(),
            ]);
        });

        session()->flash('success', 'බිල්පත් තොරතුරු සාර්ථකව යාවත්කාලීන කරන ලදී.');
    }

    public function render()
    {
        return view('livewire.admin.receipt-settings')->layout('layouts.app');
    }
}
