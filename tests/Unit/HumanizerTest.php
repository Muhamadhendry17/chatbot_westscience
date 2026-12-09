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

    public function test_removes_emoji_even_in_an_apology(): void
    {
        $this->assertSame(
            'Maaf, Kak saya belum punya informasinya.',
            Humanizer::cleanAnswer('Maaf, Kak 😔 saya belum punya informasinya.'),
        );
    }

    public function test_handles_empty_answer(): void
    {
        $this->assertSame('', Humanizer::cleanAnswer('   '));
    }

    public function test_splits_a_long_non_list_answer_into_separate_messages(): void
    {
        $answer = 'Artikel yang cocok untuk EJPCS: artikel pengabdian ke masyarakat. Cakupannya kesehatan, sosial, kewirausahaan, teknologi, dan pendidikan.';

        $this->assertSame([
            'Artikel yang cocok untuk EJPCS: artikel pengabdian ke masyarakat.',
            'Cakupannya kesehatan, sosial, kewirausahaan, teknologi, dan pendidikan.',
        ], Humanizer::parts($answer));
    }

    public function test_splits_schedule_and_price_paragraphs_into_separate_messages(): void
    {
        $schedule = 'Jadwal terbit jurnal JPKWS tersedia setiap bulan.';
        $price = 'APC reguler JPKWS adalah Rp 350.000.';

        $this->assertSame([$schedule, $price], Humanizer::parts($schedule."\n\n".$price));
    }

    public function test_keeps_journal_lists_in_one_message(): void
    {
        $answer = "Ini daftarnya:\n• SMB — Sanskara Manajemen dan Bisnis\n• ESMB — The Eastasouth Management and Business";

        $this->assertSame([$answer], Humanizer::parts($answer));
    }

    public function test_splits_language_question_into_a_separate_message(): void
    {
        $answer = 'Untuk judul itu, ESISCS paling pas, Kak, karena fokusnya sistem informasi. Bahasa naskahnya Indonesia atau Inggris? Kalau mau, aku bisa bantu cek jurnal lain.';

        $this->assertSame([
            'Untuk judul itu, ESISCS paling pas, Kak, karena fokusnya sistem informasi.',
            'Bahasa naskahnya Indonesia atau Inggris? Kalau mau, aku bisa bantu cek jurnal lain.',
        ], Humanizer::parts($answer));
    }

    public function test_keeps_a_short_journal_list_with_language_question_in_two_messages(): void
    {
        $answer = "Untuk bidang itu, ada 2 jurnal yang paling relevan, kak:\n\n"
            ."• ESAF — The Es Accounting and Finance (terbit: Maret, Juli, November)\n"
            ."• SAK — Sanskara Akuntansi dan Keuangan (terbit: Januari, Mei, September)\n\n"
            .'Bahasa naskahnya Indonesia atau Inggris? Kalau kamu kirim judul, aku bisa bantu cek.';

        $parts = Humanizer::parts($answer);

        $this->assertCount(2, $parts);
        $this->assertStringContainsString('ESAF', $parts[0]);
        $this->assertStringContainsString('SAK', $parts[0]);
        $this->assertStringStartsWith('Bahasa naskahnya', $parts[1]);
        $this->assertStringNotContainsString('Bahasa naskahnya', $parts[0]);
    }

    public function test_does_not_split_a_comparison_inside_a_journal_block(): void
    {
        $answer = "Ini perbandingan singkatnya, kak:\n\n"
            ."*SAK* — Sanskara Akuntansi dan Keuangan\n"
            ."Bahasa: belum tercatat\n"
            ."APC: Rp 750.000\n\n"
            ."*SEK* — Sanskara Ekonomi dan Kewirausahaan\n"
            ."Bahasa: Indonesia\n"
            ."APC: Rp 750.000\n\n"
            .'Mau aku bantu pilih salah satu sesuai bidang naskahnya?';

        $parts = Humanizer::parts($answer);

        $this->assertLessThanOrEqual(3, count($parts));

        foreach ($parts as $part) {
            if (str_contains($part, '*SAK*')) {
                $this->assertStringContainsString('Bahasa: belum tercatat', $part);
                $this->assertStringContainsString('APC: Rp 750.000', $part);
            }

            if (str_contains($part, '*SEK*')) {
                $this->assertStringContainsString('Bahasa: Indonesia', $part);
                $this->assertStringContainsString('APC: Rp 750.000', $part);
            }
        }
    }

    public function test_humanizes_pengabdian_comparison_without_a_robotic_saya_prefix(): void
    {
        $answer = 'Keempat jurnal pengabdian (EJECS, EJPCS, EJIMCS, EJINCS) berada di portal Eastasouth Journals of Community Service dan scope-nya sama: pengabdian kepada masyarakat di bidang kesehatan, sosial, kewirausahaan, teknologi, dan pendidikan; EJINCS menekankan pengabdian melalui inovasi. Perbedaannya ada di jadwal terbit dan APC. Menurut data saya: EJECS terbit April, Agustus, Desember (APC Rp 250.000); EJPCS Januari, Mei, September (Rp 350.000); EJIMCS Maret, Juli, November (Rp 350.000); EJINCS Februari, Juni, Oktober (Rp 500.000). Biaya dan jadwal bisa berubah, jadi verifikasi lagi di halaman jurnal sebelum membayar. Bahasa naskah belum tertulis tegas, jadi saya konfirmasi ke pengelola. Yang dilihat adalah topik atau variabel utama naskah, bukan objek atau lokasi penelitiannya.';

        $clean = Humanizer::cleanAnswer($answer);

        $this->assertStringNotContainsString('saya:', $clean);
        $this->assertStringContainsString('Cakupannya sama:', $clean);
        $this->assertStringContainsString('ini rinciannya:', $clean);
        $this->assertStringContainsString('cek lagi di halaman jurnal sebelum bayar', $clean);
        $this->assertStringContainsString('aku belum bisa memastikan', $clean);
        $this->assertStringContainsString('Yang jadi patokan', $clean);

        $parts = Humanizer::parts($clean);

        $this->assertCount(3, $parts);
        $this->assertStringNotContainsString('saya:', $parts[1]);
    }

    public function test_splits_a_numbered_guide_into_one_message_per_number(): void
    {
        $answer = 'Urutan kerja: (1) cari variabel utama; (2) cocokkan bidang; (3) tentukan pasangan jurnal; (4) beri rekomendasi; (5) tanyakan data yang belum ada; (6) konfirmasi ke pengelola.';

        $parts = Humanizer::parts($answer);

        $this->assertCount(6, $parts);
        $this->assertStringStartsWith('Urutan kerja:', $parts[0]);
        $this->assertStringContainsString("\n\n1. cari variabel utama.", $parts[0]);
        $this->assertStringStartsWith('2. cocokkan bidang.', $parts[1]);
        $this->assertStringStartsWith('6. konfirmasi ke pengelola.', $parts[5]);
        $this->assertStringNotContainsString('(1)', $parts[0]);

        foreach ($parts as $part) {
            $this->assertStringEndsWith('.', $part);
        }
    }

    public function test_splits_a_long_bullet_list_into_at_most_three_messages(): void
    {
        $answer = "Ini daftarnya:\n"
            ."• ESMB — The Eastasouth Management and Business (terbit: Januari, Mei, September)\n"
            ."• ESISCS — The Eastasouth Journal of Information System and Computer Science (terbit: April, Agustus, Desember)\n"
            ."• ESSSH — The Eastasouth Journal of Social Science and Humanities (terbit: Februari, Juni, Oktober)\n"
            ."• EJECS — Eastasouth Journal of Effective Community Services (terbit: April, Agustus, Desember)\n"
            ."• EJIMCS — Eastasouth Journal of Impactive Community Services (terbit: Maret, Juli, November)\n"
            ."• EJPCS — Eastasouth Journal of Positive Community Services (terbit: Januari, Mei, September)\n"
            ."• ESLE — The Eastasouth Journal of Learning and Educations (terbit: Maret, Juli, November)\n"
            ."• SMB — Sanskara Manajemen dan Bisnis (terbit: Maret, Juli, November)\n"
            .'• SPP — Sanskara Pendidikan dan Pengajaran (terbit: Januari, Mei, September)';

        $parts = Humanizer::parts($answer);

        $this->assertGreaterThan(1, count($parts));
        $this->assertLessThanOrEqual(3, count($parts));
        $this->assertStringContainsString('ESMB', $parts[0]);
        $this->assertStringContainsString('SPP', $parts[array_key_last($parts)]);
    }
}
