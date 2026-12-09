<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_finding_correctives', function (Blueprint $table) {
            $table->id();

            $table->foreignId('audit_finding_id')
                ->constrained('audit_findings')
                ->cascadeOnDelete();

            $table->text('corrective');

            $table->timestamps();

            $table->index('audit_finding_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_finding_correctives');
    }
};
