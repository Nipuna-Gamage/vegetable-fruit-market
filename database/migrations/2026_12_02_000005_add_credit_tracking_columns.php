<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_receivings', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_receivings', 'purchase_type')) {
                $table->string('purchase_type', 20)->default('credit')->after('notes');
            }
            if (!Schema::hasColumn('stock_receivings', 'payment_method')) {
                $table->string('payment_method', 20)->nullable()->after('purchase_type');
            }
            if (!Schema::hasColumn('stock_receivings', 'total_cost')) {
                $table->decimal('total_cost', 12, 2)->default(0)->after('payment_method');
            }
            if (!Schema::hasColumn('stock_receivings', 'paid_amount')) {
                $table->decimal('paid_amount', 12, 2)->default(0)->after('total_cost');
            }
            if (!Schema::hasColumn('stock_receivings', 'balance_amount')) {
                $table->decimal('balance_amount', 12, 2)->default(0)->after('paid_amount');
            }
        });

        Schema::table('customer_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('customer_payments', 'sale_id')) {
                $table->foreignId('sale_id')->nullable()->after('customer_id')->constrained('sales')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('customer_payments', function (Blueprint $table) {
            if (Schema::hasColumn('customer_payments', 'sale_id')) {
                $table->dropConstrainedForeignId('sale_id');
            }
        });

        Schema::table('stock_receivings', function (Blueprint $table) {
            foreach (['balance_amount', 'paid_amount', 'total_cost', 'payment_method', 'purchase_type'] as $col) {
                if (Schema::hasColumn('stock_receivings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
