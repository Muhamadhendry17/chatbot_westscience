<?php

namespace App\Services\Chatbot;

use App\Models\KnowledgeBase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

final class KnowledgeBaseImporter
{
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

    private function readHeader($handle): array
    {
        $header = fgetcsv($handle);

        if ($header === false || $header === [null]) {
            throw new RuntimeException('CSV tidak memiliki baris header.');
        }

        return array_map(
            fn ($name) => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $name))),
            $header,
        );
    }

    private function combine(array $header, array $line): array
    {
        $cell = function (string $key) use ($header, $line): string {
            $index = array_search($key, $header, true);

            return $index === false ? '' : trim((string) ($line[$index] ?? ''));
        };

        $code = $cell('journal_code');
        $journal = $cell('journal_name');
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
            'publisher' => $cell('publisher'),
            'category' => $category,
            'months' => $cell('bulan_terbit'),
            'verified_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $cell('verified_on')) ? $cell('verified_on') : '',
            'verification_status' => $cell('verification_status'),
            'notes' => $cell('notes'),
        ];
    }
}
