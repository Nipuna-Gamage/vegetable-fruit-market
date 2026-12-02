<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_payments', function (Blueprint $table) {
            if (!Schema::hasColumn('customer_payments', 'entry_type')) {
                $table->string('entry_type', 20)->default('payment')->after('sale_id');
            }
            if (!Schema::hasColumn('customer_payments', 'reversed_payment_id')) {
                $table->foreignId('reversed_payment_id')
                    ->nullable()
                    ->after('entry_type')
                    ->constrained('customer_payments')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('customer_payments', 'voided_at')) {
                $table->dateTime('voided_at')->nullable()->after('paid_at');
            }
        });

        if (!Schema::hasTable('customer_payment_allocations')) {
            Schema::create('customer_payment_allocations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('customer_payment_id')->constrained('customer_payments')->cascadeOnDelete();
                $table->foreignId('sale_id')->constrained('sales')->restrictOnDelete();
                $table->decimal('amount', 12, 2);
                $table->dateTime('reversed_at')->nullable();
                $table->foreignId('reversal_payment_id')->nullable()->constrained('customer_payments')->nullOnDelete();
                $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['sale_id', 'reversed_at'], 'cpa_sale_rev_idx');
                $table->index(['customer_payment_id', 'reversed_at'], 'cpa_pay_rev_idx');
            });
        } else {
            Schema::table('customer_payment_allocations', function (Blueprint $table) {
                $sm = Schema::getIndexes('customer_payment_allocations');
                $names = array_column($sm, 'name');
                if (!in_array('cpa_sale_rev_idx', $names, true)) {
                    $table->index(['sale_id', 'reversed_at'], 'cpa_sale_rev_idx');
                }
                if (!in_array('cpa_pay_rev_idx', $names, true)) {
                    $table->index(['customer_payment_id', 'reversed_at'], 'cpa_pay_rev_idx');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_payment_allocations');

        Schema::table('customer_payments', function (Blueprint $table) {
            if (Schema::hasColumn('customer_payments', 'reversed_payment_id')) {
                $table->dropConstrainedForeignId('reversed_payment_id');
            }
            foreach (['voided_at', 'entry_type'] as $col) {
                if (Schema::hasColumn('customer_payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
