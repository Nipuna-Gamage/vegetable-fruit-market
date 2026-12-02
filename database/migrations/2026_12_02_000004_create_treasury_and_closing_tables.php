<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->dateTime('transaction_date')->index();
            $table->string('type'); // in | out
            $table->string('category'); // sale, sale_void, customer_payment, farmer_payment, expense, opening_float, deposit_to_bank, manual_in, manual_out
            $table->decimal('amount', 12, 2);
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('bank_transactions', function (Blueprint $table) {
            $table->id();
            $table->dateTime('transaction_date')->index();
            $table->string('type'); // in | out
            $table->string('channel'); // bank | card | cheque
            $table->string('bank_name')->nullable();
            $table->string('reference')->nullable();
            $table->string('category');
            $table->decimal('amount', 12, 2);
            $table->string('status')->default('cleared'); // pending | cleared | bounced
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->text('description')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('daily_cash_closings', function (Blueprint $table) {
            $table->id();
            $table->date('closing_date')->unique();
            $table->decimal('opening_cash', 12, 2)->default(0);
            $table->decimal('cash_in', 12, 2)->default(0);
            $table->decimal('cash_out', 12, 2)->default(0);
            $table->decimal('expected_cash', 12, 2)->default(0);
            $table->decimal('counted_cash', 12, 2);
            $table->decimal('variance', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_cash_closings');
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('cash_transactions');
    }
};
