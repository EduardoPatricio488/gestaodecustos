<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('income_simulations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recurring_income_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->json('inputs');
            $table->json('results')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'user_id', 'updated_at'], 'income_simulations_owner_recent_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('income_simulations');
    }
};
