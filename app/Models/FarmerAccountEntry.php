<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class FarmerAccountEntry extends Model {
    protected $fillable = ['farmer_id','entry_type','source_type','source_id','debit','credit','entry_date','description','created_by'];
    protected function casts(): array { return ['debit'=>'decimal:2','credit'=>'decimal:2','entry_date'=>'date']; }
    public function farmer(): BelongsTo { return $this->belongsTo(Farmer::class); }
}
