<?php

namespace App\Services\Chatbot;

final class ConversationFlow
{
    private const INTRO = 'Selamat datang di Eastasouth Institute. Saya bisa bantu soal jurnal, biaya publikasi, cara submit, atau memilih jurnal yang sesuai.';

    public static function isGreeting(string $message): bool
    {
        $text = self::normalize($message);

        if ($text === '') {
            return false;
        }

        return self::matches($text, [
            '/^(?:as+alamu?\s*alaikum|as+alamualaikum(?:\s+warahmatullahi\s+wabarakatuh)?|as+alamualaikum\s+wr\s+wb|salam)(?:\s+(?:kak|min|semuanya))?$/',
            '/^(?:waalaikumsalam|waalaikumsalam warahmatullahi wabarakatuh|waalaikumsalam wr wb)(?:\s+(?:kak|min))?$/',
            '/^(?:h+a+l+o+|h+a+i+|h+e+y+|h+e+l+o+|halo|hai|hi|hey|hello|helo|apa kabar|selamat datang|p+|min|admin)(?:\s+(?:kak|min|semuanya))?$/',
            '/^(?:selamat\s+)?(?:p+a+g+i+|s+i+a+n+g+|s+o+r+e+|m+a+l+a+m+)(?:\s+(?:semua|semuanya|kak|min|admin))?$/',
            '/^(?:good morning|good afternoon|good evening)$/',
        ]) || self::isGreetingWithFiller($text);
    }

    public static function greetingReply(string $message): ?string
    {
        $text = self::normalize($message);

        if (! self::isGreeting($message)) {
            return null;
        }

        $salam = (bool) preg_match('/^(?:as+alamualaikum|waalaikumsalam)/', $text);

        return ($salam ? "Waalaikumsalam, Kak.\n\n" : '').self::INTRO;
    }

    public static function repeatGreetingReply(): string
    {
        return 'Iya, Kak. Ada yang ingin ditanyakan soal jurnal Eastasouth?';
    }

    public static function repeatMenuReply(): string
    {
        return 'Pilihannya sudah saya kirim di atas ya, Kak. Langsung tulis saja pertanyaannya, nanti saya bantu arahkan.';
    }

    public static function repeatFallbackReply(?string $seed = null): string
    {
        $replies = [
            'Saya belum menangkap maksudnya, Kak. Boleh sebutkan nama jurnal atau bidang artikelnya?',
            'Hmm, saya belum bisa memastikan itu, Kak. Coba tulis lebih spesifik, misalnya jurnal yang dituju atau topik naskahnya.',
            'Maaf, saya belum menemukan jawaban yang pas, Kak. Kalau soal jurnal, sebutkan nama jurnal atau bidangnya ya.',
        ];

        return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
    }

    public static function offTopicReply(?string $seed = null): string
    {
        $replies = [
            'Itu di luar topik jurnal, Kak. Saya bisa bantu soal jurnal Eastasouth, seperti memilih jurnal, biaya publikasi, atau cara submit.',
            'Untuk hal itu saya belum bisa bantu, Kak. Saya khusus menjawab seputar jurnal Eastasouth. Mau tanya soal jurnal yang cocok untuk artikelnya?',
            'Saya belum bisa bantu soal itu, Kak. Kalau ada pertanyaan tentang jurnal Eastasouth, saya siap membantu.',
        ];

        return $replies[abs(crc32((string) ($seed ?? random_int(1, PHP_INT_MAX)))) % count($replies)];
    }

    public static function mediaReply(string $message): ?string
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

        return "Maaf, Kak, saya belum bisa membaca {$label}. Bisa ketik pertanyaannya? Saya bantu soal jurnal Eastasouth.";
    }

    public static function certaintyReply(string $label): string
    {
        return "Untuk memastikan data {$label}, Kak, sebaiknya cek lagi halaman jurnalnya karena informasi bisa berubah. Kalau perlu konfirmasi tertulis, saya arahkan ke email pengelola jurnalnya ya.";
    }

    public static function vagueFollowUpReply(): string
    {
        return 'Maksudnya yang tadi ya, Kak? Boleh sebutkan lagi bagian mana yang mau dipastikan—misalnya biaya, jadwal, atau cara submit—biar saya jawab lebih tepat.';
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

    public static function closingReply(string $message): ?string
    {
        $text = self::normalize($message);

        if (self::matches($text, [
            '/^(?:wassalamualaikum|wassalamualaikum wr wb|wassalamu alaikum)(?: wr wb)?$/',
        ])) {
            return 'Waalaikumsalam, Kak. Terima kasih sudah menghubungi Eastasouth Institute.';
        }

        if (self::matches($text, [
            '/^(?:(?:oke|ok|baik|sip|siap|alhamdulillah) )?(?:terima kasih|terimakasih|makasih|thanks|thank you)(?: (?:banyak|ya|kak|min|semuanya))*$/',
            '/^terima kasih(?: banyak)? (?:kembali|sudah membantu|atas bantuan|atas jawabannya|sudah dibantu|infonya|informasinya)$/',
        ])) {
            return 'Sama-sama, Kak. Senang bisa membantu.';
        }

        if (self::matches($text, [
            '/^(?:sudah|sudah cukup|cukup|itu saja|segitu saja|gitu saja|selesai|sudah selesai)(?: (?:ya|kak|dulu))*$/',
            '/^(?:oke|ok|baik|siap|sip|noted)(?: (?:ya|kak))*$/',
        ])) {
            return 'Siap, Kak. Kalau ada pertanyaan soal jurnal Eastasouth, silakan chat lagi.';
        }

        return null;
    }

    public static function promptReply(string $message): ?string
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

        return 'Silakan tanya soal jurnal Eastasouth, Kak. Saya bantu.';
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

        return 'Tidak pakai menu, Kak. Langsung chat saja seperti biasa.

Misalnya:
• "Berapa biaya publikasi jurnal ESLHR?"
• "Cara submit artikel ke Sanskara Manajemen dan Bisnis"
• "Apakah ESMB sudah terakreditasi SINTA?"

Nanti saya jawab sesuai informasi resmi dari jurnalnya.';
    }

    public static function clarifyReply(): string
    {
        return 'Boleh sebutkan nama jurnalnya, Kak? Ketentuan tiap jurnal bisa berbeda. Kalau belum tahu jurnal yang cocok, sebutkan saja bidang atau judul artikelnya, nanti saya bantu arahkan.';
    }

    public static function journalChoiceReply(): array
    {
        return [
            'Biar nggak salah pilih, ceritakan sedikit tentang artikel Kakak.',
            'Bidang dan judulnya tentang apa? Saya bantu carikan jurnal yang sesuai.',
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
