<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_receiving_items') && Schema::hasColumn('sale_items', 'stock_receiving_item_id')) {
            // Preserve farmer_id and unweighed settlement metadata onto sale_items before dropping batch tables
            $rows = DB::table('sale_items')
                ->join('stock_receiving_items', 'stock_receiving_items.id', '=', 'sale_items.stock_receiving_item_id')
                ->select(
                    'sale_items.id as sale_item_id',
                    'stock_receiving_items.id as batch_id',
                    'stock_receiving_items.farmer_id as batch_farmer_id',
                    'stock_receiving_items.intake_mode',
                    'stock_receiving_items.settlement_status as batch_settlement_status',
                    'stock_receiving_items.settlement_mode as batch_settlement_mode',
                    'stock_receiving_items.commission_rate as batch_commission_rate',
                    'stock_receiving_items.settled_at as batch_settled_at',
                    'stock_receiving_items.settled_by as batch_settled_by',
                    'stock_receiving_items.settlement_notes as batch_settlement_notes',
                    'sale_items.line_total',
                    'sale_items.line_cost'
                )
                ->get();

            foreach ($rows as $row) {
                $update = [];
                if (is_null(DB::table('sale_items')->where('id', $row->sale_item_id)->value('farmer_id'))) {
                    $update['farmer_id'] = $row->batch_farmer_id;
                }
                if ($row->intake_mode === 'unweighed') {
                    $commAmt = max(0, round(((float) $row->line_total) - ((float) $row->line_cost), 2));
                    $update['settlement_status'] = $row->batch_settlement_status ?: 'open';
                    $update['settlement_mode'] = $row->batch_settlement_mode;
                    $update['commission_rate'] = $row->batch_commission_rate ?? 0;
                    $update['commission_amount'] = $commAmt;
                    $update['payable_amount'] = $row->batch_settlement_status === 'settled' ? $row->line_cost : 0;
                    $update['settled_at'] = $row->batch_settled_at;
                    $update['settled_by'] = $row->batch_settled_by;
                    $update['settlement_notes'] = $row->batch_settlement_notes;
                }
                if (!empty($update)) {
                    DB::table('sale_items')->where('id', $row->sale_item_id)->update($update);
                }
            }

            // Re-point any farmer account entries linked to StockReceivingItem batches cleanly
            $consignmentEntries = DB::table('farmer_account_entries')
                ->where('source_type', 'App\\Models\\StockReceivingItem')
                ->get();

            foreach ($consignmentEntries as $entry) {
                $matchingSaleItem = DB::table('sale_items')
                    ->where('stock_receiving_item_id', $entry->source_id)
                    ->orderBy('id')
                    ->first();

                if ($matchingSaleItem) {
                    DB::table('farmer_account_entries')
                        ->where('id', $entry->id)
                        ->update([
                            'source_type' => 'App\\Models\\SaleItem',
                            'source_id' => $matchingSaleItem->id,
                        ]);
                }
            }

            Schema::table('sale_items', function (Blueprint $table) {
                $table->dropForeign(['stock_receiving_item_id']);
                $table->dropColumn('stock_receiving_item_id');

                if (Schema::hasColumn('sale_items', 'sale_type')) {
                    $table->dropColumn('sale_type');
                }

                $table->dropForeign(['farmer_id']);
            });

            Schema::table('sale_items', function (Blueprint $table) {
                $table->unsignedBigInteger('farmer_id')->nullable(false)->change();
                $table->foreign('farmer_id')->references('id')->on('farmers')->restrictOnDelete();
                $table->string('settlement_status', 20)->default('open')->change();
            });
        }

        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('stock_receiving_items');
        Schema::dropIfExists('stock_receivings');
    }

    public function down(): void
    {
        if (!Schema::hasTable('stock_receivings')) {
            Schema::create('stock_receivings', function (Blueprint $table) {
                $table->id();
                $table->string('reference_no')->unique();
                $table->dateTime('received_at');
                $table->text('notes')->nullable();
                $table->string('purchase_type', 20)->default('credit');
                $table->string('payment_method', 20)->nullable();
                $table->decimal('total_cost', 12, 2)->default(0);
                $table->decimal('paid_amount', 12, 2)->default(0);
                $table->decimal('balance_amount', 12, 2)->default(0);
                $table->foreignId('created_by')->constrained('users');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stock_receiving_items')) {
            Schema::create('stock_receiving_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_receiving_id')->constrained()->cascadeOnDelete();
                $table->foreignId('farmer_id')->constrained()->restrictOnDelete();
                $table->foreignId('product_id')->constrained()->restrictOnDelete();
                $table->string('intake_mode', 20)->default('weighed');
                $table->decimal('quantity_received', 12, 3)->default(0);
                $table->decimal('quantity_sold', 12, 3)->default(0);
                $table->decimal('quantity_damaged', 12, 3)->default(0);
                $table->decimal('quantity_returned', 12, 3)->default(0);
                $table->decimal('buying_price', 12, 2)->default(0);
                $table->decimal('selling_price', 12, 2)->default(0);
                $table->string('settlement_status', 20)->default('settled');
                $table->string('settlement_mode', 20)->nullable();
                $table->decimal('commission_rate', 5, 2)->default(0);
                $table->decimal('settled_gross_sales', 12, 2)->default(0);
                $table->decimal('settled_payable_amount', 12, 2)->default(0);
                $table->dateTime('settled_at')->nullable();
                $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('settlement_notes')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('stock_adjustments')) {
            Schema::create('stock_adjustments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_receiving_item_id')->constrained()->restrictOnDelete();
                $table->enum('type', ['damaged', 'returned']);
                $table->decimal('quantity', 12, 3);
                $table->text('reason');
                $table->foreignId('created_by')->constrained('users');
                $table->timestamps();
            });
        }

        if (!Schema::hasColumn('sale_items', 'stock_receiving_item_id')) {
            Schema::table('sale_items', function (Blueprint $table) {
                $table->foreignId('stock_receiving_item_id')->nullable()->after('sale_id')->constrained('stock_receiving_items')->restrictOnDelete();
                $table->string('sale_type', 20)->default('unweighed')->after('product_id');
            });
        }
    }
};
