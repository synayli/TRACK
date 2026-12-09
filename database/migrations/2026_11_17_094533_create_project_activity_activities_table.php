<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_activity_activities', function (Blueprint $table) {
            $table->id();

            // Related project activity
            $table->foreignId('project_activity_id')
                ->constrained()
                ->cascadeOnDelete();

            // User who made the update
            $table->foreignId('user_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            // Update information
            $table->string('activity_type');
            $table->text('description')->nullable();
            $table->json('changes')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_activity_activities');
    }
};
