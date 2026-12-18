<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    
    public function up(): void
    {
        Schema::table('audit_findings', function (Blueprint $table) {
            // Remove the old project-based unique constraint.
            $table->dropUnique(
                'audit_findings_company_project_type_category_number_unique'
            );

            // Remove the project foreign key and index.
            $table->dropForeign(['project_id']);
            $table->dropIndex('audit_findings_project_id_index');

            // Remove project_id.
            $table->dropColumn('project_id');

            // Enforce unique finding numbers within each company and audit type.
            $table->unique(
                ['company_id', 'audit_type', 'finding_category', 'finding_number'],
                'audit_findings_company_type_category_number_unique'
            );
        });
    }

    public function down(): void
    {
        // Restore project_id as a nullable column.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->foreignId('project_id')
                ->nullable()
                ->constrained()
                ->nullOnDelete();

            $table->index('project_id', 'audit_findings_project_id_index');
        });

        // Restore the previous unique constraint.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropUnique(
                'audit_findings_company_type_category_number_unique'
            );

            $table->unique(
                ['company_id', 'project_id', 'audit_type', 'finding_category', 'finding_number'],
                'audit_findings_company_project_type_category_number_unique'
            );
        });
    }
};
