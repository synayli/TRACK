<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->id();

            // Relationship with client
            $table->foreignId('client_id')
                ->constrained()
                ->cascadeOnDelete();

            // Project information
            $table->string('project_code');
            $table->string('name');
            $table->text('description')->nullable();

            // Project dates
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();

            // Project status
            $table->enum('status', [
                'planning',
                'active',
                'on_hold',
                'completed',
                'cancelled',
            ])->default('planning');

            // Enable or disable tracking modules
            $table->boolean('risk_tracking_enabled')->default(true);
            $table->boolean('audit_tracking_enabled')->default(true);
            $table->boolean('activity_tracking_enabled')->default(true);

            $table->timestamps();

            // Project codes are unique within each client
            $table->unique(['client_id', 'project_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};