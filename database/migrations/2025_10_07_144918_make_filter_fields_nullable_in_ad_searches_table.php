<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ad_searches', function (Blueprint $table) {
            // Hacer nullable los campos de filtros que ya no usamos
            $table->integer('days_back')->nullable()->change();
            $table->integer('min_ads')->nullable()->change();
            $table->integer('min_days_running')->nullable()->change();
            $table->integer('min_ads_for_long_running')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ad_searches', function (Blueprint $table) {
            // Revertir a valores por defecto (no nullable)
            $table->integer('days_back')->default(30)->change();
            $table->integer('min_ads')->default(10)->change();
            $table->integer('min_days_running')->default(30)->change();
            $table->integer('min_ads_for_long_running')->default(5)->change();
        });
    }
};
