<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('salary_payments', 'meal_allowance_manual_override')) {
            Schema::table('salary_payments', function (Blueprint $table) {
                $table->boolean('meal_allowance_manual_override')->default(false)->after('meal_allowance');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('salary_payments', 'meal_allowance_manual_override')) {
            Schema::table('salary_payments', function (Blueprint $table) {
                $table->dropColumn('meal_allowance_manual_override');
            });
        }
    }
};
