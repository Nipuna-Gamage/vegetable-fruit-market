<?php

namespace App\Models;

use App\Support\Decimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockReceivingItem extends Model
{
    protected $fillable = [
        'stock_receiving_id',
        'farmer_id',
        'product_id',
        'intake_mode',
        'quantity_received',
        'quantity_sold',
        'quantity_damaged',
        'quantity_returned',
        'buying_price',
        'selling_price',
        'settlement_status',
        'settlement_mode',
        'commission_rate',
        'settled_gross_sales',
        'settled_payable_amount',
        'settled_at',
        'settled_by',
        'settlement_notes',
    ];

    protected function casts(): array
    {
        return [
            'quantity_received' => 'decimal:3',
            'quantity_sold' => 'decimal:3',
            'quantity_damaged' => 'decimal:3',
            'quantity_returned' => 'decimal:3',
            'buying_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'settled_gross_sales' => 'decimal:2',
            'settled_payable_amount' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }

    public function receiving(): BelongsTo
    {
        return $this->belongsTo(StockReceiving::class, 'stock_receiving_id');
    }

    public function farmer(): BelongsTo
    {
        return $this->belongsTo(Farmer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function isUnweighed(): bool
    {
        return $this->intake_mode === 'unweighed';
    }

    public function isOpenUnweighed(): bool
    {
        return $this->isUnweighed() && $this->settlement_status === 'open';
    }

    public function isAvailableForPos(): bool
    {
        return $this->isOpenUnweighed() || Decimal::gt($this->remaining_quantity, '0.000', 3);
    }

    public function getRemainingQuantityAttribute(): string
    {
        if ($this->isUnweighed()) {
            return '0.000';
        }

        $deductions = Decimal::sum([
            $this->quantity_sold,
            $this->quantity_damaged,
            $this->quantity_returned,
        ], 3);

        $remaining = Decimal::sub($this->quantity_received, $deductions, 3);

        return Decimal::max('0.000', $remaining, 3);
    }
}
