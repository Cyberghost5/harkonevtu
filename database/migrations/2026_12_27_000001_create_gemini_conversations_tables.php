<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gemini_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 200)->default('New chat');
            $table->string('model', 100)->default('gemini-helium');
            $table->string('last_interaction_id', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });

        Schema::create('gemini_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('gemini_conversations')->cascadeOnDelete();
            $table->string('role', 20); // 'user' | 'model'
            $table->longText('content');
            $table->json('tools_used')->nullable();
            $table->string('interaction_id', 255)->nullable();
            $table->json('usage')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gemini_messages');
        Schema::dropIfExists('gemini_conversations');
    }
};
