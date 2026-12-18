<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_activities', function (Blueprint $table) {
            $table->foreignId('implementation_year_id')
                ->nullable()
                ->after('company_id');
        });

        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->foreignId('implementation_year_id')
                ->nullable()
                ->after('company_id');
        });

        Schema::table('audit_findings', function (Blueprint $table) {
            $table->foreignId('implementation_year_id')
                ->nullable()
                ->after('company_id');
        });

        $companyIds = DB::table('companies')->pluck('id');

        foreach ($companyIds as $companyId) {
            $yearId = DB::table('implementation_years')
                ->where('company_id', $companyId)
                ->where('year', 2026)
                ->value('id');

            if (! $yearId) {
                $yearId = DB::table('implementation_years')->insertGetId([
                    'company_id' => $companyId,
                    'year' => 2026,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('project_activities')
                ->where('company_id', $companyId)
                ->update(['implementation_year_id' => $yearId]);

            DB::table('risk_treatments')
                ->where('company_id', $companyId)
                ->update(['implementation_year_id' => $yearId]);

            DB::table('audit_findings')
                ->where('company_id', $companyId)
                ->update(['implementation_year_id' => $yearId]);
        }

        Schema::table('project_activities', function (Blueprint $table) {
            $table->unsignedBigInteger('implementation_year_id')
                ->nullable(false)
                ->change();
        });

        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->unsignedBigInteger('implementation_year_id')
                ->nullable(false)
                ->change();
        });

        Schema::table('audit_findings', function (Blueprint $table) {
            $table->unsignedBigInteger('implementation_year_id')
                ->nullable(false)
                ->change();
        });
        
        Schema::table('project_activities', function (Blueprint $table) {
            $table->enum('activity_type', [
                'task',
                'milestone',
                'deliverable',
            ])->nullable()->change();
        });

        Schema::table('project_activities', function (Blueprint $table) {
            $table->foreign('implementation_year_id')
                ->references('id')
                ->on('implementation_years')
                ->restrictOnDelete();
        });

        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->foreign('implementation_year_id')
                ->references('id')
                ->on('implementation_years')
                ->restrictOnDelete();
        });

        Schema::table('audit_findings', function (Blueprint $table) {
            $table->foreign('implementation_year_id')
                ->references('id')
                ->on('implementation_years')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('project_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('implementation_year_id');
        });

        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('implementation_year_id');
        });

        Schema::table('audit_findings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('implementation_year_id');
        });

        // Keep implementation years intact.
        // They are removed only when the implementation_years table is dropped.
    }
};
