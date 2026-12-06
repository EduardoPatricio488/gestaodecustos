<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('calendar_vacations', function (Blueprint $table): void {
            $table->string('annual_rule')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('calendar_vacations', function (Blueprint $table): void {
            $table->dropColumn('annual_rule');
        });
    }
};
