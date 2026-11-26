<?php

namespace App\Services\Chatbot;

final class TextNormalizer
{
    private const STOPWORDS = [
        'yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'ini', 'itu', 'atau', 'ada',
        'apa', 'apakah', 'bagaimana', 'gimana', 'cara', 'caranya', 'mau', 'ingin', 'pengen', 'bisa',
        'dapat', 'boleh', 'saya', 'aku', 'kami', 'kita', 'anda', 'kak', 'kakak', 'min', 'admin',
        'mas', 'mbak', 'pak', 'bu', 'bapak', 'ibu', 'tolong', 'mohon', 'minta', 'tanya', 'nanya',
        'lagi', 'ya', 'yah', 'dong', 'deh', 'sih', 'nih', 'akan', 'sudah', 'belum', 'telah',
        'jika', 'kalau', 'agar', 'supaya', 'dalam', 'oleh', 'sebagai', 'juga', 'saja', 'hanya',
        'halo', 'hai', 'hi', 'hello', 'selamat', 'pagi', 'siang', 'sore', 'malam', 'permisi',
        'assalamualaikum', 'salam', 'terima', 'kasih', 'makasih', 'terimakasih', 'lah', 'kah',
        'klo', 'kl', 'dong', 'kok', 'kan', 'sih', 'banget', 'bgt',
    ];

    private const REPLACEMENTS = [
        'gmn' => 'bagaimana', 'gimana' => 'bagaimana', 'bgmn' => 'bagaimana', 'gimna' => 'bagaimana',
        'brp' => 'berapa', 'brapa' => 'berapa', 'brpa' => 'berapa',
        'yg' => 'yang', 'dgn' => 'dengan', 'dg' => 'dengan', 'utk' => 'untuk', 'untk' => 'untuk',
        'tdk' => 'tidak', 'gak' => 'tidak', 'ga' => 'tidak', 'nggak' => 'tidak', 'engga' => 'tidak',
        'bkn' => 'bukan', 'sy' => 'saya', 'aq' => 'aku', 'km' => 'kamu', 'kmu' => 'kamu',
        'krn' => 'karena', 'krna' => 'karena', 'bs' => 'bisa', 'bsa' => 'bisa',
        'udh' => 'sudah', 'sdh' => 'sudah', 'blm' => 'belum', 'jg' => 'juga', 'trs' => 'terus',
        'tgl' => 'tanggal', 'pw' => 'password', 'dmn' => 'dimana', 'kpn' => 'kapan', 'knp' => 'kenapa',
        'hrs' => 'harus', 'dlm' => 'dalam', 'spt' => 'seperti', 'tsb' => 'tersebut', 'dpt' => 'dapat',
        'jd' => 'jadi', 'tp' => 'tapi', 'tpi' => 'tapi', 'aja' => 'saja', 'gpp' => 'tidak apa apa',
        'mksh' => 'terima kasih', 'makasih' => 'terima kasih', 'trims' => 'terima kasih',
        'thx' => 'terima kasih', 'skrg' => 'sekarang', 'stlh' => 'setelah', 'sblm' => 'sebelum',
        'prnh' => 'pernah', 'sdg' => 'sedang', 'byk' => 'banyak', 'bnyk' => 'banyak', 'hrg' => 'harga',
        'klo' => 'kalau', 'kl' => 'kalau', 'org' => 'orang',
        'indo' => 'indonesia', 'ind' => 'indonesia',
        'eng' => 'inggris', 'english' => 'inggris', 'ing' => 'inggris',
        'bhs' => 'bahasa', 'bln' => 'bulan', 'thn' => 'tahun',
        'pissn' => 'p issn', 'eissn' => 'e issn',
    ];

    private const PREFIXES = [
        'meng', 'meny', 'memp', 'mem', 'men', 'me', 'nge', 'ng', 'peng', 'peny', 'pem', 'pen', 'per', 'ber', 'ter', 'di', 'ke', 'se', 'pe',
    ];

    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text), 'UTF-8');
        $text = preg_replace('/[^\pL\pN\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/(\pL)\1{2,}/u', '$1', $text) ?? $text;
        $text = preg_replace('/(\pL)\1$/u', '$1', $text) ?? $text;

        $text = preg_replace_callback(
            '/\b[\pL]+\b/u',
            fn (array $match): string => self::REPLACEMENTS[$match[0]] ?? $match[0],
            $text,
        ) ?? $text;

        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    public static function tokens(string $text): array
    {
        $text = self::normalize($text);

        $tokens = [];

        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (in_array($word, self::STOPWORDS, true)) {
                continue;
            }

            $tokens[self::stem($word)] = true;
        }

        return array_keys($tokens);
    }

    public static function stem(string $word): string
    {
        if (mb_strlen($word) <= 4 || ctype_digit($word)) {
            return $word;
        }

        $word = self::strip($word, '/(lah|kah|tah|pun)$/u');
        $word = self::strip($word, '/(ku|mu|nya)$/u');

        foreach (['kan', 'an', 'i'] as $suffix) {
            if (str_ends_with($word, $suffix) && mb_strlen($word) - mb_strlen($suffix) >= 4) {
                $word = mb_substr($word, 0, mb_strlen($word) - mb_strlen($suffix));
                break;
            }
        }

        foreach (self::PREFIXES as $prefix) {
            if (str_starts_with($word, $prefix) && mb_strlen($word) - mb_strlen($prefix) >= 4) {
                return mb_substr($word, mb_strlen($prefix));
            }
        }

        return $word;
    }

    public static function phrases(?string $text): array
    {
        if ($text === null || trim($text) === '') {
            return [];
        }

        $parts = preg_split('/[\r\n,;|]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn ($p) => $p !== ''));
    }

    private static function strip(string $word, string $pattern): string
    {
        $stripped = preg_replace($pattern, '', $word) ?? $word;

        return mb_strlen($stripped) >= 4 ? $stripped : $word;
    }
}
