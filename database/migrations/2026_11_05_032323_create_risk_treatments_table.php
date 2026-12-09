<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_treatments', function (Blueprint $table) {
            $table->id();

            // Related project
            $table->foreignId('project_id')
                ->constrained()
                ->cascadeOnDelete();

            // Risk information
            $table->string('risk_id');
            $table->text('description');

            // Five risk levels
            $table->enum('risk_level', [
                'very_high',
                'high',
                'medium',
                'low',
                'very_low',
            ]);

            // Treatment details
            $table->text('treatment_action')->nullable();
            $table->foreignId('assigned_to')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->date('target_date')->nullable();

            // Treatment progress
            $table->enum('status', [
                'not_started',
                'in_progress',
                'pending_verification',
                'closed',
            ])->default('not_started');

            $table->unsignedTinyInteger('progress')->default(0);

            $table->text('remarks')->nullable();

            $table->timestamps();

            // Risk IDs must be unique within each project
            $table->unique(['project_id', 'risk_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_treatments');
    }
};
