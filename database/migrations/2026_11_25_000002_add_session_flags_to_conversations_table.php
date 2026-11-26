<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->timestamp('greeted_at')->nullable();
            $table->timestamp('menu_sent_at')->nullable();
            $table->timestamp('fallback_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['greeted_at', 'menu_sent_at', 'fallback_sent_at']);
        });
    }
};
