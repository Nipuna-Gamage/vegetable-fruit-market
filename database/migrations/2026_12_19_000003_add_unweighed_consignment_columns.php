<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_receiving_items', function (Blueprint $table) {
            if (!Schema::hasColumn('stock_receiving_items', 'intake_mode')) {
                $table->string('intake_mode', 20)->default('weighed')->after('product_id');
            }
            if (!Schema::hasColumn('stock_receiving_items', 'settlement_status')) {
                $table->string('settlement_status', 20)->default('settled')->after('selling_price');
            }
            if (!Schema::hasColumn('stock_receiving_items', 'settlement_mode')) {
                $table->string('settlement_mode', 20)->nullable()->after('settlement_status');
            }
            if (!Schema::hasColumn('stock_receiving_items', 'commission_rate')) {
                $table->decimal('commission_rate', 5, 2)->default(0)->after('settlement_mode');
            }
            if (!Schema::hasColumn('stock_receiving_items', 'settled_gross_sales')) {
                $table->decimal('settled_gross_sales', 12, 2)->default(0)->after('commission_rate');
            }
            if (!Schema::hasColumn('stock_receiving_items', 'settled_payable_amount')) {
                $table->decimal('settled_payable_amount', 12, 2)->default(0)->after('settled_gross_sales');
            }
            if (!Schema::hasColumn('stock_receiving_items', 'settled_at')) {
                $table->dateTime('settled_at')->nullable()->after('settled_payable_amount');
            }
            if (!Schema::hasColumn('stock_receiving_items', 'settled_by')) {
                $table->foreignId('settled_by')->nullable()->after('settled_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('stock_receiving_items', 'settlement_notes')) {
                $table->text('settlement_notes')->nullable()->after('settled_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_receiving_items', function (Blueprint $table) {
            if (Schema::hasColumn('stock_receiving_items', 'settled_by')) {
                $table->dropConstrainedForeignId('settled_by');
            }
            foreach ([
                'settlement_notes',
                'settled_at',
                'settled_payable_amount',
                'settled_gross_sales',
                'commission_rate',
                'settlement_mode',
                'settlement_status',
                'intake_mode',
            ] as $col) {
                if (Schema::hasColumn('stock_receiving_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
