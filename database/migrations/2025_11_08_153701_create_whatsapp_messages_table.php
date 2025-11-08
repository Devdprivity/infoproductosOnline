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
        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('whatsapp_instance_id')->constrained()->onDelete('cascade');
            $table->foreignId('whatsapp_conversation_id')->nullable()->constrained()->onDelete('set null');
            $table->string('phone_number');
            $table->string('contact_name')->nullable();
            $table->enum('direction', ['incoming', 'outgoing']);
            $table->enum('type', ['text', 'image', 'video', 'document', 'audio', 'location', 'contact'])->default('text');
            $table->text('content');
            $table->string('media_url')->nullable();
            $table->string('message_id')->unique();
            $table->boolean('is_read')->default(false);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['whatsapp_instance_id', 'phone_number']);
            $table->index(['created_at', 'is_read']);
            $table->index('message_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
