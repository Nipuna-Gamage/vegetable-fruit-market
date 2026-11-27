<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void { Schema::create('farmers', function(Blueprint $t){ $t->id(); $t->string('name'); $t->string('phone')->nullable(); $t->text('address')->nullable(); $t->string('nic')->nullable()->index(); $t->text('notes')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps(); }); } public function down(): void { Schema::dropIfExists('farmers'); } };
