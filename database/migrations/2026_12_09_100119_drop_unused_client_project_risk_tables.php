<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('risks');
        Schema::dropIfExists('projects');
        Schema::dropIfExists('clients');
    }

    public function down(): void
    {
        // Tables are intentionally not recreated.
    }
};