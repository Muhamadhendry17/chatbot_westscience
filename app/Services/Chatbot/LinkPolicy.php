<?php

namespace App\Services\Chatbot;

final class LinkPolicy
{
    private const LINK_CATEGORIES = ['link', 'pedoman', 'template', 'arsip', 'editorial'];

    private const OFFER_CATEGORIES = [
        'submission', 'pedoman', 'template', 'arsip', 'editorial',
        'akun_ojs', 'status_submission', 'link',
    ];

    private const TITLE_WORDS = [
        'implementasi', 'analisis', 'pengaruh', 'perancangan', 'pengembangan',
        'studi', 'evaluasi', 'sistem', 'aplikasi', 'berbasis', 'metode', 'model',
        'clustering', 'clistering', 'deteksi', 'prediksi', 'optimasi', 'rancang',
    ];

    public static function isRequest(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        if ($text === '') {
            return false;
        }

        if (preg_match('/\b(?:link(?:nya)?|tautan|url|website|situs|portal(?:nya)?|alamat web|minta alamat(?:nya)?)\b/u', $text)) {
            return true;
        }

        if (preg_match('/\b(?:pedoman|panduan|guideline|template|arsip|editorial)\b/u', $text)) {
            return true;
        }

        if (preg_match('/\b(?:di mana|dimana|dmn)\b/u', $text)) {
            return true;
        }

        $tokens = TextNormalizer::tokens($message);

        if (in_array('mana', $tokens, true)
            && ! preg_match('/\b(?:cocok|pilih|bagus|terbaik|relevan)\b/u', $text)) {
            return true;
        }

        // "web" alone is ambiguous: an article title can contain "berbasis web".
        if (in_array('web', $tokens, true)) {
            return count($tokens) <= 4 && ! self::looksLikeTitle($text);
        }

        return false;
    }

    public static function isAffirmation(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match(
            '/^(?:iya|ya|boleh|mau|kirim|ok|oke|okey|yes|yup|sip|siap|silakan|tolong)(?:\s+(?:kak|ya|dong|sih))?$/u',
            $text,
        );
    }

    public static function offersLink(string $botReply): bool
    {
        return (bool) preg_match(
            '/(?:mau saya (?:kirim|bagikan) link|kalau perlu link|bilang aja[^.!?]{0,20}link|kirim linknya)/iu',
            $botReply,
        );
    }

    public static function isPortalRequest(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\b(?:portal(?:nya)?|semua jurnal|link semua|ketiga portal)\b/u', $text);
    }

    public static function requestedCategory(string $message): ?string
    {
        $text = TextNormalizer::normalize($message);

        return match (true) {
            (bool) preg_match('/\b(?:template)\b/u', $text) => 'template',
            (bool) preg_match('/\b(?:pedoman|panduan|guideline|author guidelines)\b/u', $text) => 'pedoman',
            (bool) preg_match('/\b(?:arsip|archive)\b/u', $text) => 'arsip',
            (bool) preg_match('/\b(?:editorial|review process|proses review)\b/u', $text) => 'editorial',
            (bool) preg_match('/\b(?:submission|submit|kirim naskah)\b/u', $text) => 'submission',
            default => null,
        };
    }

    public static function needsLinkOffer(?string $category): bool
    {
        return in_array((string) $category, self::OFFER_CATEGORIES, true);
    }

    public static function isLinkCategory(?string $category): bool
    {
        return in_array((string) $category, self::LINK_CATEGORIES, true);
    }

    public static function offer(?string $seed = null): string
    {
        $offers = [
            'Mau saya kirim linknya, Kak?',
            'Kalau perlu linknya, bilang aja ya.',
            'Mau saya bagikan link halamannya?',
        ];

        return $offers[abs(crc32((string) ($seed ?? 'link'))) % count($offers)];
    }

    public static function intro(?string $category, ?string $code): string
    {
        $code = trim((string) $code);

        if ($code === '' || $code === 'ALL') {
            return 'Ini linknya, Kak:';
        }

        return match ($category) {
            'template' => 'Ini link template '.$code.', Kak:',
            'pedoman' => 'Ini link Author Guidelines '.$code.', Kak:',
            'arsip' => 'Ini link arsip '.$code.', Kak:',
            'editorial' => 'Ini link proses editorial '.$code.', Kak:',
            'submission', 'akun_ojs' => 'Ini link halaman submission '.$code.', Kak:',
            'status_submission' => 'Ini link cek status '.$code.', Kak:',
            default => 'Ini link jurnal '.$code.', Kak:',
        };
    }

