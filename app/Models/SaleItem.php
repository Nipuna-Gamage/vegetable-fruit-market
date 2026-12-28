<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SaleItem extends Model {
    protected $fillable = [
        'sale_id',
        'stock_receiving_item_id',
        'farmer_id',
        'product_id',
        'sale_type',
        'quantity',
        'unit_price',
        'unit_cost',
        'line_total',
        'line_cost',
        'settlement_status',
        'settlement_mode',
        'commission_rate',
        'commission_amount',
        'payable_amount',
        'settled_at',
        'settled_by',
        'settlement_notes',
    ];

    protected function casts(): array {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'line_total' => 'decimal:2',
            'line_cost' => 'decimal:2',
            'commission_rate' => 'decimal:2',
            'commission_amount' => 'decimal:2',
            'payable_amount' => 'decimal:2',
            'settled_at' => 'datetime',
        ];
    }

    public function sale(): BelongsTo { return $this->belongsTo(Sale::class); }
    public function batch(): BelongsTo { return $this->belongsTo(StockReceivingItem::class, 'stock_receiving_item_id'); }
    public function farmer(): BelongsTo { return $this->belongsTo(Farmer::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function settledBy(): BelongsTo { return $this->belongsTo(User::class, 'settled_by'); }

    public function isUnweighed(): bool
    {
        return $this->sale_type === 'unweighed';
    }

    public function isOpenUnweighed(): bool
    {
        return $this->sale_type === 'unweighed' && $this->settlement_status === 'open';
    }
}
