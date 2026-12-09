<?php

namespace App\Services\Chatbot;

final class ConversationFlow
{
    private const WELCOME_EAST = 'Selamat datang di Eastasouth Institute. Terima kasih telah menghubungi kami. Silakan beri tahu apa yang bisa kami bantu.';

    private const WELCOME_WEST = 'Terima kasih telah menghubungi Admin WestScience Press. Silakan beri tahu apa yang bisa kami bantu.';

    private const WELCOME_GENERAL = 'Terima kasih sudah menghubungi kami. Kami membantu terkait jurnal Eastasouth Institute dan Sanskara maupun WestScience Press. Silakan beri tahu penerbit yang ingin ditanyakan.';

    public static function isGreeting(string $message): bool
    {
        $text = self::normalize($message);

        if ($text === '') {
            return false;
        }

        return self::matches($text, [
            '/^(?:as+alamu?\s*alaikum|as+alamualaikum(?:\s+warahmatullahi\s+wabarakatuh)?|as+alamualaikum\s+wr\s+wb|salam)(?:\s+(?:kak|min|semuanya))?$/',
            '/^(?:waalaikumsalam|waalaikumsalam warahmatullahi wabarakatuh|waalaikumsalam wr wb)(?:\s+(?:kak|min))?$/',
            '/^(?:h+a+l+o+|h+a+i+|h+e+y+|h+e+l+o+|halo|hai|hi|hey|hello|helo|selamat datang|p+|kak|kakak|min|admin)(?:\s+(?:kak|min|semuanya))?$/',
            '/^(?:selamat\s+)?(?:p+a+g+i+|s+i+a+n+g+|s+o+r+e+|m+a+l+a+m+)(?:\s+(?:semua|semuanya|kak|min|admin))?$/',
            '/^(?:good morning|good afternoon|good evening)$/',
        ]) || self::isGreetingWithFiller($text);
    }

    public static function greetingReply(string $message, ?string $scope = InstitutionRouter::EAST_SANSKARA): ?string
    {
        $parts = self::greetingReplyParts($message, $scope);

        return $parts === [] ? null : implode("\n\n", $parts);
    }

