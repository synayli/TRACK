<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_activity_assignees', function (Blueprint $table) {
            $table->id();

            // Related project activity
            $table->foreignId('project_activity_id')
                ->constrained()
                ->cascadeOnDelete();

            // Person in charge
            $table->string('person_in_charge');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_activity_assignees');
    }
};
