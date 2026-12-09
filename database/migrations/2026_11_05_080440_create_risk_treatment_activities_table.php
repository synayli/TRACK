<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_treatment_activities', function (Blueprint $table) {
            $table->id();

            $table->foreignId('risk_treatment_id')
                ->constrained('risk_treatments')
                ->cascadeOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('action');
            $table->text('description')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();

            $table->timestamps();

            $table->index('risk_treatment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_treatment_activities');
    }
};
