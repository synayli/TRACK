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

        // Make company_id mandatory.
        Schema::table('project_activities', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')
                ->nullable(false)
                ->change();
        });

        // Check whether the company foreign key already exists.
        $foreignKeys = Schema::getForeignKeys('project_activities');

        $companyForeignKey = collect($foreignKeys)->first(
            fn ($foreignKey) =>
                in_array('company_id', $foreignKey['columns'], true)
                && $foreignKey['foreign_table'] === 'companies'
        );

        if (! $companyForeignKey) {
            Schema::table('project_activities', function (Blueprint $table) {
                $table->foreign('company_id')
                    ->references('id')
                    ->on('companies')
                    ->restrictOnDelete();
            });
        }

        // Drop the old project foreign key first.
        $projectForeignKey = collect($foreignKeys)->first(
            fn ($foreignKey) =>
                in_array('project_id', $foreignKey['columns'], true)
                && $foreignKey['foreign_table'] === 'projects'
        );

        if ($projectForeignKey) {
            Schema::table('project_activities', function (Blueprint $table) use ($projectForeignKey) {
                $table->dropForeign(['project_id']);
            });
        }

        // Inspect existing indexes.
        $indexes = Schema::getIndexes('project_activities');

        // Remove the old project-based unique index.
        $oldIndex = collect($indexes)->first(
            fn ($index) =>
                $index['name'] === 'project_activities_project_id_activity_code_unique'
        );

        if ($oldIndex) {
            Schema::table('project_activities', function (Blueprint $table) {
                $table->dropUnique('project_activities_project_id_activity_code_unique');
            });
        }

        // Add company-based activity-code uniqueness if missing.
        $indexes = Schema::getIndexes('project_activities');

        $newIndex = collect($indexes)->first(
            fn ($index) =>
                $index['name'] === 'project_activities_company_id_activity_code_unique'
        );

        if (! $newIndex) {
            Schema::table('project_activities', function (Blueprint $table) {
                $table->unique(
                    ['company_id', 'activity_code'],
                    'project_activities_company_id_activity_code_unique'
                );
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
