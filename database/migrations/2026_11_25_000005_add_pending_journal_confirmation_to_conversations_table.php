<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('pending_journal_code', 20)->nullable();
            $table->string('pending_journal_typo', 20)->nullable();
            $table->timestamp('pending_journal_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['pending_journal_code', 'pending_journal_typo', 'pending_journal_at']);
        });
    }
};
