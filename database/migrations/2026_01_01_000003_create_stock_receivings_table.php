<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void {
Schema::create('stock_receivings', function(Blueprint $t){$t->id();$t->string('reference_no')->unique();$t->dateTime('received_at');$t->text('notes')->nullable();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();});
Schema::create('stock_receiving_items', function(Blueprint $t){$t->id();$t->foreignId('stock_receiving_id')->constrained()->restrictOnDelete();$t->foreignId('farmer_id')->constrained()->restrictOnDelete();$t->foreignId('product_id')->constrained()->restrictOnDelete();$t->decimal('quantity_received',12,3);$t->decimal('quantity_sold',12,3)->default(0);$t->decimal('quantity_damaged',12,3)->default(0);$t->decimal('quantity_returned',12,3)->default(0);$t->decimal('buying_price',12,2);$t->decimal('selling_price',12,2);$t->timestamps();$t->index(['product_id','farmer_id']);});
} public function down(): void {Schema::dropIfExists('stock_receiving_items');Schema::dropIfExists('stock_receivings');} };
