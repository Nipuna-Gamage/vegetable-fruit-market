<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class StockReceiving extends Model {
    protected $fillable = ['reference_no', 'received_at', 'notes', 'created_by'];
    protected function casts(): array { return ['received_at' => 'datetime']; }
    public function items(): HasMany { return $this->hasMany(StockReceivingItem::class); }
}
