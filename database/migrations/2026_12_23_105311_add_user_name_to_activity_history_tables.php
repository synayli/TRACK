<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_finding_activities', function (Blueprint $table) {
            $table->string('user_name')->nullable();
        });

        Schema::table('project_activity_activities', function (Blueprint $table) {
            $table->string('user_name')->nullable();
        });

        Schema::table('risk_treatment_activities', function (Blueprint $table) {
            $table->string('user_name')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('audit_finding_activities', function (Blueprint $table) {
            $table->dropColumn('user_name');
        });

        Schema::table('project_activity_activities', function (Blueprint $table) {
            $table->dropColumn('user_name');
        });

        Schema::table('risk_treatment_activities', function (Blueprint $table) {
            $table->dropColumn('user_name');
        });
    }
};
