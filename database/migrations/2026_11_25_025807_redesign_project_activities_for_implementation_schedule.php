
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
            // Identify whether this row is a phase or an activity.
            $table->enum('row_type', ['phase', 'activity'])
                ->default('activity');

            // Manual schedule numbering, e.g. 1., a., b.
            $table->string('schedule_no')->nullable();

            // Link activities to their parent phase.
            $table->foreignId('parent_id')
                ->nullable()
                ->constrained('project_activities')
                ->restrictOnDelete();

            // Allow users to arrange rows manually.
            $table->unsignedInteger('sort_order')->default(0);

            // New implementation schedule fields.
            $table->text('expected_participants')->nullable();
            $table->unsignedInteger('duration_days')->nullable();
            $table->date('actual_start_date')->nullable();
            $table->date('actual_end_date')->nullable();
        });

        // Convert the old status column to support the new options.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("
                ALTER TABLE project_activities
                MODIFY status VARCHAR(30) NOT NULL DEFAULT 'plan'
            ");
        }

        // Preserve the existing activity's actual start date.
        DB::statement("
            UPDATE project_activities
            SET actual_start_date = start_date
            WHERE start_date IS NOT NULL
        ");

        // Convert the old start-to-target date gap into duration.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::statement("
                UPDATE project_activities
                SET duration_days = CAST(
                    julianday(target_date) - julianday(start_date) AS INTEGER
                )
                WHERE start_date IS NOT NULL
                AND target_date IS NOT NULL
                AND target_date >= start_date
            ");
        } else {
            DB::statement("
                UPDATE project_activities
                SET duration_days = DATEDIFF(target_date, start_date)
                WHERE start_date IS NOT NULL
                AND target_date IS NOT NULL
                AND target_date >= start_date
            ");
        }

        // Map old statuses to the new three options.
        DB::statement("
            UPDATE project_activities
            SET status = CASE
                WHEN status = 'not_started' THEN 'plan'
                WHEN status = 'pending_verification' THEN 'in_progress'
                WHEN status = 'on_hold' THEN 'plan'
                ELSE status
            END
        ");
    }

    public function down(): void
    {
        // Restore the old status values.
        DB::statement("
            UPDATE project_activities
            SET status = CASE
                WHEN status = 'plan' THEN 'not_started'
                ELSE status
            END
        ");

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("
                ALTER TABLE project_activities
                MODIFY status ENUM(
                    'not_started',
                    'in_progress',
                    'pending_verification',
                    'completed',
                    'on_hold'
                ) NOT NULL DEFAULT 'not_started'
            ");
        }

        Schema::table('project_activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_id');

            $table->dropColumn([
                'row_type',
                'schedule_no',
                'sort_order',
                'expected_participants',
                'duration_days',
                'actual_start_date',
                'actual_end_date',
            ]);
        });
    }
};
