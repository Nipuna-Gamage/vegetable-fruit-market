<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Sale extends Model {
    protected $fillable = ['invoice_no','sold_at','status','subtotal','discount','total','paid_amount','balance_amount','notes','created_by','voided_at','void_reason','voided_by'];
    protected function casts(): array { return ['sold_at'=>'datetime','voided_at'=>'datetime','subtotal'=>'decimal:2','discount'=>'decimal:2','total'=>'decimal:2','paid_amount'=>'decimal:2','balance_amount'=>'decimal:2']; }
    public function items(): HasMany { return $this->hasMany(SaleItem::class); }
    public function payments(): HasMany { return $this->hasMany(SalePayment::class); }
    public function creator(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function voidedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo { return $this->belongsTo(User::class, 'voided_by'); }
}
