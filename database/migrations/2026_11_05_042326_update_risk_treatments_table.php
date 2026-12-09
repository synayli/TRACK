<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('risk_treatments', function (Blueprint $table) {
            // Keep a separate index for the project foreign key.
            $table->index('project_id');

            // Allow multiple treatment activities under the same Risk ID.
            $table->dropUnique(['project_id', 'risk_id']);

            // Add issue tracking fields.
            $table->enum('issue_status', [
                'no_issue',
                'open',
                'resolved',
            ])->default('no_issue')->after('status');

            $table->text('issue_blocker')->nullable()->after('issue_status');
            $table->text('action_resolution')->nullable()->after('issue_blocker');

            // Add revised target date.
            $table->date('revised_target_date')->nullable()->after('target_date');

            // Add evidence reference.
            $table->string('evidence_reference')->nullable()->after('remarks');
        });

        // Add On Hold to implementation status.
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->enum('status', [
                'not_started',
                'in_progress',
                'pending_verification',
                'closed',
                'on_hold',
            ])->default('not_started')->change();
        });
    }

    public function down(): void
    {
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->dropColumn([
                'issue_status',
                'issue_blocker',
                'action_resolution',
                'revised_target_date',
                'evidence_reference',
            ]);
        });

        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->enum('status', [
                'not_started',
                'in_progress',
                'pending_verification',
                'closed',
            ])->default('not_started')->change();

            $table->unique(['project_id', 'risk_id']);
        });
    }
};