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
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('channel')->default('whatsapp');
            $table->boolean('ai_enabled')->default(true);
            $table->timestamp('ai_paused_at')->nullable();
            $table->string('status')->default('open'); // open / closed
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();

            $table->unique(['contact_id', 'channel']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
