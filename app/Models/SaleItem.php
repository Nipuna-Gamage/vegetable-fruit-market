<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SaleItem extends Model {
    protected $fillable = ['sale_id','stock_receiving_item_id','product_id','quantity','unit_price','unit_cost','line_total','line_cost'];
    protected function casts(): array { return ['quantity'=>'decimal:3','unit_price'=>'decimal:2','unit_cost'=>'decimal:2','line_total'=>'decimal:2','line_cost'=>'decimal:2']; }
    public function sale(): BelongsTo { return $this->belongsTo(Sale::class); }
    public function batch(): BelongsTo { return $this->belongsTo(StockReceivingItem::class, 'stock_receiving_item_id'); }
    public function product(): BelongsTo { return $this->belongsTo(Product::class); }
}
