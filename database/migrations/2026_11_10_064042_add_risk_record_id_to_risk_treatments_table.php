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
        DB::table('risk_treatments')
            ->whereNull('risk_record_id')
            ->orderBy('id')
            ->get(['id', 'project_id', 'risk_id'])
            ->each(function ($treatment) {
                $riskId = DB::table('risks')
                    ->where('project_id', $treatment->project_id)
                    ->where('risk_id', $treatment->risk_id)
                    ->value('id');

                if ($riskId !== null) {
                    DB::table('risk_treatments')
                        ->where('id', $treatment->id)
                        ->update(['risk_record_id' => $riskId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('risk_record_id');
        });
    }
};
