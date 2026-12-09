<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->string('residual_risk')->nullable()->after('risk_level');
        });
    }

    public function down(): void
    {
        Schema::table('risk_treatments', function (Blueprint $table) {
            $table->dropColumn('residual_risk');
        });
    }
};