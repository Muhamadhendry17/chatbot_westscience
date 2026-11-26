<?php

namespace Tests\Unit;

use App\Services\Chatbot\Humanizer;
use PHPUnit\Framework\TestCase;

class HumanizerTest extends TestCase
{
    public function test_replaces_formal_address_with_kak(): void
    {
        $this->assertSame('Silakan, Kak.', Humanizer::soften('Silakan, Anda.'));
        $this->assertSame('silakan, kak.', Humanizer::soften('silakan, anda.'));
    }

    public function test_does_not_change_kak_to_kakak(): void
    {
        $this->assertSame('Kalau Kak kirim judulnya.', Humanizer::soften('Kalau Kak kirim judulnya.'));
        $this->assertSame('Siap, Kak.', Humanizer::soften('Siap, Kak.'));
    }

    public function test_softens_stiff_words(): void
    {
        $this->assertSame('Ada 3 jurnal yang punya template.', Humanizer::soften('Terdapat 3 jurnal yang memiliki template.'));
    }

    public function test_removes_source_attribution_from_apc_answer(): void
    {
        $answer = 'Biaya publikasi (APC) SMB menurut halaman resmi biaya/kebijakan: Rp 750.000. Besaran dapat berubah; verifikasi nominal, syarat, dan cara bayar langsung melalui halaman jurnal sebelum melakukan transaksi.';

        $this->assertSame('Biaya publikasi (APC) SMB: Rp 750.000.', Humanizer::cleanAnswer($answer));
    }

    public function test_rewrites_sinta_announcement_as_a_fact(): void
    {
        $answer = 'Pengumuman di situs resmi SMB menyebut akreditasi SINTA 4. Ini merujuk pengumuman jurnal, bukan pengecekan status peringkat real-time pada basis data SINTA; pastikan periode akreditasi jika penting untuk persyaratan institusi.';

        $this->assertSame('SMB sudah terakreditasi SINTA 4.', Humanizer::cleanAnswer($answer));
    }

    public function test_shortens_manuscript_fit_answer(): void
    {
        $answer = 'Artikel yang berpotensi sesuai dengan ESSSH adalah artikel ilmiah atau penelitian sesuai fokus jurnal yang substansinya mencakup Ilmu sosial dan humaniora: sosiologi, antropologi, psikologi. Kesesuaian akhir ditentukan redaksi melalui evaluasi naskah; ruang lingkup saja tidak menjamin diterima.';

        $this->assertSame(
            'Artikel yang cocok untuk ESSSH adalah artikel ilmiah atau penelitian yang membahas Ilmu sosial dan humaniora: sosiologi, antropologi, psikologi.',
            Humanizer::cleanAnswer($answer),
        );
    }

    public function test_shortens_topic_scope_answer(): void
    {
        $answer = 'Bidang psikologi termasuk area yang berhubungan dengan fokus dan scope ESSSH (The Eastasouth Journal of Social Science and Humanities). Tetap periksa kesesuaian metode, tujuan, dan substansi tulisan terhadap panduan jurnal; keputusan akhir di tangan editor.';

        $this->assertSame(
            'Bidang psikologi masuk ke fokus dan scope ESSSH (The Eastasouth Journal of Social Science and Humanities).',
            Humanizer::cleanAnswer($answer),
        );
    }

    public function test_rewrites_review_answer_without_policy_citation(): void
    {
        $answer = 'Kebijakan editorial SMB menjelaskan penilaian naskah oleh reviewer sebelum artikel dinyatakan diterima. Jurnal menggunakan dua reviewer independen dan double-blind review, sesuai kebijakan editorial.';

        $this->assertSame('Setiap naskah SMB dinilai dua reviewer independen dengan double-blind review.', Humanizer::cleanAnswer($answer));
    }

    public function test_rewrites_publishing_schedule_without_site_reference(): void
    {
        $answer = 'Jadwal bulan terbit SMB yang tercantum pada situs resmi adalah Maret, Juli, November. Jurnal menerbitkan tiga edisi per tahun. Bulan terbit terjadwal tidak menjamin ketersediaan slot atau tanggal publikasi artikel tertentu.';

        $this->assertSame('SMB terbit tiga kali setahun: Maret, Juli, November.', Humanizer::cleanAnswer($answer));
    }

    public function test_rewrites_apc_payment_answer(): void
    {
        $answer = 'Kebijakan editorial menyatakan APC dibayarkan untuk artikel yang telah diterima sebelum publikasi. Biaya tercantum: Rp 750.000.';

        $this->assertSame('APC Rp 750.000, dibayar setelah artikel diterima dan sebelum publikasi.', Humanizer::cleanAnswer($answer));
    }

    public function test_shortens_submission_fee_answer(): void
    {
        $answer = 'Halaman resmi biaya publikasi SMB mencantumkan APC Rp 750.000, tetapi biaya pengiriman naskah (submission fee), jika ada, perlu diperiksa dan dikonfirmasi terpisah; jangan menganggap APC sama dengan biaya submit.';

        $this->assertSame('APC SMB Rp 750.000. Tidak ada biaya submit terpisah yang disebutkan.', Humanizer::cleanAnswer($answer));
    }

    public function test_shortens_duration_answer(): void
    {
        $answer = 'Keterangan proses review di portal ESLHR mencantumkan perkiraan peninjauan rata-rata sekitar satu bulan dan publikasi sekitar tiga bulan. Angka ini perkiraan, bukan janji LoA atau tanggal terbit.';

        $this->assertSame('Review di ESLHR biasanya sekitar satu bulan, publikasi sekitar tiga bulan.', Humanizer::cleanAnswer($answer));
    }

    public function test_drops_unverified_number_caveat(): void
    {
        $answer = 'Pedoman ESLHR menyebut pemeriksaan kemiripan/Turnitin, namun ambang persentase maksimum belum dapat dipastikan dari halaman resmi yang diperiksa. Jangan memberikan angka batas tanpa konfirmasi editor.';

        $this->assertSame(
            'ESLHR memakai pemeriksaan kemiripan/Turnitin. Untuk batas persentasenya, sebaiknya tanyakan langsung ke editor.',
            Humanizer::cleanAnswer($answer),
        );
    }

    public function test_keeps_plain_answer_unchanged(): void
    {
        $this->assertSame('Silakan submit melalui website jurnal.', Humanizer::cleanAnswer('Silakan submit melalui website jurnal.'));
    }

    public function test_removes_non_apology_emoji_from_answers(): void
    {
        $this->assertSame(
            'selamat datang Ada yang bisa saya bantu?',
            Humanizer::cleanAnswer('Halo, selamat datang 😊 Ada yang bisa saya bantu? 🎉'),
        );
    }

    public function test_keeps_a_sad_emoji_in_an_apology(): void
    {
        $this->assertSame(
            'Maaf, Kak 😔 saya belum punya informasinya.',
            Humanizer::cleanAnswer('Maaf, Kak 😔 saya belum punya informasinya.'),
        );
    }

    public function test_handles_empty_answer(): void
    {
        $this->assertSame('', Humanizer::cleanAnswer('   '));
    }
}
