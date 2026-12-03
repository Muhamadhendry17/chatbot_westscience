<?php

namespace App\Services\Chatbot;

final class ConversationFlow
{
    private const WELCOME_EAST = 'Selamat datang di Eastasouth Institute. Terima kasih telah menghubungi kami. Silakan beri tahu apa yang bisa kami bantu.';
    private const WELCOME_WEST = 'Terima kasih telah menghubungi Admin WestScience Press. Silakan beri tahu apa yang bisa kami bantu.';

    public static function isGreeting(string $message): bool
    {
        $text = self::normalize($message);

        if ($text === '') {
            return false;
        }

        return self::matches($text, [
            '/^(?:as+alamu?\s*alaikum|as+alamualaikum(?:\s+warahmatullahi\s+wabarakatuh)?|as+alamualaikum\s+wr\s+wb|salam)(?:\s+(?:kak|min|semuanya))?$/',
            '/^(?:waalaikumsalam|waalaikumsalam warahmatullahi wabarakatuh|waalaikumsalam wr wb)(?:\s+(?:kak|min))?$/',
            '/^(?:h+a+l+o+|h+a+i+|h+e+y+|h+e+l+o+|halo|hai|hi|hey|hello|helo|selamat datang|p+|min|admin)(?:\s+(?:kak|min|semuanya))?$/',
            '/^(?:selamat\s+)?(?:p+a+g+i+|s+i+a+n+g+|s+o+r+e+|m+a+l+a+m+)(?:\s+(?:semua|semuanya|kak|min|admin))?$/',
            '/^(?:good morning|good afternoon|good evening)$/',
        ]) || self::isGreetingWithFiller($text);
    }

    public static function greetingReply(string $message, string $scope = InstitutionRouter::EAST_SANSKARA): ?string
    {
        $parts = self::greetingReplyParts($message, $scope);

        return $parts === [] ? null : implode("\n\n", $parts);
    }

    /**
     * @return array<int, string>
     */
    public static function greetingReplyParts(string $message, string $scope = InstitutionRouter::EAST_SANSKARA): array
    {
        if (! self::isGreeting($message)) {
            return [];
        }

        $text = self::normalize($message);
        $salam = (bool) preg_match('/^(?:as+alamualaikum|waalaikumsalam)/', $text);

        $greeting = self::timeBasedGreeting();

        if ($salam) {
            $greeting = "Waalaikumsalam, kak.\n\n".$greeting;
        }

        return [
            $greeting,
            $scope === InstitutionRouter::WESTSCIENCE ? self::WELCOME_WEST : self::WELCOME_EAST,
        ];
    }

    public static function timeBasedGreeting(): string
    {
        $hour = (int) now()->format('G');

        return match (true) {
            $hour < 11 => 'Pagii, Hi Researcher!',
            $hour < 15 => 'Siang, Hi Researcher!',
            $hour < 18 => 'Sore, Hi Researcher!',
            default => 'Malam, Hi Researcher!',
        };
    }

    public static function repeatGreetingReply(string $scope = InstitutionRouter::EAST_SANSKARA): string
    {
        $institution = $scope === InstitutionRouter::WESTSCIENCE
            ? 'WestScience'
            : 'Eastasouth';

        return "Iyaa kak, aku masih di sini kok. Tulis aja pertanyaannya soal jurnal {$institution}, nanti aku bantu.";
    }

    public static function repeatMenuReply(): string
    {
        return 'Pilihannya sudah aku kirim di atas, kak. Tinggal tulis pertanyaannya.';
    }

    public static function repeatFallbackReply(?string $seed = null, string $scope = InstitutionRouter::EAST_SANSKARA): string
    {
        if ($scope === InstitutionRouter::WESTSCIENCE) {
            $replies = [
                'Aku belum nangkep maksudnya, kak. Boleh sebut nama atau kode jurnal WestScience-nya?',
                'Hmm, belum bisa aku pastiin nih, kak. Coba tulis nama jurnal atau topik naskah WestScience.',
                'Maaf kak, jawabannya belum ketemu. Kalau soal jurnal WestScience, sebut aja nama atau kode jurnalnya ya.',
            ];

            return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
        }

        $replies = [
            'Aku belum nangkep maksudnya, kak. Boleh sebut nama jurnal atau bidang artikelnya?',
            'Hmm, belum bisa aku pastiin nih, kak. Coba tulis jurnal yang dituju atau topik naskahnya.',
            'Maaf kak, jawabannya belum ketemu. Kalau soal jurnal, sebut aja nama jurnal atau bidangnya ya.',
        ];

        return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
    }

