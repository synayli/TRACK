<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_finding_actions', function (Blueprint $table) {
            $table->id();

            // Link to the main audit finding
            $table->foreignId('audit_finding_id')
                ->constrained('audit_findings')
                ->cascadeOnDelete();

            // Original audit action information
            $table->text('action_plan');
            $table->string('person_in_charge')->nullable();
            $table->date('completion_date')->nullable();

            // Tracking information
            $table->unsignedTinyInteger('progress')->default(0);

            $table->enum('status', [
                'not_started',
                'in_progress',
                'pending_verification',
                'closed',
                'on_hold',
            ])->default('not_started');

            $table->date('revised_completion_date')->nullable();
            $table->text('evidence_reference')->nullable();
            $table->text('remarks')->nullable();

            $table->timestamps();

            $table->index('audit_finding_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_finding_actions');
    }
};
