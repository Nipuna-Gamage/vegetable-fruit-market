<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
class StockReceivingItem extends Model {
    protected $fillable = ['stock_receiving_id','farmer_id','product_id','quantity_received','quantity_sold','quantity_damaged','quantity_returned','buying_price','selling_price'];
    protected function casts(): array { return ['quantity_received'=>'decimal:3','quantity_sold'=>'decimal:3','quantity_damaged'=>'decimal:3','quantity_returned'=>'decimal:3','buying_price'=>'decimal:2','selling_price'=>'decimal:2']; }
    public function receiving(): BelongsTo { return $this->belongsTo(StockReceiving::class, 'stock_receiving_id'); }
    public function farmer(): BelongsTo { return $this->belongsTo(Farmer::class); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
    public function saleItems(): HasMany { return $this->hasMany(SaleItem::class); }
    public function adjustments(): HasMany { return $this->hasMany(StockAdjustment::class); }
    public function getRemainingQuantityAttribute(): string {
        return (string) max(0, (float)$this->quantity_received - (float)$this->quantity_sold - (float)$this->quantity_damaged - (float)$this->quantity_returned);
    }
}
