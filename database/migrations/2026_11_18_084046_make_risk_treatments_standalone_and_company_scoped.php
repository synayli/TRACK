<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add company_id temporarily as nullable.
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')
                ->nullable()
                ->after('id');
        });

        // 2. Assign all existing RTP records to DIASPORA.
        DB::table('risk_treatments')
            ->whereNull('company_id')
            ->update(['company_id' => 1]);

        // 3. Make company_id mandatory.
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->unsignedBigInteger('company_id')
                ->nullable(false)
                ->change();
        });

        // 4. Add company foreign key.
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->foreign('company_id')
                ->references('id')
                ->on('companies')
                ->restrictOnDelete();
        });

        // 5. Remove old project and registered-risk relationships.
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->dropIndex('risk_treatments_project_id_index');
            $table->dropConstrainedForeignId('project_id');
            $table->dropConstrainedForeignId('risk_record_id');
        });
    }

    public function down(): void
    {
        // Restore the legacy columns as nullable.
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->foreignId('project_id')
                ->nullable()
                ->after('id')
                ->constrained('projects')
                ->nullOnDelete();

            $table->foreignId('risk_record_id')
                ->nullable()
                ->after('project_id')
                ->constrained('risks')
                ->nullOnDelete();
        });

        // Remove company relationship.
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });
    }
};
