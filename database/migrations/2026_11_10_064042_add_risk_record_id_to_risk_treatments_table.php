<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->foreignId('risk_record_id')
                ->nullable()
                ->after('project_id')
                ->constrained('risks')
                ->nullOnDelete();
        });

        // Link each existing treatment to its matching Risk Register record.
        DB::statement('
            UPDATE risk_treatments
            INNER JOIN risks
                ON risk_treatments.project_id = risks.project_id
                AND risk_treatments.risk_id = risks.risk_id
            SET risk_treatments.risk_record_id = risks.id
        ');
    }

    public function down(): void
    {
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('risk_record_id');
        });
    }
};
