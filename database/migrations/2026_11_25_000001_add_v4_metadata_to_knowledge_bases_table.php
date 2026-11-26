<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->string('source_id', 30)->nullable()->unique();
            $table->string('publisher', 120)->nullable();
            $table->string('verification_status', 40)->nullable();
            $table->date('verified_on')->nullable();
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->dropColumn(['source_id', 'publisher', 'verification_status', 'verified_on', 'notes']);
        });
    }
};
