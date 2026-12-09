<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Add company_id only if it does not already exist.
        if (!Schema::hasColumn('project_activities', 'company_id')) {
            Schema::table('project_activities', function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')
                    ->nullable()
                    ->after('id');
            });
        }

        // Assign existing activities to DIASPORA.
        DB::table('project_activities')
            ->whereNull('company_id')
            ->update(['company_id' => 1]);

        // Ensure company_id is mandatory and has its foreign key.
        $companyForeignKey = DB::selectOne("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'project_activities'
              AND COLUMN_NAME = 'company_id'
              AND REFERENCED_TABLE_NAME = 'companies'
            LIMIT 1
        ");

        if (!$companyForeignKey) {
            DB::statement("
                ALTER TABLE project_activities
                MODIFY company_id BIGINT UNSIGNED NOT NULL
            ");

            Schema::table('project_activities', function (Blueprint $table) {
                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->restrictOnDelete();
            });
        }

        // Drop the project foreign key FIRST.
        $projectForeignKey = DB::selectOne("
            SELECT CONSTRAINT_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'project_activities'
              AND COLUMN_NAME = 'project_id'
              AND REFERENCED_TABLE_NAME = 'projects'
            LIMIT 1
        ");

        if ($projectForeignKey) {
            DB::statement("
                ALTER TABLE project_activities
                DROP FOREIGN KEY project_activities_project_id_foreign
            ");
        }

        // Now the old project-based unique index can be removed.
        $oldIndex = DB::selectOne("
            SELECT INDEX_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'project_activities'
              AND INDEX_NAME = 'project_activities_project_id_activity_code_unique'
            LIMIT 1
        ");

        if ($oldIndex) {
            DB::statement("
                ALTER TABLE project_activities
                DROP INDEX project_activities_project_id_activity_code_unique
            ");
        }

        // Add company-based activity-code uniqueness.
        $newIndex = DB::selectOne("
            SELECT INDEX_NAME
            FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = DATABASE()
              AND TABLE_NAME = 'project_activities'
              AND INDEX_NAME = 'project_activities_company_id_activity_code_unique'
            LIMIT 1
        ");

        if (!$newIndex) {
            Schema::table('project_activities', function (Blueprint $table) {
                $table->unique(['company_id', 'activity_code']);
            });
        }

        // Remove the old project_id column last.
        if (Schema::hasColumn('project_activities', 'project_id')) {
            Schema::table('project_activities', function (Blueprint $table) {
                $table->dropColumn('project_id');
            });
        }
    }

    public function down(): void
    {
        Schema::table('project_activities', function (Blueprint $table) {
            $table->unsignedBigInteger('project_id')
                ->nullable()
                ->after('id');
        });

        Schema::table('project_activities', function (Blueprint $table) {
            $table->dropUnique([
                'company_id',
                'activity_code',
            ]);

            $table->unique([
                'project_id',
                'activity_code',
            ]);
        });

        Schema::table('project_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });
    }
};