    public static function offTopicReply(?string $seed = null, string $scope = InstitutionRouter::EAST_SANSKARA): string
    {
        if ($scope === InstitutionRouter::WESTSCIENCE) {
            $replies = [
                'Itu di luar topik jurnal, kak. Aku bisa bantu soal WestScience: memilih jurnal, jadwal terbit, biaya, atau cara submit.',
                'Untuk hal itu aku belum bisa bantu, kak. Fokusku soal jurnal WestScience. Mau tanya jurnal yang cocok buat artikelnya?',
                'Wah, itu bukan bidangku, kak. Tapi kalau soal jurnal WestScience, tanya aja.',
            ];

            return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
        }

        $replies = [
            'Itu di luar topik jurnal, kak. Aku bisa bantu soal jurnal Eastasouth: milih jurnal, biaya publikasi, atau cara submit.',
            'Untuk hal itu aku belum bisa bantu, kak. Fokusku jurnal Eastasouth. Mau tanya jurnal yang cocok buat artikelnya?',
            'Wah, itu bukan bidangku, kak. Tapi kalau soal jurnal Eastasouth, tanya aja.',
        ];

        return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
    }

    public static function mediaReply(string $message, string $scope = InstitutionRouter::EAST_SANSKARA): ?string
    {
        if (! preg_match('/^\[media:([a-z]+)\]$/u', trim($message), $match)) {
            return null;
        }

        $type = $match[1];

        $label = match ($type) {
            'sticker' => 'stiker',
            'image' => 'gambar',
            'video' => 'video',
            'ptt' => 'pesan suara',
            'audio' => 'pesan suara',
            'document' => 'dokumen',
            'location' => 'lokasi',
            default => 'pesan itu',
        };

        $institution = $scope === InstitutionRouter::WESTSCIENCE ? 'WestScience' : 'Eastasouth';

        return "Maaf kak, aku belum bisa membaca {$label}, ketik pertanyaannya aja ya. Nanti aku bantu soal jurnal {$institution}.";
    }

    public static function certaintyReply(string $label): string
    {
        return "Biar yakin, cek lagi data {$label} di halaman jurnalnya, kak. Info bisa berubah.";
    }

    public static function vagueFollowUpReply(): string
    {
        return 'Maksudnya yang tadi, kak? Sebut lagi bagian yang mau dipastikan biar aku jawab lebih tepat.';
    }

    public static function isConfirmationReply(string $message): bool
    {
        return (bool) preg_match(
            '/^(?:iya+|iyah+|ya+|betul|benar|bener|pas|tepat|yup|yap)(?:\s+(?:itu|kak|kakak|ya|dong|sih|betul|benar|bener))*$/u',
            self::normalize($message),
        );
    }

    public static function isConfirmationDenial(string $message): bool
    {
        return (bool) preg_match(
            '/^(?:bukan|tidak|enggak|nggak|salah)(?:\s+(?:itu|kak|kakak|ya))*$/u',
            self::normalize($message),
        );
    }

    public static function stripGreeting(string $message): string
    {
        $text = trim($message);
        $prefixes = [
            '/^(?:as+alamualaikum(?:\s+warahmatullahi\s+wabarakatuh)?|as+alamualaikum\s+wr\s+wb)[,!\s.-]*/iu',
            '/^(?:h+a+l+o+|h+a+i+|h+e+y+|h+e+l+o+|hello)[,!\s.-]*/iu',
            '/^selamat\s+(?:p+a+g+i+|s+i+a+n+g+|s+o+r+e+|m+a+l+a+m+)[,!\s.-]*/iu',
            '/^(?:kak|min|admin)[,!\s.-]+/iu',
        ];

        foreach ($prefixes as $pattern) {
            $stripped = preg_replace($pattern, '', $text);
            if (is_string($stripped) && $stripped !== $text && trim($stripped) !== '') {
                return trim($stripped);
            }
        }

        return $text;
    }

