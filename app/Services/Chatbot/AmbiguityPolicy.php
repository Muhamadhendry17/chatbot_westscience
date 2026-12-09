<?php

namespace App\Services\Chatbot;

final class AmbiguityPolicy
{
    private const JOURNAL_CODES = [
        'jakws', 'jekws', 'jmws', 'wsis', 'wsshs', 'wsjee', 'wsbm', 'jpws',
        'jpdws', 'jpkws', 'jgws', 'wsiss', 'wslhr', 'wsnt', 'jbmws', 'wsee',
    ];

    private const JOURNAL_NAMES = [
        'multidisiplin', 'interdisciplinary', 'social and humanities',
        'business and management', 'pengabdian', 'pendidikan', 'psikologi',
        'konseling', 'geosains', 'islamic studies', 'law and human rights',
        'nature and technology', 'bisnis dan manajemen',
    ];

    public function kind(string $message): ?string
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/\b(?:harga|biaya|tarif|apc|bayar|pembayaran|fasttrack|fast track)\b/u', $text)) {
            return 'harga';
        }

        if (preg_match('/\b(?:terbit|jadwal|kapan|bulan|edisi|kuota|slot|publish)\b/u', $text)) {
            return 'jadwal';
        }

        return null;
    }

    public function mentionsJournal(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        foreach (self::JOURNAL_CODES as $code) {
            if (preg_match('/\b'.preg_quote($code, '/').'\b/u', $text)) {
                return true;
            }
        }

        foreach (self::JOURNAL_NAMES as $name) {
            if (str_contains($text, $name)) {
                return true;
            }
        }

        return false;
    }

    public function clarifyReply(string $kind): string
    {
        return $kind === 'jadwal'
            ? 'Jadwal terbit bisa beda tiap jurnal, kak. Jurnal mana yang dimaksud? Nanti aku cek jadwalnya.'
            : 'Biaya bisa beda tiap jurnal, kak. Jurnal mana yang dimaksud? Nanti aku kirim nominal yang tepat.';
    }
}
