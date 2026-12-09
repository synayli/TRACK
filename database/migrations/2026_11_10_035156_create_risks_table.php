
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risks', function (Blueprint $table) {
            $table->id();

            // Related project
            $table->foreignId('project_id')
                ->constrained()
                ->cascadeOnDelete();

            // Risk information
            $table->string('risk_id');
            $table->text('description');

            $table->enum('risk_level', [
                'very_high',
                'high',
                'medium',
                'low',
                'very_low',
            ]);

            $table->timestamps();

            // Each Risk ID must be unique within its project
            $table->unique(['project_id', 'risk_id']);
        });

        // Preserve existing Risk IDs from Risk Treatment records.
        // Use the earliest treatment record for each Risk ID.
        if (Schema::hasTable('risk_treatments')) {
            $existingRisks = DB::table('risk_treatments')
                ->select('project_id', 'risk_id')
                ->whereNotNull('risk_id')
                ->where('risk_id', '<>', '')
                ->groupBy('project_id', 'risk_id')
                ->get();

            foreach ($existingRisks as $existingRisk) {
                $source = DB::table('risk_treatments')
                    ->where('project_id', $existingRisk->project_id)
                    ->where('risk_id', $existingRisk->risk_id)
                    ->orderBy('id')
                    ->first();

                if ($source) {
                    DB::table('risks')->insert([
                        'project_id' => $source->project_id,
                        'risk_id' => $source->risk_id,
                        'description' => $source->description,
                        'risk_level' => $source->risk_level,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('risks');
    }
};
