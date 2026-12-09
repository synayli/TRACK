<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add company_id temporarily as nullable.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')
                ->nullable()
                ->after('id');
        });

        // Assign existing findings to DIASPORA.
        DB::table('audit_findings')
            ->whereNull('company_id')
            ->update(['company_id' => 1]);

        // Make company_id mandatory.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')
                ->nullable(false)
                ->change();
        });

        // Link findings to companies.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->foreign('company_id')
                ->references('id')
                ->on('companies')
                ->restrictOnDelete();
        });

        // Update uniqueness to include company ownership.
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropUnique(
                'audit_findings_project_type_category_number_unique'
            );

            $table->unique(
                [
                    'company_id',
                    'project_id',
                    'audit_type',
                    'finding_category',
                    'finding_number',
                ],
                'audit_findings_company_project_type_category_number_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropUnique(
                'audit_findings_company_project_type_category_number_unique'
            );

            $table->unique(
                [
                    'project_id',
                    'audit_type',
                    'finding_category',
                    'finding_number',
                ],
                'audit_findings_project_type_category_number_unique'
            );

            $table->dropForeign(['company_id']);
            $table->dropColumn('company_id');
        });
    }
};