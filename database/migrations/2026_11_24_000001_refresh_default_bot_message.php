<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD_MESSAGE = 'Maaf, saya belum bisa menjawab pertanyaan tersebut. Pesan Anda sudah kami catat dan admin akan segera membantu.';

    private const NEW_MESSAGE = 'Maaf Kak, saya belum menangkap maksud pertanyaannya. Boleh dijelaskan sedikit lagi? Kalau soal jurnal Eastasouth, sebutkan saja nama jurnalnya atau hal yang mau ditanyakan ya (submit, biaya publikasi, jadwal terbit, akreditasi, dan lain-lain).';

    public function up(): void
    {
        DB::table('settings')
            ->where('key', 'default_message')
            ->where('value', self::OLD_MESSAGE)
            ->update(['value' => self::NEW_MESSAGE]);
    }

    public function down(): void
    {
        DB::table('settings')
            ->where('key', 'default_message')
            ->where('value', self::NEW_MESSAGE)
            ->update(['value' => self::OLD_MESSAGE]);
    }
};
