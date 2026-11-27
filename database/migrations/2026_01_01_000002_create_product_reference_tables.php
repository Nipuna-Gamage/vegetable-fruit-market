<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void {
Schema::create('categories', fn(Blueprint $t)=>[$t->id(),$t->string('name')->unique(),$t->text('description')->nullable(),$t->boolean('is_active')->default(true),$t->timestamps()]);
Schema::create('units', fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('symbol')->unique(),$t->unsignedTinyInteger('precision')->default(3),$t->boolean('is_active')->default(true),$t->timestamps()]);
Schema::create('products', function(Blueprint $t){$t->id();$t->foreignId('category_id')->nullable()->constrained()->nullOnDelete();$t->foreignId('unit_id')->constrained();$t->string('name');$t->string('sku')->nullable()->unique();$t->text('description')->nullable();$t->boolean('is_active')->default(true);$t->timestamps();$t->index(['name','is_active']);});
} public function down(): void {Schema::dropIfExists('products');Schema::dropIfExists('units');Schema::dropIfExists('categories');} };
