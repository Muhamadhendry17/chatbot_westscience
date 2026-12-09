<?php

namespace App\Services\Chatbot;

use App\Models\KnowledgeBase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class KnowledgeBaseImporter
{
    private const JOURNAL_CODE_BY_NAME = [
        'jakws' => 'JAKWS',
        'jurnal akuntansi dan keuangan west science' => 'JAKWS',
        'jekws' => 'JEKWS',
        'jurnal ekonomi dan kewirausahaan west science' => 'JEKWS',
        'jurnal multidisiplin west science' => 'JMWS',
        'jmws' => 'JMWS',
        'west science interdisciplinary studies' => 'WSIS',
        'wsis' => 'WSIS',
        'west science social and humanities studies' => 'WSSHS',
        'wsshs' => 'WSSHS',
        'west science journal economic and entrepreneurship' => 'WSJEE',
        'wsjee' => 'WSJEE',
        'wsee' => 'WSEE',
        'west science accounting and finance' => 'WSAF',
        'wsaf' => 'WSAF',
        'west science information system and technology' => 'WSIST',
        'wsist' => 'WSIST',
        'west science agro' => 'WSA',
        'wsa' => 'WSA',
        'sustainable development insights' => 'SDI',
        'sdi' => 'SDI',
        'jurnal hukum dan ham wara sains' => 'JHHWS',
        'jhhws' => 'JHHWS',
        'west science business and management' => 'WSBM',
        'wsbm' => 'WSBM',
        'jurnal pengabdian west science' => 'JPWS',
        'jpws' => 'JPWS',
        'jurnal pendidikan west science' => 'JPDWS',
        'jpdws' => 'JPDWS',
        'jurnal psikologi dan konseling west science' => 'JPKWS',
        'jpkws' => 'JPKWS',
        'jurnal geosains west science' => 'JGWS',
        'jgws' => 'JGWS',
        'west science islamic studies' => 'WSISS',
        'wsiss' => 'WSISS',
        'west science law and human rights' => 'WSLHR',
        'wslhr' => 'WSLHR',
        'west science nature and technology' => 'WSNT',
        'wsnt' => 'WSNT',
        'jurnal bisnis dan manajemen west science' => 'JBMWS',
        'jbmws' => 'JBMWS',
    ];

    private const JOURNAL_NAME_BY_CODE = [
        'JAKWS' => 'Jurnal Akuntansi dan Keuangan West Science',
        'JEKWS' => 'Jurnal Ekonomi dan Kewirausahaan West Science',
        'JMWS' => 'Jurnal Multidisiplin West Science',
        'WSIS' => 'West Science Interdisciplinary Studies',
        'WSSHS' => 'West Science Social and Humanities Studies',
        'WSJEE' => 'West Science Journal Economic and Entrepreneurship',
        'WSEE' => 'West Science Journal Economic and Entrepreneurship',
        'WSAF' => 'West Science Accounting and Finance',
        'WSIST' => 'West Science Information System and Technology',
        'WSA' => 'West Science Agro',
        'SDI' => 'Sustainable Development Insights',
        'JHHWS' => 'Jurnal Hukum dan HAM Wara Sains',
        'WSBM' => 'West Science Business and Management',
        'JPWS' => 'Jurnal Pengabdian West Science',
        'JPDWS' => 'Jurnal Pendidikan West Science',
        'JPKWS' => 'Jurnal Psikologi dan Konseling West Science',
        'JGWS' => 'Jurnal Geosains West Science',
        'WSISS' => 'West Science Islamic Studies',
        'WSLHR' => 'West Science Law and Human Rights',
        'WSNT' => 'West Science Nature and Technology',
        'JBMWS' => 'Jurnal Bisnis dan Manajemen West Science',
    ];

    private const CATEGORY_HINTS = [
        'profil' => 'profil jurnal, tentang jurnal',
        'nama_jurnal' => 'nama lengkap jurnal, singkatan jurnal',
        'link' => 'link jurnal, situs resmi, website jurnal',
        'fokus_scope' => 'fokus jurnal, scope jurnal, ruang lingkup, bidang jurnal',
        'kesesuaian_naskah' => 'kesesuaian artikel, artikel seperti apa yang cocok',
        'topik_scope' => 'topik artikel, bidang artikel',
        'jenis_artikel' => 'jenis naskah, jenis artikel',
        'frekuensi' => 'jadwal terbit, kapan terbit, frekuensi terbit',
        'jumlah_terbit' => 'berapa kali terbit, jumlah terbitan',
        'eissn' => 'e issn, issn online, nomor issn',
        'pissn' => 'p issn, issn cetak, nomor issn',
        'apc' => 'biaya publikasi, apc, tarif publikasi, biaya terbit',
        'biaya_pembayaran' => 'kapan bayar, pembayaran apc, cara bayar',
        'biaya_submission' => 'biaya submit, gratis submit, biaya pengiriman naskah',
        'sinta' => 'akreditasi, sinta, peringkat jurnal',
        'status_jurnal' => 'level jurnal, jurnal nasional, jurnal internasional, status nasional, status internasional, indeks sinta, akreditasi',
        'bahasa' => 'bahasa naskah, bahasa artikel',
        'submission' => 'cara submit, kirim artikel, unggah naskah, pengiriman naskah',
        'akun_ojs' => 'akun ojs, daftar akun, login ojs',
        'format_naskah' => 'format naskah, format file, template, docx',
        'referensi' => 'gaya sitasi, referensi, daftar pustaka',
        'abstrak' => 'abstrak, kata kunci',
        'batas_naskah' => 'batas panjang naskah, jumlah karakter',
        'review' => 'peer review, review naskah, double blind',
        'lama_review' => 'lama review, durasi review, berapa lama review',
        'similarity' => 'turnitin, similarity, plagiarisme, kemiripan',
        'pedoman' => 'pedoman penulis, author guidelines, syarat naskah',
        'lisensi' => 'lisensi, hak cipta, copyright',
        'template' => 'template, format penulisan',
        'open_access' => 'open access, akses terbuka',
        'editorial' => 'kebijakan editorial, proses editorial',
        'arsip' => 'arsip, volume, nomor terbit',
        'status_submission' => 'status naskah, cek status submission',
        'kontak' => 'kontak, hubungi editor, email jurnal',
        'masa_berlaku' => 'info terbaru, perubahan informasi',
        'daftar_jurnal' => 'daftar jurnal, jumlah jurnal',
        'portal' => 'daftar portal, portal ojs, website portal',
        'publisher' => 'penerbit, publisher',
        'pemilihan_jurnal' => 'pilih jurnal, jurnal penelitian dan pengabdian',
        'pengertian_jurnal' => 'apa itu jurnal, jurnal itu apa, pengertian jurnal ilmiah, arti jurnal',
        'waktu_terbit' => 'jaminan lolos, letter of acceptance, loa, terbit cepat, publikasi cepat, jaminan publikasi',
        'tanggal_publikasi' => 'backdate, tanggal mundur',
        'catatan_verifikasi' => 'perbedaan informasi, catatan verifikasi',
        'sumber' => 'sumber informasi',
    ];

    public function import(string $path, bool $fresh = false): int
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new InvalidArgumentException("File CSV tidak ditemukan atau tidak bisa dibaca: {$path}");
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Gagal membuka file CSV: {$path}");
        }

        try {
            $header = $this->readHeader($handle);
            $rows = [];

            while (($line = fgetcsv($handle)) !== false) {
                if ($line === [null] || count($line) < 2) {
                    continue;
                }

                $row = $this->combine($header, $line);

                if ($row['question'] === '' || $row['answer'] === '') {
                    continue;
                }

                $rows[] = $row;
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            return 0;
        }

        DB::transaction(function () use ($rows, $fresh): void {
            if ($fresh) {
                KnowledgeBase::query()->delete();
            }

            foreach ($rows as $row) {
                $attributes = [
                    'question' => $row['question'],
                    'title' => Str::limit($row['question'], 147),
                    'knowledge_scope' => $row['knowledge_scope'],
                    'journal_code' => $row['journal_code'],
                    'journal_name' => $row['journal_name'],
                    'portal' => $row['portal'],
                    'category' => $row['category'],
                    'months' => $row['months'],
                    'keywords' => $row['keywords'],
                    'answer' => $row['answer'],
                    'link' => $row['link'] !== '' ? $row['link'] : null,
                    'publisher' => $row['publisher'] !== '' ? $row['publisher'] : null,
                    'verification_status' => $row['verification_status'] !== '' ? mb_substr($row['verification_status'], 0, 40) : null,
                    'verified_on' => $row['verified_on'] !== '' ? $row['verified_on'] : null,
                    'notes' => $row['notes'] !== '' ? $row['notes'] : null,
                    'is_active' => true,
                ];

                $key = $row['source_id'] !== '' ? ['source_id' => $row['source_id']] : ['question' => $row['question']];

                KnowledgeBase::updateOrCreate($key, $attributes + ['source_id' => $row['source_id'] !== '' ? $row['source_id'] : null]);
            }
        });

        return count($rows);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function resolveKnowledgeScope(
        string $scope,
        string $institution,
        string $organization,
        string $journal,
        string $code,
        string $portal,
        string $publisher,
    ): string {
        $value = mb_strtolower(trim($scope.' '.$institution.' '.$organization.' '.$journal.' '.$portal.' '.$publisher), 'UTF-8');

        if (str_contains($value, 'west science')
            || str_contains($value, 'westscience')) {
            return InstitutionRouter::WESTSCIENCE;
        }

        return InstitutionRouter::EAST_SANSKARA;
    }

    private function normalizeJournal(string $code, string $journal): array
    {
        $code = trim($code);
        $journal = trim($journal);
        $lookup = mb_strtolower($journal, 'UTF-8');

        if (($code === '' || mb_strtoupper($code, 'UTF-8') === 'ALL')
            && isset(self::JOURNAL_CODE_BY_NAME[$lookup])) {
            $code = self::JOURNAL_CODE_BY_NAME[$lookup];
        }

        $upper = mb_strtoupper($code, 'UTF-8');

        if (isset(self::JOURNAL_NAME_BY_CODE[$upper])
            && ($journal === '' || mb_strtoupper($journal, 'UTF-8') === $upper)) {
            $journal = self::JOURNAL_NAME_BY_CODE[$upper];
        }

        return [$code, $journal];
    }

    private function readHeader($handle): array
    {
        $header = fgetcsv($handle);

        if ($header === false || $header === [null]) {
            throw new RuntimeException('CSV tidak memiliki baris header.');
        }

        $header = array_map(
            fn ($name) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $name))),
            $header,
        );
        $missing = array_diff(['question', 'answer'], $header);

        if ($missing !== []) {
            throw new InvalidArgumentException('CSV wajib memiliki kolom: '.implode(', ', $missing));
        }

        return $header;
    }

    private function combine(array $header, array $line): array
    {
        $cell = function (string $key) use ($header, $line): string {
            $index = array_search($key, $header, true);

            return $index === false ? '' : trim((string) ($line[$index] ?? ''));
        };

        [$code, $journal] = $this->normalizeJournal($cell('journal_code'), $cell('journal_name'));
        $category = $cell('category');
        $categoryHint = self::CATEGORY_HINTS[$category] ?? '';

        $hints = [];
        foreach (array_filter(array_map('trim', explode(',', $categoryHint))) as $hint) {
            $hints[] = $code !== 'ALL' ? $code.' '.$hint : $hint;
        }

        $keywords = array_filter([
            $code !== 'ALL' ? $code : '',

            $code !== 'ALL' ? $code.' '.str_replace('_', ' ', $category) : '',
            $journal !== 'Eastasouth Institute' ? $journal : '',
            $category,
            implode(', ', $hints),
            str_replace(';', ',', $cell('keywords')),
        ], fn (string $part): bool => $part !== '');

        return [
            'source_id' => $cell('id'),
            'question' => $cell('question'),
            'answer' => $cell('answer'),
            'keywords' => implode(', ', array_unique($keywords)),
            'link' => $cell('source_url'),
            'journal_code' => $code,
            'journal_name' => $journal,
            'portal' => $cell('portal'),
            'knowledge_scope' => $this->resolveKnowledgeScope(
                $cell('knowledge_scope'),
                $cell('institution'),
                $cell('lembaga'),
                $journal,
                $code,
                $cell('portal'),
                $cell('publisher'),
            ),
            'publisher' => $cell('publisher'),
            'category' => $category,
            'months' => $cell('bulan_terbit'),
            'verified_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $cell('verified_on')) ? $cell('verified_on') : '',
            'verification_status' => $cell('verification_status'),
            'notes' => $cell('notes'),
        ];
    }
}
