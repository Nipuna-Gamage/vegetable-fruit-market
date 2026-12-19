<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class ReceiptSetting extends Model
{
    protected $fillable = [
        'store_name',
        'phone',
        'email',
        'address_line_1',
        'address_line_2',
        'thank_you',
        'software_by',
        'updated_by',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Return active receipt header/footer settings from DB with config fallbacks.
     *
     * @return array{store_name: string, phone: string, email: string, address_line_1: string, address_line_2: string, thank_you: string, software_by: string}
     */
    public static function current(): array
    {
        $defaults = [
            'store_name' => (string) config('receipt.store_name', 'THARINDU SUPER MART'),
            'phone' => (string) config('receipt.phone', '041 228 6666'),
            'email' => (string) config('receipt.email', 'tharindusupermart@gmail.com'),
            'address_line_1' => (string) config('receipt.address_line_1', '11 කණුව, මාතර පාර, කිරින්ද,'),
            'address_line_2' => (string) config('receipt.address_line_2', 'පුහුල්වැල්ල'),
            'thank_you' => (string) config('receipt.thank_you', 'ස්තුතියි නැවත එන්න'),
            'software_by' => (string) config('receipt.software_by', 'SOFTWARE BY  0776 801 802'),
        ];

        try {
            if (!Schema::hasTable('receipt_settings')) {
                return $defaults;
            }

            $record = static::query()->first();
            if (!$record) {
                return $defaults;
            }

            return [
                'store_name' => (string) ($record->store_name ?: $defaults['store_name']),
                'phone' => (string) ($record->phone ?? ''),
                'email' => (string) ($record->email ?? ''),
                'address_line_1' => (string) ($record->address_line_1 ?? ''),
                'address_line_2' => (string) ($record->address_line_2 ?? ''),
                'thank_you' => (string) ($record->thank_you ?? ''),
                'software_by' => (string) ($record->software_by ?? ''),
            ];
        } catch (\Throwable) {
            return $defaults;
        }
    }
}
