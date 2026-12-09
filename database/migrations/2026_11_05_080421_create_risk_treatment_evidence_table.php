<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('risk_treatment_evidence', function (Blueprint $table) {
            $table->id();

            $table->foreignId('risk_treatment_id')
                ->constrained('risk_treatments')
                ->cascadeOnDelete();

            $table->foreignId('uploaded_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            $table->string('original_name');
            $table->string('file_path');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->default(0);

            $table->timestamps();

            $table->index('risk_treatment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('risk_treatment_evidence');
    }
};
