<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Farmer extends Model
{
    protected $fillable = ['name', 'phone', 'address', 'nic', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(StockReceivingItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FarmerPayment::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(FarmerAccountEntry::class);
    }

    public function getBalanceAttribute(): float
    {
        $credit = (float) $this->ledgerEntries()->sum('credit');
        $debit = (float) $this->ledgerEntries()->sum('debit');
        return round($credit - $debit, 2);
    }

    public function getTotalReceivedAttribute(): float
    {
        return (float) $this->ledgerEntries()->where('entry_type', 'receiving')->sum('credit');
    }

    public function getTotalPaidAttribute(): float
    {
        return (float) $this->payments()->sum('amount');
    }
}