    /**
     * @return array<int, string>
     */
    public static function greetingReplyParts(string $message, ?string $scope = InstitutionRouter::EAST_SANSKARA): array
    {
        if (! self::isGreeting($message)) {
            return [];
        }

        $text = self::normalize($message);
        $salam = (bool) preg_match('/^(?:as+alamualaikum|waalaikumsalam)/', $text);

        $greeting = self::timeBasedGreeting();
        $welcome = match ($scope) {
            InstitutionRouter::WESTSCIENCE => self::WELCOME_WEST,
            InstitutionRouter::EAST_SANSKARA => self::WELCOME_EAST,
            default => self::WELCOME_GENERAL,
        };

        if ($salam) {
            return ['Waalaikumsalam, kak.', $greeting, $welcome];
        }

        return [$greeting, $welcome];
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

    public static function repeatGreetingReply(): string
    {
        return 'Iyaa kak, aku di sini. Mau tanya jurnal WestScience Press, Eastasouth Institute, atau Sanskara Journals?';
    }

    public static function repeatMenuReply(): string
    {
        return 'Pilihannya sudah aku kirim di atas, kak. Tinggal tulis pertanyaannya.';
    }

    public static function repeatFallbackReply(?string $seed = null, ?string $scope = InstitutionRouter::EAST_SANSKARA): string
    {
        if ($scope === null) {
            $replies = [
                'Aku belum menangkap maksudnya, kak. Pertanyaannya tentang Eastasouth Institute, Sanskara Journals, atau WestScience Press?',
                'Hmm, belum bisa aku pastiin nih, kak. Sebut aja nama jurnalnya, dari Eastasouth Institute, Sanskara Journals, atau WestScience Press.',
                'Maaf kak, jawabannya belum ketemu. Coba tulis nama jurnal atau penerbitnya ya: Eastasouth Institute, Sanskara Journals, atau WestScience Press.',
            ];

            return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
        }

        if ($scope === InstitutionRouter::WESTSCIENCE) {
            $replies = [
                'Aku belum nangkep maksudnya, kak. Kalau soal WestScience, sebut nama atau kode jurnalnya. Kalau soal Eastasouth atau Sanskara, sebut penerbitnya juga ya.',
                'Hmm, belum bisa aku pastiin nih, kak. Coba tulis nama jurnal atau topik naskah WestScience, atau sebut kalau mau pindah ke Eastasouth/Sanskara.',
                'Maaf kak, jawabannya belum ketemu. Aku pegang data Eastasouth Institute, Sanskara Journals, dan WestScience Press. Sebut aja nama atau kode jurnalnya.',
            ];

            return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
        }

        $replies = [
            'Aku belum nangkep maksudnya, kak. Kalau soal Eastasouth atau Sanskara, sebut nama jurnalnya. Kalau soal WestScience, sebut penerbitnya juga ya.',
            'Hmm, belum bisa aku pastiin nih, kak. Coba tulis jurnal Eastasouth/Sanskara yang dituju, atau sebut kalau mau tanya WestScience.',
            'Maaf kak, jawabannya belum ketemu. Aku pegang data Eastasouth Institute, Sanskara Journals, dan WestScience Press. Sebut aja nama atau kode jurnalnya.',
        ];

        return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
    }

    public static function fallbackReply(?string $configured = null, ?string $scope = null): string
    {
        $configured = trim((string) $configured);

        if ($configured !== '' && InstitutionRouter::mentionsAllPublishers($configured)) {
            return $configured;
        }

        $guidance = match ($scope) {
            InstitutionRouter::WESTSCIENCE => 'Kalau soal WestScience Press, sebut nama atau kode jurnalnya (mis. WSBM, JMWS, JAKWS). Kalau soal Eastasouth Institute atau Sanskara Journals, sebut penerbitnya juga ya.',
            InstitutionRouter::EAST_SANSKARA => 'Kalau soal Eastasouth Institute atau Sanskara Journals, sebut nama jurnalnya. Kalau soal WestScience Press, sebut penerbitnya juga ya.',
            default => 'Boleh sebut nama atau kode jurnalnya? Aku bantu jurnal '.InstitutionRouter::publisherListLabel().'.',
        };

        return $configured === ''
            ? 'Aku belum menemukan jawaban yang pas, Kak. '.$guidance
            : $configured."\n\n".$guidance;
    }

    public static function journalFallbackReply(string $code): string
    {
        return "Untuk jurnal {$code}, aku belum menangkap pertanyaan spesifiknya, kak. Mau tanya jadwal terbit, biaya/APC, cara submit, atau info lain?";
    }

    public static function fallbackEscalationReply(): string
    {
        return 'Kayaknya pertanyaannya belum nyambung, kak. Coba ketik "daftar jurnal" aja, nanti aku tanya mau lihat jurnal penerbit mana: Eastasouth Institute, Sanskara Journals, atau WestScience Press.';
    }

    public static function offTopicReply(?string $seed = null, ?string $scope = InstitutionRouter::EAST_SANSKARA): string
    {
        if ($scope === null) {
            $replies = [
                'Itu di luar topik jurnal, kak. Aku bisa bantu soal Eastasouth Institute, Sanskara Journals, atau WestScience Press.',
                'Untuk hal itu aku belum bisa bantu, kak. Fokusku informasi jurnal dari Eastasouth Institute, Sanskara Journals, dan WestScience Press.',
                'Wah, itu bukan bidangku, kak. Kalau soal jurnal Eastasouth, Sanskara, atau WestScience, tanya aja.',
            ];

            return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
        }

        if ($scope === InstitutionRouter::WESTSCIENCE) {
            $replies = [
                'Itu di luar topik jurnal, kak. Aku bisa bantu soal WestScience: memilih jurnal, jadwal terbit, biaya, atau cara submit. Kalau soal Eastasouth atau Sanskara, tanya aja juga.',
                'Untuk hal itu aku belum bisa bantu, kak. Fokusku soal jurnal WestScience, tapi aku juga pegang data Eastasouth Institute dan Sanskara Journals.',
                'Wah, itu bukan bidangku, kak. Tapi kalau soal WestScience, Eastasouth, atau Sanskara, tanya aja.',
            ];

            return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
        }

        $replies = [
            'Itu di luar topik jurnal, kak. Aku bisa bantu soal Eastasouth dan Sanskara: milih jurnal, biaya publikasi, atau cara submit. Kalau soal WestScience, tanya aja juga.',
            'Untuk hal itu aku belum bisa bantu karena fokusku jurnal Eastasouth dan Sanskara, tapi aku juga pegang data WestScience Press.',
            'Wah, itu bukan bidangku, kak. Tapi kalau soal Eastasouth, Sanskara, atau WestScience, tanya aja.',
        ];

        return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
    }

    public static function mediaReply(string $message, ?string $scope = InstitutionRouter::EAST_SANSKARA): ?string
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

        $institution = InstitutionRouter::publisherListLabel();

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

    public static function closingReply(string $message, ?string $scope = InstitutionRouter::EAST_SANSKARA): ?string
    {
        $text = self::normalize($message);

        if (self::matches($text, [
            '/^(?:wassalamualaikum|wassalamualaikum wr wb|wassalamu alaikum)(?: wr wb)?$/',
        ])) {
            $institution = match ($scope) {
                InstitutionRouter::WESTSCIENCE => 'WestScience Press',
                InstitutionRouter::EAST_SANSKARA => 'Eastasouth Institute',
                default => null,
            };

            return $institution === null
                ? 'Waalaikumsalam, kak. Makasih udah mampir ya!'
                : "Waalaikumsalam, kak. Makasih udah mampir ke {$institution} ya!";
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

    public static function promptReply(string $message, ?string $scope = InstitutionRouter::EAST_SANSKARA): ?string
    {
        $text = self::normalize($message);

        if (self::isGreeting($message)) {
            return null;
        }

        if (! self::matches($text, [
            '/^(?:(?:kak|kakak|min|admin|permisi|pak|bu)\s+)?(?:(?:saya|aku|sy)\s+)?(?:mau|ingin|pengen|pingin|nak|hendak)\s+(?:tanya|nanya|bertanya)(?:\s+(?:sesuatu|sedikit|dulu|dong|kak|min|ya|nih|deh|sih))*$/',
            '/^(?:(?:kak|kakak|min|admin|permisi)\s+)?(?:boleh|bisa|izin)\s+(?:tanya|nanya|bertanya)(?:\s+(?:sesuatu|sedikit|dong|kak|min|ya|nih))*$/',
            '/^(?:numpang|numak|numpangin)\s+(?:tanya|nanya)(?:\s+(?:kak|min|ya))*$/',
            '/^(?:kak|kakak|min|admin|permisi|pak|bu)$/',
        ])) {
            return null;
        }

        if ($scope === null) {
            return 'Silakan tanya soal jurnal, kak. Sebutkan dulu penerbitnya—Eastasouth Institute dan Sanskara atau WestScience Press—supaya jawabannya tepat.';
        }

        $publishers = $scope === InstitutionRouter::WESTSCIENCE
            ? 'WestScience Press, Eastasouth Institute, atau Sanskara Journals'
            : 'Eastasouth Institute, Sanskara Journals, atau WestScience Press';

        return "Silakan tanya soal jurnal {$publishers}, kak. Aku bantu.";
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
        return 'Boleh sebut nama atau kode jurnalnya, kak? Jurnalnya dari '.InstitutionRouter::publisherListLabel().'.';
    }

    public static function publisherChoiceReply(): string
    {
        return 'Supaya jawabannya tidak tertukar, kakak ingin tanya tentang '.InstitutionRouter::publisherListLabel('atau').'? Sebutkan penerbit atau nama/kode jurnalnya ya.';
    }

    public static function publisherListChoiceReply(): string
    {
        return 'Pilih penerbit dulu, Kak: WestScience Press, Eastasouth Institute, Sanskara Journals, atau semua?';
    }

    public static function submissionStepsReply(): string
    {
        return 'Alurnya: buka situs jurnalnya, daftar atau login sebagai author, pilih New Submission, lalu unggah naskah sesuai template. Cek Author Guidelines dulu sebelum kirim ya.';
    }

    public static function journalChoiceReply(): array
    {
        return [
            'Biar nggak salah pilih, ceritakan sedikit tentang artikelnya, kak.',
            'Bidang dan judulnya tentang apa? Aku bantu carikan jurnal yang cocok.',
        ];
    }

    public static function publisherFieldQuestionReply(): string
    {
        return 'Bidang keilmuan atau topik artikelnya tentang apa, Kak? Kalau sudah ada judul, boleh dikirim juga ya.';
    }

    public static function articleTitleQuestionReply(): string
    {
        return 'Bidang itu masih luas, Kak. Ada judul atau topik khusus? Kirim, ya, biar aku pilihkan jurnal yang sesuai.';
    }

    public static function unmatchedTitleReply(): string
    {
        return 'Judulnya sudah aku catat ya, kak. Dari judul itu belum kelihatan jurnal yang paling pas. '
            .'Bidangnya apa? Misalnya manajemen, akuntansi, pendidikan, teknik, atau kesehatan. '
            .'Nanti aku cek kesesuaiannya.';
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
