<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->enum('finding_category', [
                'nc',
                'ofi',
            ])->default('ofi')->after('audit_type');

            $table->text('root_cause_analysis')->nullable()->after('description');

            $table->text('corrective')->nullable()->after('root_cause_analysis');
        });
    }

    public function down(): void
    {
        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropColumn([
                'finding_category',
                'root_cause_analysis',
                'corrective',
            ]);
        });
    }
};
