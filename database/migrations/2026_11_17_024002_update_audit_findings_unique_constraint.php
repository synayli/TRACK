<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keep a separate index for the project foreign key.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->index('project_id', 'audit_findings_project_id_index');
        });

        // Remove the old uniqueness rule.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropUnique('audit_findings_project_type_number_unique');
        });

        // Finding numbers can now repeat across NC and OFI categories.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->unique(
                ['project_id', 'audit_type', 'finding_category', 'finding_number'],
                'audit_findings_project_type_category_number_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropUnique('audit_findings_project_type_category_number_unique');
        });

        Schema::table('audit_findings', function (Blueprint $table) {
            $table->unique(
                ['project_id', 'audit_type', 'finding_number'],
                'audit_findings_project_type_number_unique'
            );
        });

        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropIndex('audit_findings_project_id_index');
        });
    }
};
