<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_findings', function (Blueprint $table) {
            $table->id();

            // Link the finding to a project
            $table->foreignId('project_id')
                ->constrained()
                ->cascadeOnDelete();

            // Audit information
            $table->enum('audit_type', [
                'internal',
                'external',
            ]);

            $table->unsignedInteger('finding_number');

            $table->text('clause')->nullable();
            $table->longText('description');

            $table->timestamps();

            // Finding numbers can repeat across different audit types
            $table->unique(
                ['project_id', 'audit_type', 'finding_number'],
                'audit_findings_project_type_number_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_findings');
    }
};
