<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3);
            $table->string('sender', 10);
            $table->text('body');
            $table->foreignId('knowledge_base_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_answered')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->string('external_id', 191)->nullable()->unique();
            $table->string('status', 12)->default('received');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'id']);
            $table->index(['direction', 'is_answered']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
