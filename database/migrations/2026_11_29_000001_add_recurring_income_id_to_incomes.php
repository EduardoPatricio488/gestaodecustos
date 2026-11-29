<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('incomes', 'recurring_income_id')) {
            Schema::table('incomes', function (Blueprint $table): void {
                $table->foreignId('recurring_income_id')->nullable()->after('workspace_id')
                    ->constrained('recurring_incomes')->nullOnDelete();
                $table->index(['workspace_id', 'recurring_income_id'], 'incomes_workspace_recurring_income_index');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('incomes', 'recurring_income_id')) {
            Schema::table('incomes', function (Blueprint $table): void {
                $table->dropIndex('incomes_workspace_recurring_income_index');
                $table->dropConstrainedForeignId('recurring_income_id');
            });
        }
    }
};
