<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_activities', function (Blueprint $table) {
            $table->id();

            // Related project
            $table->foreignId('project_id')
                ->constrained()
                ->cascadeOnDelete();

            // Activity identification
            $table->string('activity_code');
            $table->enum('activity_type', [
                'task',
                'milestone',
                'deliverable',
            ]);
            $table->string('name');
            $table->text('description')->nullable();

            // Activity dates
            $table->date('start_date')->nullable();
            $table->date('target_date')->nullable();
            $table->date('revised_target_date')->nullable();

            // Activity progress
            $table->unsignedTinyInteger('progress')->default(0);

            // Implementation status
            $table->enum('status', [
                'not_started',
                'in_progress',
                'pending_verification',
                'completed',
                'on_hold',
            ])->default('not_started');

            // Additional remarks
            $table->text('remarks')->nullable();

            $table->timestamps();

            // Activity codes must be unique within each project
            $table->unique(['project_id', 'activity_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_activities');
    }
};
