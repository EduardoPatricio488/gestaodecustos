<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('salary_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('salary_payments', 'meal_allowance_destination')) {
                $table->string('meal_allowance_destination', 20)->default('meal_card')->after('meal_allowance');
            }
            if (! Schema::hasColumn('salary_payments', 'meal_allowance_bank_account_id')) {
                $table->foreignId('meal_allowance_bank_account_id')->nullable()->after('bank_account_id')->constrained('bank_accounts')->nullOnDelete();
            }
            if (! Schema::hasColumn('salary_payments', 'meal_allowance_bank_balance_amount')) {
                $table->decimal('meal_allowance_bank_balance_amount', 12, 2)->default(0)->after('bank_balance_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('salary_payments', function (Blueprint $table) {
            if (Schema::hasColumn('salary_payments', 'meal_allowance_bank_account_id')) {
                $table->dropConstrainedForeignId('meal_allowance_bank_account_id');
            }
            $columns = array_values(array_filter(
                ['meal_allowance_destination', 'meal_allowance_bank_balance_amount'],
                fn (string $column): bool => Schema::hasColumn('salary_payments', $column),
            ));
            if ($columns) {
                $table->dropColumn($columns);
            }
        });
    }
};
