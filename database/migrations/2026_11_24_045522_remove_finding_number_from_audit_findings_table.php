<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropUnique('audit_findings_company_type_category_number_unique');
            $table->dropColumn('finding_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->unsignedInteger('finding_number')->nullable();

            $table->unique(
                ['company_id', 'audit_type', 'finding_category', 'finding_number'],
                'audit_findings_company_type_category_number_unique'
            );
        });
    }
};
