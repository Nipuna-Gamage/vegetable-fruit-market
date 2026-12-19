<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'customer_type', 'phone', 'address', 'nic_or_br', 'credit_limit', 'notes', 'is_active'];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(CustomerAccountEntry::class);
    }

    /**
     * Receivable balance owed by the customer (debit - credit).
     */
    public function getBalanceAttribute(): string
    {
        $entries = $this->relationLoaded('ledgerEntries')
            ? $this->ledgerEntries
            : $this->ledgerEntries()->get(['debit', 'credit']);

        $debit = Decimal::sum($entries->pluck('debit'), 2);
        $credit = Decimal::sum($entries->pluck('credit'), 2);

        return Decimal::sub($debit, $credit, 2);
    }
}
