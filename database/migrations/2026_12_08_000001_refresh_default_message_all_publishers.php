<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_MESSAGES = [
        'Maaf, saya belum bisa menjawab pertanyaan tersebut. Pesan Anda sudah kami catat dan admin akan segera membantu.',
        'Maaf Kak, saya belum menangkap maksud pertanyaannya. Boleh dijelaskan sedikit lagi? Kalau soal jurnal Eastasouth, sebutkan saja nama jurnalnya atau hal yang mau ditanyakan ya (submit, biaya publikasi, jadwal terbit, akreditasi, dan lain-lain).',
        'Maaf kak, aku belum nangkep maksudnya. Boleh jelasin lagi? Kalau soal jurnal Eastasouth, sebut aja nama jurnal atau yang mau ditanya (submit, biaya publikasi, jadwal terbit, akreditasi).',
    ];

    private const NEW_MESSAGE = 'Maaf kak, aku belum nangkep maksudnya. Boleh sebut nama atau kode jurnalnya? Aku bantu untuk jurnal Eastasouth Institute, Sanskara Journals, dan WestScience Press, misalnya soal biaya publikasi, jadwal terbit, atau cara submit.';

    public function up(): void
    {
        DB::table('settings')
            ->where('key', 'default_message')
            ->whereIn('value', self::OLD_MESSAGES)
            ->update(['value' => self::NEW_MESSAGE]);

        Cache::forget('settings.all');
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('key', 'default_message')
            ->where('value', self::NEW_MESSAGE)
            ->update(['value' => self::OLD_MESSAGES[2]]);

        Cache::forget('settings.all');
    }
};
