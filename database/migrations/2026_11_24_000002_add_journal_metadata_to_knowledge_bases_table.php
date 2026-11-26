<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->string('journal_code', 20)->nullable()->index()->after('title');
            $table->string('journal_name', 200)->nullable()->after('journal_code');
            $table->string('portal', 100)->nullable()->after('journal_name');
            $table->string('category', 50)->nullable()->after('portal');
            $table->string('months', 120)->nullable()->after('category');
        });
    }

    public function down(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->dropColumn(['journal_code', 'journal_name', 'portal', 'category', 'months']);
        });
    }
};
