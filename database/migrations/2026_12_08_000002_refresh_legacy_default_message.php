<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_MESSAGE = "Hi Researcher!\nTerima kasih telah menghubungi Westscience-Press. Saat ini kami sedang tidak ada di tempat. Kami akan menghubungi kembali sesegera mungkin.";

    private const NEW_MESSAGE = 'Maaf kak, aku belum nangkep maksudnya. Boleh sebut nama atau kode jurnalnya? Aku bantu untuk jurnal Eastasouth Institute, Sanskara Journals, dan WestScience Press, misalnya soal biaya publikasi, jadwal terbit, atau cara submit.';

    public function up(): void
    {
        DB::table('settings')
            ->where('key', 'default_message')
            ->where('value', self::OLD_MESSAGE)
            ->update(['value' => self::NEW_MESSAGE]);

        Cache::forget('settings.all');
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('key', 'default_message')
            ->where('value', self::NEW_MESSAGE)
            ->update(['value' => self::OLD_MESSAGE]);

        Cache::forget('settings.all');
    }
};
