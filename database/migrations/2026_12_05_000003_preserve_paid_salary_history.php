<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_payments', function (Blueprint $table): void {
            $table->dropForeign(['recurring_income_id']);
            $table->foreignId('recurring_income_id')->nullable()->change();
            $table->string('contract_description')->nullable();
            $table->date('meal_card_reference_date')->nullable();
            $table->foreign('recurring_income_id')->references('id')->on('recurring_incomes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('salary_payments')->whereNull('recurring_income_id')->exists()) {
            throw new RuntimeException('Não é possível reverter a migração enquanto existirem pagamentos sem contrato.');
        }

        Schema::table('salary_payments', function (Blueprint $table): void {
            $table->dropForeign(['recurring_income_id']);
            $table->foreignId('recurring_income_id')->nullable(false)->change();
            $table->dropColumn(['contract_description', 'meal_card_reference_date']);
            $table->foreign('recurring_income_id')->references('id')->on('recurring_incomes')->cascadeOnDelete();
        });
    }
};
