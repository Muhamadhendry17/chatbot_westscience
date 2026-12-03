<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->string('knowledge_scope', 30)->nullable()->index()->after('title');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->string('knowledge_scope', 30)->nullable()->index()->after('phone');
        });

        $westScienceCodes = [
            'JAKWS', 'JEKWS', 'JMWS', 'WSIS', 'WSSHS', 'WSJEE', 'WSBM',
            'WSEE', 'WSAF', 'WSIST', 'WSA', 'SDI', 'JHHWS',
            'JPWS', 'JPDWS', 'JPKWS', 'JGWS', 'WSISS', 'WSLHR', 'WSNT', 'JBMWS',
        ];

        DB::table('knowledge_bases')
            ->whereIn('journal_code', $westScienceCodes)
            ->update(['knowledge_scope' => 'westscience']);

        DB::table('knowledge_bases')
            ->where(function ($query) {
                $query->whereNull('knowledge_scope')
                    ->orWhere('knowledge_scope', '');
            })
            ->update(['knowledge_scope' => 'east_sanskara']);

        DB::table('conversations')
            ->whereNull('knowledge_scope')
            ->update(['knowledge_scope' => 'east_sanskara']);
    }

    public function down(): void
    {
        Schema::table('knowledge_bases', function (Blueprint $table) {
            $table->dropColumn('knowledge_scope');
        });

        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn('knowledge_scope');
        });
    }
};
