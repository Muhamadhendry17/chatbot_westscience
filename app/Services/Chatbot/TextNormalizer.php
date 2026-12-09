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
        'klo', 'kl', 'dong', 'kok', 'kan', 'sih', 'banget', 'bgt', 'penting', 'pentingnya',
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
        'mksh' => 'terima kasih', 'mksih' => 'terima kasih', 'makasih' => 'terima kasih',
        'makasi' => 'terima kasih', 'trims' => 'terima kasih',
        'thx' => 'terima kasih', 'kka' => 'kak', 'skrg' => 'sekarang', 'stlh' => 'setelah', 'sblm' => 'sebelum',
        'prnh' => 'pernah', 'sdg' => 'sedang', 'byk' => 'banyak', 'bnyk' => 'banyak', 'hrg' => 'harga',
        'klo' => 'kalau', 'kl' => 'kalau', 'org' => 'orang',
        'indo' => 'indonesia', 'ind' => 'indonesia',
        'eng' => 'inggris', 'english' => 'inggris', 'ing' => 'inggris',
        'bhs' => 'bahasa', 'bln' => 'bulan', 'thn' => 'tahun',
        'pissn' => 'p issn', 'eissn' => 'e issn',
    ];

    /**
     * Kata kunci intent yang sering salah ketik di WhatsApp.
     * Kunci = ejaan yang diterima, nilai = bentuk kanonik.
     * Hanya kata >= 6 huruf yang dikoreksi secara fuzzy agar kata umum
     * seperti "biaya"/"biasa" tidak ikut tertukar.
     */
    private const INTENT_SPELLINGS = [
        'jadwal' => 'jadwal',
        'jadual' => 'jadwal',
        'terbit' => 'terbit',
        'terbitnya' => 'terbitnya',
        'penerbitan' => 'penerbitan',
        'artikel' => 'artikel',
        'article' => 'artikel',
        'naskah' => 'naskah',
        'naskahnya' => 'naskahnya',
        'pedoman' => 'pedoman',
        'pedomannya' => 'pedomannya',
        'panduan' => 'panduan',
        'guideline' => 'pedoman',
        'review' => 'review',
        'reviewer' => 'reviewer',
        'submission' => 'submission',
        'submit' => 'submit',
        'kirim' => 'kirim',
        'unggah' => 'unggah',
        'biaya' => 'biaya',
        'tarif' => 'tarif',
        'bayar' => 'bayar',
        'pembayaran' => 'pembayaran',
        'bahasa' => 'bahasa',
        'sinta' => 'sinta',
        'lisensi' => 'lisensi',
        'license' => 'lisensi',
        'template' => 'template',
        'kontak' => 'kontak',
        'email' => 'email',
        'alamat' => 'alamat',
        'abstrak' => 'abstrak',
        'referensi' => 'referensi',
        'similarity' => 'similarity',
        'turnitin' => 'turnitin',
        'plagiasi' => 'plagiasi',
        'frekuensi' => 'frekuensi',
        'scope' => 'scope',
        'fokus' => 'fokus',
        'editor' => 'editor',
        'editorial' => 'editorial',
        'issn' => 'issn',
        'volume' => 'volume',
        'nomor' => 'nomor',
        'arsip' => 'arsip',
        'akreditasi' => 'akreditasi',
        'indeks' => 'indeks',
        'publikasi' => 'publikasi',
        'penerbit' => 'penerbit',
        'pengelola' => 'pengelola',
        'fasttrack' => 'fasttrack',
        'diskon' => 'diskon',
        'invoice' => 'invoice',
        'rekening' => 'rekening',
        'transfer' => 'transfer',
    ];

    private const INTENT_MIN_LENGTH = 6;

    /** Kata valid yang berjarak satu typo dari kata kunci, jangan dikoreksi. */
    private const INTENT_EXCLUDE = ['bahaya', 'kontan'];

    /** @var array<string, string|null> */
    private static array $intentTypoCache = [];

    private const PREFIXES = [
        'meng', 'meny', 'memp', 'mem', 'men', 'me', 'nge', 'ng', 'peng', 'peny', 'pem', 'pen', 'per', 'ber', 'ter', 'di', 'ke', 'se', 'pe',
    ];

    private const PRESERVE = [
        'keuangan', 'perusahaan', 'kewirausahaan', 'pemasaran', 'ekonomi',
    ];

    private const JOURNAL_CODES = [
        'ejecs', 'ejimcs', 'ejincs', 'ejpcs', 'esaf', 'esee', 'esiscs', 'esle', 'eslhr',
        'esmb', 'esssh', 'sak', 'sek', 'shh', 'sish', 'smb', 'spp',
        'jakws', 'jbmws', 'jekws', 'jgws', 'jhhws', 'jmws', 'jpdws', 'jpkws', 'jpws',
        'sdi', 'wsa', 'wsaf', 'wsbm', 'wsis', 'wsiss', 'wsist', 'wsjee', 'wslhr', 'wsnt', 'wsshs',
    ];

    public static function normalize(string $text): string
    {
        $text = trim($text);
        $text = preg_replace('/[^\pL\pN\s]+/u', ' ', $text) ?? $text;
        $text = preg_replace_callback('/[\pL]+/u', function (array $match): string {
            $word = $match[0];

            if (mb_strtoupper($word, 'UTF-8') === $word && mb_strlen($word, 'UTF-8') >= 3) {
                return mb_strtolower($word, 'UTF-8');
            }

            $word = mb_strtolower($word, 'UTF-8');

            if (in_array($word, self::JOURNAL_CODES, true)) {
                return $word;
            }

            $word = preg_replace('/(\pL)\1{2,}/u', '$1', $word) ?? $word;

            return preg_replace('/(\pL)\1\b/u', '$1', $word) ?? $word;
        }, $text) ?? $text;

        $text = preg_replace_callback(
            '/\b[\pL]+\b/u',
            fn (array $match): string => self::REPLACEMENTS[$match[0]] ?? $match[0],
            $text,
        ) ?? $text;

        $text = preg_replace(
            '/\b(apc|biaya|harga|tarif|link|jurnal|naskah|status|invoice|tagihan|terbit|jadwal|kuota|slot|halaman|template|plagiasi|similarity|diskon|potongan|pembayaran|transfer|sinta|bahasa|revisi|loa|email|issn|judul|penulis|abstrak|submission|submit|akun|sertifikat|korespondensi|publikasi|penerbit|pengelola|editor|review|turnitin|parafrase|terjemahan|fasttrack)nya\b/u',
            '$1',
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
        if (in_array($word, self::JOURNAL_CODES, true)) {
            return $word;
        }

        if (mb_strlen($word) <= 4 || ctype_digit($word) || in_array($word, self::PRESERVE, true)) {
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

    /**
     * Perbaiki typo ringan pada kata kunci intent (mis. "terbityna" -> "terbitnya",
     * "atricle" -> "artikel") tanpa mengubah kata lain. Idempoten dan di-cache.
     */
    public static function repairIntentTypos(string $text): string
    {
        if (trim($text) === '') {
            return $text;
        }

        return preg_replace_callback(
            '/[\pL][\pL0-9]*/u',
            fn (array $match): string => self::repairIntentWord($match[0]),
            $text,
        ) ?? $text;
    }

    private static function repairIntentWord(string $word): string
    {
        $lower = mb_strtolower($word, 'UTF-8');
        $length = mb_strlen($lower, 'UTF-8');

        if ($length < self::INTENT_MIN_LENGTH
            || in_array($lower, self::INTENT_EXCLUDE, true)
            || in_array($lower, self::JOURNAL_CODES, true)
            || in_array($lower, self::PRESERVE, true)
            || in_array($lower, self::STOPWORDS, true)) {
            return $word;
        }

        if (array_key_exists($lower, self::$intentTypoCache)) {
            $canonical = self::$intentTypoCache[$lower];

            return $canonical ?? $word;
        }

        $canonical = self::INTENT_SPELLINGS[$lower] ?? null;

        if ($canonical === null && str_ends_with($lower, 'nya') && $length > self::INTENT_MIN_LENGTH + 2) {
            $fixedBase = self::fuzzyIntentCanonical(mb_substr($lower, 0, -3));

            if ($fixedBase !== null) {
                $canonical = $fixedBase.'nya';
            }
        }

        $canonical ??= self::fuzzyIntentCanonical($lower);

        self::$intentTypoCache[$lower] = $canonical;

        return $canonical ?? $word;
    }

    private static function fuzzyIntentCanonical(string $word): ?string
    {
        $length = mb_strlen($word, 'UTF-8');

        if ($length < self::INTENT_MIN_LENGTH || in_array($word, self::INTENT_EXCLUDE, true)) {
            return null;
        }

        $first = mb_substr($word, 0, 1, 'UTF-8');
        $best = null;
        $bestDistance = 2;

        foreach (self::INTENT_SPELLINGS as $spelling => $canonical) {
            if ($spelling === $word) {
                return $canonical;
            }

            if (abs(mb_strlen($spelling, 'UTF-8') - $length) > 1
                || mb_substr($spelling, 0, 1, 'UTF-8') !== $first) {
                continue;
            }

            $distance = self::damerauDistance($word, $spelling);

            if ($distance < $bestDistance) {
                $bestDistance = $distance;
                $best = $canonical;
            }
        }

        return $bestDistance <= 1 ? $best : null;
    }

    /**
     * Damerau-Levenshtein (optimal string alignment) agar transposisi
     * dua huruf bersebelahan dihitung satu salah ketik.
     */
    private static function damerauDistance(string $a, string $b): int
    {
        $left = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $right = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $leftLength = count($left);
        $rightLength = count($right);
        $distance = [];

        for ($i = 0; $i <= $leftLength; $i++) {
            $distance[$i][0] = $i;
        }

        for ($j = 0; $j <= $rightLength; $j++) {
            $distance[0][$j] = $j;
        }

        for ($i = 1; $i <= $leftLength; $i++) {
            for ($j = 1; $j <= $rightLength; $j++) {
                $cost = $left[$i - 1] === $right[$j - 1] ? 0 : 1;

                $distance[$i][$j] = min(
                    $distance[$i - 1][$j] + 1,
                    $distance[$i][$j - 1] + 1,
                    $distance[$i - 1][$j - 1] + $cost,
                );

                if ($i > 1 && $j > 1
                    && $left[$i - 1] === $right[$j - 2]
                    && $left[$i - 2] === $right[$j - 1]) {
                    $distance[$i][$j] = min($distance[$i][$j], $distance[$i - 2][$j - 2] + 1);
                }
            }
        }

        return $distance[$leftLength][$rightLength];
    }

    private static function strip(string $word, string $pattern): string
    {
        $stripped = preg_replace($pattern, '', $word) ?? $word;

        return mb_strlen($stripped) >= 4 ? $stripped : $word;
    }
}
