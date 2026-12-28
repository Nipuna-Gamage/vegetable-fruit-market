<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('farmers', function (Blueprint $table) {
            if (!Schema::hasColumn('farmers', 'supplier_type')) {
                $table->string('supplier_type', 20)->default('farmer')->after('name');
            }
        });

        if (!Schema::hasTable('farmer_product')) {
            Schema::create('farmer_product', function (Blueprint $table) {
                $table->id();
                $table->foreignId('farmer_id')->constrained('farmers')->cascadeOnDelete();
                $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['farmer_id', 'product_id']);
                $table->index(['product_id', 'farmer_id']);
            });
        }

        Schema::table('sale_items', function (Blueprint $table) {
            if (!Schema::hasColumn('sale_items', 'farmer_id')) {
                $table->foreignId('farmer_id')->nullable()->after('stock_receiving_item_id')->constrained('farmers')->restrictOnDelete();
            }
            if (!Schema::hasColumn('sale_items', 'sale_type')) {
                $table->string('sale_type', 20)->default('weighed')->after('product_id');
            }
            if (!Schema::hasColumn('sale_items', 'settlement_status')) {
                $table->string('settlement_status', 20)->default('settled')->after('line_cost');
            }
            if (!Schema::hasColumn('sale_items', 'settlement_mode')) {
                $table->string('settlement_mode', 20)->nullable()->after('settlement_status');
            }
            if (!Schema::hasColumn('sale_items', 'commission_rate')) {
                $table->decimal('commission_rate', 5, 2)->default(0)->after('settlement_mode');
            }
            if (!Schema::hasColumn('sale_items', 'commission_amount')) {
                $table->decimal('commission_amount', 12, 2)->default(0)->after('commission_rate');
            }
            if (!Schema::hasColumn('sale_items', 'payable_amount')) {
                $table->decimal('payable_amount', 12, 2)->default(0)->after('commission_amount');
            }
            if (!Schema::hasColumn('sale_items', 'settled_at')) {
                $table->dateTime('settled_at')->nullable()->after('payable_amount');
            }
            if (!Schema::hasColumn('sale_items', 'settled_by')) {
                $table->foreignId('settled_by')->nullable()->after('settled_at')->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('sale_items', 'settlement_notes')) {
                $table->text('settlement_notes')->nullable()->after('settled_by');
            }
        });

        // Allow direct unweighed sale items without requiring a stock_receiving_item batch
        Schema::table('sale_items', function (Blueprint $table) {
            $table->unsignedBigInteger('stock_receiving_item_id')->nullable()->change();
        });

        // Backfill farmer_id on existing batch-linked sale_items without altering any amounts
        DB::statement('
            UPDATE sale_items si
            INNER JOIN stock_receiving_items sri ON sri.id = si.stock_receiving_item_id
            SET si.farmer_id = sri.farmer_id
            WHERE si.farmer_id IS NULL
        ');
    }

    public function down(): void
    {
        Schema::table('sale_items', function (Blueprint $table) {
            if (Schema::hasColumn('sale_items', 'settled_by')) {
                $table->dropConstrainedForeignId('settled_by');
            }
            if (Schema::hasColumn('sale_items', 'farmer_id')) {
                $table->dropConstrainedForeignId('farmer_id');
            }
            foreach ([
                'settlement_notes',
                'settled_at',
                'payable_amount',
                'commission_amount',
                'commission_rate',
                'settlement_mode',
                'settlement_status',
                'sale_type',
            ] as $col) {
                if (Schema::hasColumn('sale_items', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('farmer_product');

        Schema::table('farmers', function (Blueprint $table) {
            if (Schema::hasColumn('farmers', 'supplier_type')) {
                $table->dropColumn('supplier_type');
            }
        });
    }
};
