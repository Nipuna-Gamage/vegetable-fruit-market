<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
class Product extends Model {
    protected $fillable = ['category_id', 'unit_id', 'name', 'sku', 'description', 'is_active'];
    protected function casts(): array { return ['is_active' => 'boolean']; }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function unit(): BelongsTo { return $this->belongsTo(Unit::class); }
    public function batches(): HasMany { return $this->hasMany(StockReceivingItem::class); }
    public function suppliers(): BelongsToMany { return $this->belongsToMany(Farmer::class, 'farmer_product')->withTimestamps(); }
    public function unweighedSaleItems(): HasMany { return $this->hasMany(SaleItem::class); }
}
