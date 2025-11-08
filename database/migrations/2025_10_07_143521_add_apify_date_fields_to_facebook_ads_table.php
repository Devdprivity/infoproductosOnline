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
        Schema::table('facebook_ads', function (Blueprint $table) {
            // Campos para almacenar fechas originales de Apify
            $table->bigInteger('apify_original_timestamp')->nullable()->comment('Timestamp original de Apify');
            $table->string('apify_original_date_string')->nullable()->comment('Fecha original como string de Apify');
            $table->timestamp('apify_parsed_date')->nullable()->comment('Fecha parseada de Apify');
            $table->json('apify_date_debug_info')->nullable()->comment('Info de debug para cálculo de fechas');
            
            // Índices para búsqueda por fechas
            $table->index('apify_original_timestamp');
            $table->index('apify_parsed_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('facebook_ads', function (Blueprint $table) {
            $table->dropIndex(['apify_original_timestamp']);
            $table->dropIndex(['apify_parsed_date']);
            $table->dropColumn([
                'apify_original_timestamp',
                'apify_original_date_string', 
                'apify_parsed_date',
                'apify_date_debug_info'
            ]);
        });
    }
};