    public static function stripUrls(string $text, ?string $code = null, ?string $name = null): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $code = trim((string) $code);
        $journalLabel = $code !== '' && $code !== 'ALL' ? 'halaman jurnal '.$code : 'halaman jurnal';

        $patterns = [
            ['~Halaman Author Guidelines\s+([A-Z0-9]+):\s*https?://\S+\.?~iu', 'Author Guidelines $1 ada di halaman jurnalnya.'],
            ['~Author Guidelines\s+([A-Z0-9]+):\s*https?://\S+\.?~iu', 'Author Guidelines $1 ada di halaman jurnalnya.'],
            ['~Situs resmi(?:\s+[^:.\n]{0,80})?:\s*https?://\S+\.?~iu', ''],
            ['~Portal penerbitnya adalah\s+https?://\S+\.?~iu', ''],
            ['~Kebijakan editorial dan review\s+([A-Z0-9]+):\s*https?://\S+\.?~iu', 'Kebijakan editorial dan review $1 ada di halaman proses editorial jurnalnya.'],
            ['~Kebijakan proses editorial dan/atau review\s+([A-Z0-9]+)\s+tersedia pada\s+https?://\S+\.?~iu', 'Kebijakan editorial dan review $1 ada di halaman proses editorial jurnalnya.'],
            ['~Buka\s+https?://\S+?\s*,~iu', 'Buka '.$journalLabel.','],
            ['~gunakan formulir submission OJS melalui\s+https?://\S+~iu', 'kirim naskah lewat formulir OJS.'],
            ['~submit lewat\s+https?://\S+~iu', 'submit lewat formulir OJS.'],
            ['~sistem OJS di\s+https?://\S+~iu', 'sistem OJS'],
            ['~diproses melalui\s+https?://[^\s;]+\s*;~iu', 'diproses lewat OJS; '],
            ['~dapat dilihat di\s+https?://\S+~iu', 'bisa dilihat di halaman arsip jurnalnya'],
            ['~bisa dilihat di\s+https?://\S+~iu', 'bisa dilihat di halaman arsip jurnalnya'],
            ['~berdasarkan kebijakan\s+https?://\S+~iu', 'berdasarkan kebijakan jurnalnya'],
            ['~tersedia pada\s+https?://\S+~iu', 'tersedia di halaman jurnalnya'],
            ['~tersedia di\s+https?://\S+~iu', 'tersedia di halaman jurnalnya'],
            ['~diproses melalui\s+https?://\S+~iu', 'diproses lewat OJS'],
            ['~melalui\s+https?://\S+~iu', 'lewat halaman jurnalnya'],
            ['~pada\s+https?://\S+~iu', 'di halaman jurnalnya'],
            ['~di\s+https?://\S+~iu', 'di halaman jurnalnya'],
        ];

        $text = preg_replace('/\(\s*https?:\/\/[^)]+\)/iu', '', $text) ?? $text;

        foreach ($patterns as [$pattern, $replacement]) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        $text = preg_replace('~https?://[^\s.,;:!?)]+~iu', '', $text) ?? $text;

        $text = preg_replace('/\b(?:di|pada|melalui|lewat|dari|ke)\s*([.,;!?])/iu', '$1', $text) ?? $text;
        $text = preg_replace('/\b(?:Buka|Kunjungi|Akses|Lihat)\s*([.,;!?])/iu', '$1', $text) ?? $text;
        $text = preg_replace('/\b(?:dan|atau|serta)\s*([.!?])/iu', '$1', $text) ?? $text;
        $text = preg_replace('/\b(?:Situs resmi|Link|Tautan|URL|Website|Portal)\s*:\s*(?=[.!?]|$)/iu', '', $text) ?? $text;
        $text = preg_replace('/\s+([,.;:!?])/u', '$1', $text) ?? $text;
        $text = preg_replace('/:\s*([.!?])/u', '$1', $text) ?? $text;
        $text = preg_replace('/\s*[,;]\s*([.!?])/u', '$1', $text) ?? $text;
        $text = preg_replace('/\.\s*\./u', '.', $text) ?? $text;
        $text = preg_replace('/[ \t]{2,}/u', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]+\n/u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    private static function looksLikeTitle(string $text): bool
    {
        foreach (self::TITLE_WORDS as $word) {
            if (preg_match('/\b'.preg_quote($word, '/').'\b/u', $text)) {
                return true;
            }
        }

        return false;
    }
}
