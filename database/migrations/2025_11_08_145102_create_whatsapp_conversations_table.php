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
        Schema::create('whatsapp_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_flow_id')->constrained()->onDelete('cascade');
            $table->string('phone_number');
            $table->string('contact_name')->nullable();
            $table->integer('current_step_order')->default(0);
            $table->json('data')->nullable();
            $table->enum('status', ['active', 'completed', 'abandoned'])->default('active');
            $table->timestamp('last_interaction')->nullable();
            $table->timestamps();

            $table->index(['whatsapp_flow_id', 'phone_number']);
            $table->index(['status', 'last_interaction']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_conversations');
    }
};
