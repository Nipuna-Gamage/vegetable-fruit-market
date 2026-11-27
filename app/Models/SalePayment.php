<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class SalePayment extends Model {
    protected $fillable = ['sale_id','method','amount','reference','paid_at','received_by'];
    protected function casts(): array { return ['amount'=>'decimal:2','paid_at'=>'datetime']; }
    public function sale(): BelongsTo { return $this->belongsTo(Sale::class); }
}