    public static function closingReply(string $message, string $scope = InstitutionRouter::EAST_SANSKARA): ?string
    {
        $text = self::normalize($message);

        if (self::matches($text, [
            '/^(?:wassalamualaikum|wassalamualaikum wr wb|wassalamu alaikum)(?: wr wb)?$/',
        ])) {
            $institution = $scope === InstitutionRouter::WESTSCIENCE
                ? 'WestScience Press'
                : 'Eastasouth Institute';

            return "Waalaikumsalam, kak. Makasih udah mampir ke {$institution} ya!";
        }

        if (self::matches($text, [
            '/^(?:(?:oke|ok|baik|sip|siap|alhamdulillah) )?(?:terima kasih|terimakasih|makasih|thanks|thank you)(?: (?:banyak|ya|kak|min|semuanya))*$/',
            '/^terima kasih(?: banyak)? (?:kembali|sudah membantu|atas bantuan|atas jawabannya|sudah dibantu|infonya|informasinya)$/',
        ])) {
            return 'Sama-sama, kak. Senang bisa bantu!';
        }

        if (self::matches($text, [
            '/^(?:sudah|sudah cukup|cukup|itu saja|segitu saja|gitu saja|selesai|sudah selesai)(?: (?:ya|kak|dulu))*$/',
            '/^(?:oke|ok|baik|siap|sip|noted)(?: (?:ya|kak))*$/',
        ])) {
            return 'Siap, Kak! Kalau butuh info jurnal lagi, chat aja kapan aja.';
        }

        return null;
    }

    public static function promptReply(string $message, string $scope = InstitutionRouter::EAST_SANSKARA): ?string
    {
        $text = self::normalize($message);

        if (! self::matches($text, [
            '/^(?:(?:kak|kakak|min|admin|permisi|pak|bu)\s+)?(?:(?:saya|aku|sy)\s+)?(?:mau|ingin|pengen|pingin|nak|hendak)\s+(?:tanya|nanya|bertanya)(?:\s+(?:sesuatu|sedikit|dulu|dong|kak|min|ya|nih|deh|sih))*$/',
            '/^(?:(?:kak|kakak|min|admin|permisi)\s+)?(?:boleh|bisa|izin)\s+(?:tanya|nanya|bertanya)(?:\s+(?:sesuatu|sedikit|dong|kak|min|ya|nih))*$/',
            '/^(?:numpang|numak|numpangin)\s+(?:tanya|nanya)(?:\s+(?:kak|min|ya))*$/',
            '/^(?:kak|kakak|min|admin|permisi|pak|bu)$/',
        ])) {
            return null;
        }

        $institution = $scope === InstitutionRouter::WESTSCIENCE ? 'WestScience' : 'Eastasouth';

        return "Silakan tanya soal jurnal {$institution}, kak. Aku bantu.";
    }

    public static function helpRequestReply(string $message): ?string
    {
        $text = self::normalize($message);

        if (! self::matches($text, [
            '/^(?:menu|pilih|pilihan|bantuan|help|mulai|tampilkan pilihan)$/',
            '/\b(?:bisa|dapat)\s+(?:bantu|membantu)\s+(?:apa|apa saja)\b/',
            '/^(?:apa saja yang bisa ditanyakan|bisa tanya apa saja)$/',
        ])) {
            return null;
        }

        return 'Tidak pakai menu kok, kak. Langsung chat aja: tanya biaya publikasi, cara submit, atau jadwal terbit.';
    }

    public static function clarifyReply(): string
    {
        return 'Boleh sebut nama jurnalnya, kak? Biar jawabannya lebih pas.';
    }

    public static function journalChoiceReply(): array
    {
        return [
            'Biar nggak salah pilih, ceritakan sedikit tentang artikelnya, kak.',
            'Bidang dan judulnya tentang apa? Aku bantu carikan jurnal yang cocok.',
        ];
    }

    private static function isGreetingWithFiller(string $text): bool
    {
        $prefix = '(?:halo|hallo|hai|hi|hey|hello|helo|assalamualaikum(?:\s+warahmatullahi\s+wabarakatuh)?|salam)';

        if (! preg_match('/^'.$prefix.'\b/u', $text)) {
            return false;
        }

        $rest = preg_replace('/^'.$prefix.'\b/u', '', $text) ?? '';
        $tokens = array_values(array_filter(preg_split('/\s+/u', trim($rest)) ?: []));

        $fillers = [
            'test', 'tes', 'coba', 'chatbot', 'bot', 'kak', 'min', 'admin', 'semuanya',
            'dong', 'ya', 'nih', 'p', 'wr', 'wb', 'warahmatullahi', 'wabarakatuh', 'lagi', 'sih',
        ];

        return array_diff($tokens, $fillers) === [];
    }

    private static function matches(string $text, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text)) {
                return true;
            }
        }

        return false;
    }

    private static function normalize(string $message): string
    {
        return TextNormalizer::normalize($message);
    }
}
