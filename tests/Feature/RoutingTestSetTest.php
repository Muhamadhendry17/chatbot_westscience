<?php

namespace Tests\Feature;

use App\Models\KnowledgeBase;
use App\Services\Chatbot\Humanizer;
use App\Services\Chatbot\JournalDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoutingTestSetTest extends TestCase
{
    use RefreshDatabase;

    public function test_thirty_manual_routing_cases_stay_on_the_expected_journal_field(): void
    {
        $this->seedRoutingTopics();

        $entries = KnowledgeBase::active()->get();
        $directory = app(JournalDirectory::class);

        $cases = [
            ['Pengaruh Ukuran Perusahaan dan Profitabilitas terhadap Pengungkapan Laporan Keberlanjutan', ['SAK', 'ESAF']],
            ['Pengaruh Beban Kerja dan Stres Kerja terhadap Kinerja Perawat Rumah Sakit Swasta', ['SMB', 'ESMB']],
            ['Penerapan Model Discovery Learning untuk Meningkatkan Hasil Belajar Siswa Kelas V', ['SPP', 'ESLE']],
            ['Pertanggungjawaban Pidana terhadap Pelaku Pinjaman Online Ilegal', ['SHH', 'ESLHR']],
            ['Sistem Pakar Diagnosis Kerusakan Laptop Menggunakan Metode Forward Chaining', ['ESISCS']],
            ['Pengaruh Pertumbuhan Ekonomi dan Upah Minimum terhadap Tingkat Pengangguran', ['SEK', 'ESEE']],
            ['Penyuluhan Gizi Seimbang bagi Ibu Balita di Desa Binaan', ['EJECS', 'EJPCS', 'EJIMCS', 'EJINCS']],
            ['Pengaruh Likuiditas dan Leverage terhadap Harga Saham Perusahaan Farmasi di BEI', ['SAK', 'ESAF']],
            ['Analisis Penerapan Akuntansi Aset Tetap pada UMKM Percetakan', ['SAK', 'ESAF']],
            ['Strategi Diversifikasi Produk untuk Meningkatkan Daya Saing UMKM Kerajinan', ['SEK', 'ESEE']],
            ['Pengaruh Kepuasan Pelanggan terhadap Loyalitas pada Perusahaan Manufaktur Elektronik', ['SMB', 'ESMB']],
            ['Pengaruh Tax Avoidance terhadap Nilai Perusahaan Sektor Pertambangan', ['SAK', 'ESAF']],
            ['Peran Kepemimpinan Kepala Sekolah dalam Meningkatkan Disiplin Guru', ['SPP', 'ESLE']],
            ['Pengaruh Literasi Keuangan terhadap Keputusan Investasi Generasi Milenial', ['SAK', 'ESAF', 'SMB', 'ESMB', 'SEK', 'ESEE']],
            ['Perlindungan Hukum bagi Konsumen Pengguna Dompet Digital', ['SHH', 'ESLHR']],
            ['Pengaruh Media Sosial terhadap Minat Beli Konsumen Produk Kecantikan', ['SMB', 'ESMB']],
            ['Rancang Bangun Aplikasi Pencatatan Keuangan UMKM Berbasis Android', ['ESISCS', 'SAK', 'ESAF']],
            ['Dampak Ekonomi Desa Wisata terhadap Pendapatan Masyarakat Sekitar', ['SEK', 'ESEE']],
            ['Analisis Wacana Kritis pada Pemberitaan Pemilu di Media Daring', ['SISH', 'ESSSH']],
            ['The Effect of Audit Quality on Earnings Management in Indonesian Listed Companies', ['SAK', 'ESAF']],
            ['The Impact of Employer Branding on Employee Retention in Startups', ['SMB', 'ESMB']],
            ['Inflation Targeting and Exchange Rate Volatility in Emerging Markets', ['SEK', 'ESEE']],
            ['Deep Learning for Early Detection of Plant Diseases', ['ESISCS']],
            ['Pengaruh Zakat terhadap Pengentasan Kemiskinan', ['SAK', 'ESAF', 'SEK', 'ESEE']],
            ['Hubungan Self-Efficacy dengan Kecemasan Menghadapi Ujian pada Siswa SMA', ['SISH', 'ESSSH']],
        ];

        foreach ($cases as [$title, $expectedCodes]) {
            $entry = $directory->routingEntry($entries, $title);

            $this->assertNotNull($entry, 'Tidak ada rute untuk: '.$title);

            $answer = Humanizer::cleanAnswer($entry->answer);
            $matched = array_values(array_filter(
                $expectedCodes,
                fn (string $code): bool => preg_match('/\b'.preg_quote($code, '/').'\b/u', $answer) === 1,
            ));

            $this->assertNotEmpty($matched, $title.' -> '.$entry->source_id.': '.$answer);
        }

        foreach ([
            'Pengaruh Terapi Musik terhadap Tingkat Kecemasan Pasien Pra-Operasi',
            'Analisis Kuat Tekan Beton dengan Campuran Abu Sekam Padi',
            'Pengaruh Pemberian Pupuk Kompos terhadap Produksi Padi Sawah',
        ] as $title) {
            $entry = $directory->routingEntry($entries, $title);

            $this->assertNotNull($entry, 'Tidak ada rute untuk: '.$title);
            $this->assertStringContainsString('belum ada jurnal', Humanizer::cleanAnswer($entry->answer), $title);
        }
    }

    public function test_human_written_research_questions_route_to_expected_fields(): void
    {
        $this->seedRoutingTopics();

        $entries = KnowledgeBase::active()->get();
        $directory = app(JournalDirectory::class);

        $cases = [
            ['saya nulis tentang beban kerja dan stres perawat di rumah sakit swasta, tapi ini bukan penelitian klinis. jurnalnya apa?', ['SMB', 'ESMB']],
            ['model discovery learning untuk hasil belajar siswa kelas 5, masuk jurnal mana?', ['SPP', 'ESLE']],
            ['likuiditas dan leverage terhadap harga saham farmasi di BEI', ['SAK', 'ESAF']],
            ['kepuasan pelanggan terhadap loyalitas di perusahaan manufaktur elektronik', ['SMB', 'ESMB']],
            ['tax avoidance terhadap nilai perusahaan tambang', ['SAK', 'ESAF']],
            ['pengaruh zakat terhadap pengentasan kemiskinan', ['SEK', 'ESEE']],
            ['literasi keuangan terhadap keputusan investasi milenial', ['SAK', 'ESAF', 'SMB', 'ESMB', 'SEK', 'ESEE']],
            ['media sosial terhadap minat beli produk kecantikan', ['SMB', 'ESMB']],
            ['hubungan self efficacy dengan kecemasan ujian siswa SMA', ['SISH', 'ESSSH']],
        ];

        foreach ($cases as [$title, $expectedCodes]) {
            $entry = $directory->routingEntry($entries, $title);

            $this->assertNotNull($entry, 'Tidak ada rute untuk: '.$title);

            $answer = Humanizer::cleanAnswer($entry->answer);
            $matched = array_values(array_filter(
                $expectedCodes,
                fn (string $code): bool => preg_match('/\b'.preg_quote($code, '/').'\b/u', $answer) === 1,
            ));

            $this->assertNotEmpty($matched, $title.' -> '.$entry->source_id.': '.$answer);
        }

        $entry = $directory->routingEntry($entries, 'kuat tekan beton dengan campuran abu sekam padi');

        $this->assertNotNull($entry);
        $this->assertStringContainsString('belum ada jurnal', Humanizer::cleanAnswer($entry->answer));
    }

    public function test_digital_technology_titles_route_to_information_systems_journal(): void
    {
        $this->seedRoutingTopics();

        $entries = KnowledgeBase::active()->get();
        $directory = app(JournalDirectory::class);

        $titles = [
            'Pengaruh Perkembangan Teknologi Digital terhadap Kehidupan Masyarakat',
            'Keamanan Data Pribadi di Tengah Pesatnya Perkembangan Teknologi',
            'Masa Depan Dunia Digital: Inovasi Teknologi yang Mengubah Kehidupan',
            '3. Teknologi Blockchain dan Masa Depan Transaksi Digital',
            'Pemanfaatan Artificial Intelligence dalam Meningkatkan Produktivitas dan Efisiensi di Era Digital',
        ];

        foreach ($titles as $title) {
            $this->assertTrue($directory->isRoutingCandidate($title), $title);

            $entry = $directory->routingEntry($entries, $title);

            $this->assertNotNull($entry, $title);
            $this->assertStringContainsString('ESISCS', Humanizer::cleanAnswer($entry->answer), $title);
        }
    }

    public function test_ai_title_with_audit_context_routes_to_accounting(): void
    {
        $this->seedRoutingTopics();

        $entry = app(JournalDirectory::class)->routingEntry(
            KnowledgeBase::active()->get(),
            'Pengaruh Kecerdasan Buatan terhadap Kinerja Audit Internal',
        );

        $this->assertNotNull($entry);
        $this->assertMatchesRegularExpression('/\b(?:SAK|ESAF)\b/u', Humanizer::cleanAnswer($entry->answer));
    }

    public function test_broad_publish_question_is_not_treated_as_a_research_title(): void
    {
        $this->assertFalse(app(JournalDirectory::class)->isRoutingCandidate('saya mau publish jurnal'));
    }

    private function seedRoutingTopics(): void
    {
        $path = base_path('exports/eastasouth_kb_tambahan_routing_v1.csv');
        $handle = fopen($path, 'r');
        $header = fgetcsv($handle);
        $header = array_map(fn ($name) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $name))), $header);
        $rows = [];

        while (($line = fgetcsv($handle)) !== false) {
            $row = array_combine($header, $line);

            if (($row['category'] ?? '') !== 'routing_topik') {
                continue;
            }

            $rows[] = [
                'source_id' => $row['id'],
                'title' => mb_substr($row['question'], 0, 147),
                'question' => $row['question'],
                'keywords' => $row['keywords'],
                'answer' => $row['answer'],
                'link' => $row['source_url'] !== '' ? $row['source_url'] : null,
                'journal_code' => $row['journal_code'],
                'journal_name' => $row['journal_name'],
                'portal' => $row['portal'],
                'category' => $row['category'],
                'months' => $row['bulan_terbit'],
                'publisher' => $row['publisher'],
                'verification_status' => $row['verification_status'],
                'verified_on' => $row['verified_on'] !== '' ? $row['verified_on'] : null,
                'notes' => $row['notes'],
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        fclose($handle);

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('knowledge_bases')->insert($chunk);
        }
    }
}
