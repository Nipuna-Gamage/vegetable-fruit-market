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
        'quantity_received',
        'quantity_sold',
        'quantity_damaged',
        'quantity_returned',
        'buying_price',
        'selling_price',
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

    public function saleItems(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    public function getRemainingQuantityAttribute(): string
    {
        $deductions = Decimal::sum([
            $this->quantity_sold,
            $this->quantity_damaged,
            $this->quantity_returned,
        ], 3);

        $remaining = Decimal::sub($this->quantity_received, $deductions, 3);

        return Decimal::max('0.000', $remaining, 3);
    }
}
