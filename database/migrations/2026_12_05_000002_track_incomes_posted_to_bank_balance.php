<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incomes', function (Blueprint $table): void {
            $table->boolean('bank_balance_posted')->default(false);
        });

        DB::table('recurring_incomes')
            ->where('source', 'emprego')
            ->orderBy('id')
            ->chunkById(100, function ($salaries): void {
                foreach ($salaries as $salary) {
                    $metadata = json_decode($salary->metadata ?? '{}', true, 512, JSON_THROW_ON_ERROR);
                    foreach (($metadata['annual_allowance_records'] ?? []) as $records) {
                        foreach (['holiday_allowance', 'christmas_allowance'] as $type) {
                            if (empty($records[$type])) {
                                continue;
                            }
                            DB::table('incomes')->where('id', $records[$type])
                                ->where('workspace_id', $salary->workspace_id)
                                ->where('user_id', $salary->user_id)
                                ->where('salary_recurring_income_id', $salary->id)
                                ->where('salary_income_type', $type)
                                ->whereNotNull('bank_account_id')
                                ->update(['bank_balance_posted' => true]);
                        }
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::table('incomes', function (Blueprint $table): void {
            $table->dropColumn('bank_balance_posted');
        });
    }
};
