<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class StockAdjustment extends Model {
    protected $fillable = ['stock_receiving_item_id','type','quantity','reason','adjusted_at','created_by'];
    protected function casts(): array { return ['quantity'=>'decimal:3','adjusted_at'=>'datetime']; }
    public function batch(): BelongsTo { return $this->belongsTo(StockReceivingItem::class, 'stock_receiving_item_id'); }
}
