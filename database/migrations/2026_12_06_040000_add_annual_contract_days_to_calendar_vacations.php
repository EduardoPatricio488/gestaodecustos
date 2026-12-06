<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_vacations', function (Blueprint $table): void {
            $table->foreignId('recurring_income_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('repeats_annually')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('calendar_vacations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('recurring_income_id');
            $table->dropColumn('repeats_annually');
        });
    }
};
