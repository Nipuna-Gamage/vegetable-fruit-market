<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_payments', function (Blueprint $table) {
            $table->string('entry_type')->default('payment')->after('method');
            $table->foreignId('reversed_payment_id')->nullable()->after('entry_type')->constrained('sale_payments')->nullOnDelete();
            $table->dateTime('voided_at')->nullable()->after('paid_at');
            $table->text('notes')->nullable()->after('voided_at');
        });

        Schema::table('farmer_payments', function (Blueprint $table) {
            $table->boolean('is_advance')->default(false)->after('method');
        });
    }

    public function down(): void
    {
        Schema::table('farmer_payments', function (Blueprint $table) {
            $table->dropColumn('is_advance');
        });

        Schema::table('sale_payments', function (Blueprint $table) {
            $table->dropForeign(['reversed_payment_id']);
            $table->dropColumn(['entry_type', 'reversed_payment_id', 'voided_at', 'notes']);
        });
    }
};
