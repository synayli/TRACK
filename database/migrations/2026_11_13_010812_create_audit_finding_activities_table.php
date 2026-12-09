<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_finding_activities', function (Blueprint $table) {
            $table->id();

            $table->foreignId('audit_finding_id')
                ->constrained('audit_findings')
                ->cascadeOnDelete();

            $table->foreignId('audit_finding_action_id')
                ->nullable()
                ->constrained('audit_finding_actions')
                ->nullOnDelete();

            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('activity_type');
            $table->text('description');
            $table->json('changes')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_finding_activities');
    }
};
