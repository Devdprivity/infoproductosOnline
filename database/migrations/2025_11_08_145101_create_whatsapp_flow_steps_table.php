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
        Schema::create('whatsapp_flow_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_flow_id')->constrained()->onDelete('cascade');
            $table->integer('step_order')->default(0);
            $table->string('name');
            $table->enum('message_type', ['text', 'image', 'video', 'document'])->default('text');
            $table->text('message_content');
            $table->string('media_url')->nullable();
            $table->enum('action_type', ['none', 'send_text', 'send_cloned_product', 'save_to_crm', 'webhook'])->default('none');
            $table->json('action_data')->nullable();
            $table->boolean('wait_for_response')->default(true);
            $table->integer('timeout_seconds')->default(3600);
            $table->timestamps();

            $table->index(['whatsapp_flow_id', 'step_order']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_flow_steps');
    }
};
