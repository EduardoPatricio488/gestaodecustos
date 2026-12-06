<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->decimal('statement_available_balance', 15, 2)->nullable();
            $table->date('statement_balance_date')->nullable();
            $table->timestamp('statement_balance_recorded_at')->nullable();
            $table->decimal('statement_base_balance', 15, 2)->nullable();
            $table->unsignedBigInteger('statement_income_watermark')->nullable();
            $table->unsignedBigInteger('statement_expense_watermark')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bank_accounts', function (Blueprint $table) {
            $table->dropColumn(['statement_available_balance', 'statement_balance_date', 'statement_balance_recorded_at', 'statement_base_balance', 'statement_income_watermark', 'statement_expense_watermark']);
        });
    }
};
