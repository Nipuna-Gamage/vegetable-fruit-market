<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Farmer extends Model
{
    protected $fillable = ['name', 'supplier_type', 'phone', 'address', 'nic', 'notes', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function suppliedProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'farmer_product')->withTimestamps();
    }

    public function unweighedSaleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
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

    public function getBalanceAttribute(): string
    {
        $entries = $this->relationLoaded('ledgerEntries')
            ? $this->ledgerEntries
            : $this->ledgerEntries()->get(['debit', 'credit']);

        $credit = Decimal::sum($entries->pluck('credit'), 2);
        $debit = Decimal::sum($entries->pluck('debit'), 2);

        return Decimal::sub($credit, $debit, 2);
    }

    public function getTotalReceivedAttribute(): string
    {
        $entries = $this->relationLoaded('ledgerEntries')
            ? $this->ledgerEntries->where('entry_type', 'receiving')
            : $this->ledgerEntries()->where('entry_type', 'receiving')->get(['credit']);

        return Decimal::sum($entries->pluck('credit'), 2);
    }

    public function getTotalPaidAttribute(): string
    {
        $payments = $this->relationLoaded('payments')
            ? $this->payments
            : $this->payments()->get(['amount']);

        return Decimal::sum($payments->pluck('amount'), 2);
    }
}
