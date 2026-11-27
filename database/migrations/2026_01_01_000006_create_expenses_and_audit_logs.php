<?php
use Illuminate\Database\Migrations\Migration; use Illuminate\Database\Schema\Blueprint; use Illuminate\Support\Facades\Schema;
return new class extends Migration { public function up(): void {
Schema::create('expenses', function(Blueprint $t){$t->id();$t->date('expense_date');$t->string('category');$t->text('description')->nullable();$t->decimal('amount',12,2);$t->string('payment_method')->nullable();$t->string('reference')->nullable();$t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();$t->timestamps();});
Schema::create('audit_logs', function(Blueprint $t){$t->id();$t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();$t->string('action');$t->string('subject_type')->nullable();$t->unsignedBigInteger('subject_id')->nullable();$t->text('description')->nullable();$t->string('ip_address',45)->nullable();$t->dateTime('created_at')->nullable();$t->index(['subject_type','subject_id']);});
} public function down(): void {Schema::dropIfExists('audit_logs');Schema::dropIfExists('expenses');} };
