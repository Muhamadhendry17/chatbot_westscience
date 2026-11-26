<?php

namespace App\Services\Chatbot;

use App\Models\KnowledgeBase;
use Illuminate\Support\Collection;

final class JournalDirectory
{
    private const MONTH_ALIASES = [
        'Januari' => ['januari', 'jan'],
        'Februari' => ['februari', 'pebruari', 'feb'],
        'Maret' => ['maret', 'mar'],
        'April' => ['april', 'apr'],
        'Mei' => ['mei'],
        'Juni' => ['juni', 'jun'],
        'Juli' => ['juli', 'jul'],
        'Agustus' => ['agustus', 'agu', 'agt'],
        'September' => ['september', 'sept', 'sep'],
        'Oktober' => ['oktober', 'okt'],
        'November' => ['november', 'nov'],
        'Desember' => ['desember', 'des'],
    ];

    private const MONTH_NUMBERS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const GENERIC_TOKENS = [
        'jurnal', 'artikel', 'naskah', 'tentang', 'bidang', 'topik', 'terbit', 'publikasi',
        'cocok', 'rekomendasi', 'carikan', 'pilih', 'pilihkan', 'contoh', 'info', 'informasi',
        'cari', 'mencari', 'ada', 'untuk', 'saja', 'lebih', 'detail', 'profil', 'mengenai',
        'scope', 'fokus', 'ruang', 'lingkup', 'kapan', 'jadwal', 'bulan', 'edis', 'iode',
        'tanggal', 'semua',
    ];

    private const SHORT_TOKENS = ['ai', 'ml', 'hci', 'bi', 'sdm', 'ham', 'csr', 'ojs', 'ui', 'ux', 'iot'];

    private const JOURNAL_TYPO_STOPWORDS = [
        'ada', 'aku', 'apa', 'atau', 'buat', 'dan', 'dari', 'di', 'dong', 'ini', 'itu',
        'iya', 'kak', 'kakak', 'kalau', 'karena', 'ke', 'kok', 'mau', 'nya', 'saja',
        'saya', 'sih', 'sudah', 'ya', 'yang',
    ];

    private const PORTALS = ['sanskara', 'eastasouth scientific', 'community service', 'esj', 'sj', 'ejcs'];

    private const PORTAL_ORDER = [
        'Eastasouth Scientific Journals',
        'Sanskara Journals',
        'Eastasouth Journals of Community Service',
    ];

    public function journals(Collection $entries): Collection
    {
        $months = $entries
            ->filter(fn (KnowledgeBase $entry): bool => filled($entry->journal_code) && filled($entry->months))
            ->groupBy('journal_code')
            ->map(fn (Collection $group): string => (string) $group->first()->months);

        return $entries
            ->filter(fn (KnowledgeBase $entry): bool => $entry->journal_code
                && $entry->journal_code !== 'ALL'
                && $entry->journal_name)
            ->unique('journal_code')
            ->map(function (KnowledgeBase $journal) use ($months): KnowledgeBase {
                if (trim((string) $journal->months) === '') {
                    $journal->months = $months->get($journal->journal_code);
                }

                return $journal;
            })
            ->sortBy(fn (KnowledgeBase $entry): string => ($entry->portal ?? '').'|'.$entry->journal_code)
            ->values();
    }

    public function detectMonth(string $message): ?string
    {
        $text = mb_strtolower($message, 'UTF-8');

        foreach (self::MONTH_ALIASES as $month => $aliases) {
            $pattern = '/\b(?:'.implode('|', array_map(fn ($alias) => preg_quote($alias, '/'), $aliases)).')\b/u';

            if (preg_match($pattern, $text)) {
                return $month;
            }
        }

        if (preg_match('/\b(?:bulan|bln)\s*(?:ke\s*)?(1[0-2]|[1-9])\b/u', $text, $match)) {
            return self::MONTH_NUMBERS[(int) $match[1]] ?? null;
        }

        return null;
    }

    public function findJournal(Collection $journals, string $message): ?KnowledgeBase
    {
        $text = mb_strtolower($message, 'UTF-8');
        $tokens = TextNormalizer::tokens($message);

        foreach ($journals as $journal) {
            $code = mb_strtolower((string) $journal->journal_code, 'UTF-8');

            if (in_array($code, $tokens, true)) {
                return $journal;
            }

            $name = mb_strtolower((string) $journal->journal_name, 'UTF-8');

            if ($name !== '' && str_contains($text, $name)) {
                return $journal;
            }
        }

        return null;
    }

    /**
     * @return array{journal: KnowledgeBase, typo: string}|null
     */
    public function findJournalTypo(Collection $journals, string $message): ?array
    {
        $tokens = preg_split(
            '/[^\pL\pN]+/u',
            TextNormalizer::normalize($message),
            -1,
            PREG_SPLIT_NO_EMPTY,
        ) ?: [];
        $matches = [];
        $bestDistance = 2;

        foreach (array_unique($tokens) as $token) {
            if (mb_strlen($token) < 3 || in_array($token, self::JOURNAL_TYPO_STOPWORDS, true)) {
                continue;
            }

            foreach ($journals as $journal) {
                $code = mb_strtolower((string) $journal->journal_code, 'UTF-8');

                if (abs(strlen($token) - strlen($code)) > 1) {
                    continue;
                }

                $distance = levenshtein($token, $code);

                if ($distance === 0 || $distance > 1 || $distance > $bestDistance) {
                    continue;
                }

                if ($distance < $bestDistance) {
                    $matches = [];
                    $bestDistance = $distance;
                }

                $matches[$code] = ['journal' => $journal, 'typo' => $token];
            }
        }

        return count($matches) === 1 ? reset($matches) : null;
    }

    public function replaceJournalTypo(string $message, string $typo, string $journalCode): string
    {
        return preg_replace(
            '/(?<![\pL\pN])'.preg_quote($typo, '/').'(?![\pL\pN])/iu',
            $journalCode,
            $message,
        ) ?? $message;
    }

    public function byMonth(Collection $journals, string $month): Collection
    {
        $month = mb_strtolower($month, 'UTF-8');

        return $journals
            ->filter(fn (KnowledgeBase $journal): bool => str_contains(mb_strtolower((string) $journal->months, 'UTF-8'), $month))
            ->values();
    }

    public function byField(Collection $entries, Collection $journals, string $message): Collection
    {
        $tokens = array_values(array_filter(
            TextNormalizer::tokens($message),
            fn (string $token): bool => (mb_strlen($token) >= 4 || in_array($token, self::SHORT_TOKENS, true))
                && ! in_array($token, self::GENERIC_TOKENS, true),
        ));

        $tokens = array_values(array_unique(array_merge($tokens, $this->synonyms($tokens))));

        if ($tokens === []) {
            return collect();
        }

        $focus = $entries
            ->where('category', 'fokus_scope')
            ->where('journal_code', '!=', 'ALL');

        $codes = [];
        $scores = [];
        $nameMatches = [];

        foreach ($journals as $journal) {
            $name = mb_strtolower($journal->journal_name.' '.$journal->journal_code, 'UTF-8');

            foreach ($tokens as $token) {
                if (str_contains($name, $token)) {
                    $nameMatches[$journal->journal_code] = true;
                    break;
                }
            }
        }

        foreach ($focus as $entry) {
            $haystack = mb_strtolower(($entry->answer ?? '').' '.($entry->keywords ?? '').' '.($entry->journal_name ?? ''), 'UTF-8');

            foreach ($tokens as $token) {
                if ($this->matchesToken($haystack, $token)) {
                    $codes[$entry->journal_code] = true;
                    $scores[$entry->journal_code] = ($scores[$entry->journal_code] ?? 0) + 1;
                }
            }
        }

        if ($nameMatches !== []) {
            $codes = array_intersect_key($codes, $nameMatches) + $nameMatches;
        }

        return $journals
            ->whereIn('journal_code', array_keys($codes))
            ->sortBy(fn (KnowledgeBase $journal): string => (isset($nameMatches[$journal->journal_code]) ? '0' : '1')
                .str_pad((string) (999 - ($scores[$journal->journal_code] ?? 0)), 3, '0', STR_PAD_LEFT)
                .$journal->journal_code)
            ->values();
    }

    public function isFieldOnly(string $message): bool
    {
        $tokens = array_values(array_filter(
            TextNormalizer::tokens($message),
            fn (string $token): bool => ! in_array($token, self::GENERIC_TOKENS, true),
        ));

        return count($tokens) <= 2;
    }

    public function findJournals(Collection $journals, string $message): Collection
    {
        $text = TextNormalizer::normalize($message);
        $tokens = TextNormalizer::tokens($message);
        $found = [];

        foreach ($journals as $journal) {
            $code = TextNormalizer::normalize((string) $journal->journal_code);
            $name = TextNormalizer::normalize((string) $journal->journal_name);
            $position = null;

            if ($code !== '' && (in_array($code, $tokens, true) || preg_match('/\b'.preg_quote($code, '/').'\b/u', $text))) {
                $position = (int) mb_strpos($text, $code);
            } elseif ($name !== '' && str_contains($text, $name)) {
                $position = (int) mb_strpos($text, $name);
            }

            if ($position !== null) {
                $found[$journal->journal_code] = ['journal' => $journal, 'position' => $position];
            }
        }

        uasort($found, fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return collect($found)->pluck('journal')->values();
    }

    public function journalEntry(Collection $entries, string $code, array $categories): ?KnowledgeBase
    {
        foreach ($categories as $category) {
            $entry = $entries->first(fn (KnowledgeBase $item): bool => $item->journal_code === $code
                && $item->category === $category
                && trim((string) $item->answer) !== '');

            if ($entry !== null) {
                return $entry;
            }
        }

        return null;
    }

    public function apcListReply(Collection $entries, array $codes = []): string
    {
        return implode("\n\n", $this->apcListReplyParts($entries, $codes));
    }

    public function apcListReplyParts(Collection $entries, array $codes = []): array
    {
        $query = $entries
            ->where('category', 'apc')
            ->whereNotIn('journal_code', ['ALL', '', null]);

        if ($codes !== []) {
            $query = $query->whereIn('journal_code', $codes);
        }

        $portalOrder = [
            'Eastasouth Scientific Journals' => 0,
            'Sanskara Journals' => 1,
            'Eastasouth Journals of Community Service' => 2,
        ];

        $groups = $query
            ->unique('journal_code')
            ->sortBy(fn (KnowledgeBase $entry): string => str_pad((string) ($portalOrder[$entry->portal] ?? 3), 2, '0', STR_PAD_LEFT)
                .'|'.($entry->portal ?? '').'|'.$entry->journal_code)
            ->groupBy(fn (KnowledgeBase $entry): string => trim((string) $entry->portal) ?: 'Eastasouth Institute');

        if ($groups->isEmpty()) {
            return ['Daftar APC per jurnal belum ada di data kami, Kak. Sebaiknya tanyakan langsung ke pengelola jurnalnya.'];
        }

        $parts = [];

        foreach ($groups as $portal => $journals) {
            $lines = $journals->map(function (KnowledgeBase $entry): string {
                $price = $this->priceFrom((string) $entry->answer);

                return '• '.$entry->journal_code.' — '.$entry->journal_name.': '.($price ?? 'belum tercatat');
            })->implode("\n");

            $prefix = $parts === [] ? "Ini daftar APC tiap jurnal Eastasouth, Kak.\n\n" : '';
            $parts[] = $prefix.'*'.$portal."*\n".$lines;
        }

        $last = array_key_last($parts);
        $parts[$last] .= "\n\nNominal dapat berubah. Kalau ada jurnal tertentu yang ingin dicek, sebutkan kodenya ya, Kak.";

        return $parts;
    }

    public function apcRankingReplyParts(Collection $entries, string $direction = 'asc'): array
    {
        $rows = $entries
            ->where('category', 'apc')
            ->whereNotIn('journal_code', ['ALL', '', null])
            ->unique('journal_code')
            ->map(function (KnowledgeBase $entry): ?array {
                $price = $this->priceData((string) $entry->answer);

                return $price === null ? null : [
                    'entry' => $entry,
                    'currency' => $price[0],
                    'amount' => $price[1],
                ];
            })
            ->filter()
            ->values();

        if ($rows->isEmpty()) {
            return ['Daftar APC per jurnal belum ada di data kami, Kak.'];
        }

        $sort = fn (array $a, array $b): int => $direction === 'asc'
            ? $a['amount'] <=> $b['amount']
            : $b['amount'] <=> $a['amount'];

        $idr = $rows->where('currency', 'IDR')->sort($sort)->values();
        $usd = $rows->where('currency', 'USD')->sort($sort)->values();
        $main = $idr->isNotEmpty() ? $idr : $usd;
        $label = $direction === 'asc' ? 'paling murah' : 'paling mahal';

        $header = 'Ini urutan APC dari yang '.$label.', Kak:';

        if ($idr->isNotEmpty()) {
            $extremeAmount = $direction === 'asc' ? $idr->min('amount') : $idr->max('amount');
            $winners = $idr->where('amount', $extremeAmount)
                ->map(fn (array $row): string => $row['entry']->journal_code)
                ->implode(' dan ');
            $winnerPrice = $idr->firstWhere('amount', $extremeAmount);

            $header = 'Kalau dilihat dari nominal rupiah, yang '.$label.' '.$winners
                .' ('.$this->formatPrice($winnerPrice['currency'], $winnerPrice['amount']).'), Kak. Ini urutannya:';
        }

        $lines = $main->values()->map(function (array $row, int $index): string {
            return ($index + 1).'. '.$row['entry']->journal_code.' — '.$row['entry']->journal_name
                .': '.$this->formatPrice($row['currency'], $row['amount']);
        })->all();

        $parts = [];

        foreach (array_chunk($lines, 8) as $index => $chunk) {
            $text = $index === 0 ? $header."\n\n" : '';
            $parts[] = $text.implode("\n", $chunk);
        }

        if ($idr->isNotEmpty() && $usd->isNotEmpty()) {
            $last = array_key_last($parts);
            $usdLines = $usd->map(fn (array $row): string => '• '.$row['entry']->journal_code.' — '.$row['entry']->journal_name
                .': '.$this->formatPrice($row['currency'], $row['amount']))->implode("\n");

            $parts[$last] .= "\n\n*Pakai USD:*\n".$usdLines
                ."\n\nSaya pisahkan karena kursnya berubah-ubah. Nominal bisa berubah ya, Kak.";
        }

        return $parts;
    }

    public function priceExtreme(string $message): ?string
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/\b(?:paling murah|termurah)\b/u', $text)
            || (preg_match('/\bmurah\b/u', $text) && preg_match('/\bjurnal\b/u', $text))) {
            return 'asc';
        }

        if (preg_match('/\b(?:paling mahal|termahal)\b/u', $text)
            || (preg_match('/\bmahal\b/u', $text) && preg_match('/\bjurnal\b/u', $text))) {
            return 'desc';
        }

        return null;
    }

    public function issnCategories(string $message): array
    {
        $text = mb_strtolower($message, 'UTF-8');
        $categories = [];

        if (preg_match('/\b(?:p[\s\-]?issn|pissn|issn[\s\-]?(?:p|cetak|print))\b/u', $text)) {
            $categories[] = 'pissn';
        }

        if (preg_match('/\b(?:e[\s\-]?issn|eissn|issn[\s\-]?(?:e|online|elektronik|electronic))\b/u', $text)) {
            $categories[] = 'eissn';
        }

        if ($categories === [] && preg_match('/\bissn\b/u', $text)) {
            $categories = ['pissn', 'eissn'];
        }

        return $categories;
    }

    public function languageChoice(string $message): ?string
    {
        $text = TextNormalizer::normalize($message);
        $text = preg_replace(
            '/\b(?:kak|kakak|min|admin|mas|mbak|pak|bu|bapak|ibu|ya|yah|sih|dong|deh|nih|boleh|bisa|kalau|kalo|pakai|pake|yang|ini|itu|jadi|mau|tidak|nggak|gak|aja|saja|dan|atau)\b/u',
            ' ',
            $text,
        ) ?? $text;
        $text = preg_replace('/^bahasa\s+/u', '', trim($text)) ?? $text;

        $words = array_values(array_filter(
            preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [],
            fn (string $word): bool => mb_strlen($word) > 1,
        ));

        return match (implode(' ', $words)) {
            'indonesia' => 'indonesia',
            'inggris' => 'inggris',
            'indonesia inggris', 'inggris indonesia' => 'keduanya',
            default => null,
        };
    }

    private function priceData(string $answer): ?array
    {
        $text = Humanizer::cleanAnswer($answer);

        if (preg_match('/\bUSD\s?([\d.,]+)/u', $text, $match)) {
            return ['USD', $this->toNumber($match[1])];
        }

        if (preg_match('/\bRp\s?([\d.,]+)/u', $text, $match)) {
            return ['IDR', $this->toNumber($match[1])];
        }

        return null;
    }

    private function toNumber(string $value): float
    {
        return (float) str_replace(',', '.', str_replace('.', '', $value));
    }

    private function formatPrice(string $currency, float $amount): string
    {
        return $currency === 'USD'
            ? 'USD '.number_format($amount, 0, ',', '.')
            : 'Rp '.number_format($amount, 0, ',', '.');
    }

    public function linkReply(Collection $entries, string $code, string $body = '', ?KnowledgeBase $preferred = null): ?string
    {
        $requested = LinkPolicy::requestedCategory($body);
        $candidates = $entries
            ->where('journal_code', $code)
            ->filter(fn (KnowledgeBase $entry): bool => trim((string) $entry->link) !== '');

        $entry = $requested !== null
            ? $candidates->firstWhere('category', $requested)
            : null;

        if ($entry === null && $preferred !== null
            && $preferred->journal_code === $code
            && trim((string) $preferred->link) !== '') {
            $entry = $preferred;
        }

        if ($entry === null) {
            foreach (['link', 'pedoman', 'profil', 'submission'] as $category) {
                $entry = $candidates->firstWhere('category', $category);

                if ($entry !== null) {
                    break;
                }
            }
        }

        $entry ??= $candidates->first();

        if ($entry === null) {
            return null;
        }

        return LinkPolicy::intro($entry->category, $code).' '.trim((string) $entry->link);
    }

    public function portalLinksReply(Collection $entries): ?string
    {
        $portal = $entries->first(fn (KnowledgeBase $entry): bool => $entry->category === 'portal'
            && trim((string) $entry->answer) !== '');

        if ($portal === null) {
            return null;
        }

        $answer = (string) $portal->answer;
        preg_match_all('/([A-Za-z][A-Za-z .&]{3,80})\s*\((https?:\/\/[^)\s]+)\)/u', $answer, $matches, PREG_SET_ORDER);

        $lines = [];

        foreach ($matches as $match) {
            $name = trim(preg_replace('/^dan\s+/iu', '', trim($match[1])) ?? $match[1]);
            $lines[] = '• '.$name.': '.$match[2];
        }

        if ($lines === []) {
            preg_match_all('/https?:\/\/[^\s)]+/u', $answer, $urls);

            foreach (array_unique($urls[0] ?? []) as $index => $url) {
                $lines[] = '• Portal '.($index + 1).': '.$url;
            }
        }

        if ($lines === []) {
            return null;
        }

        return "Ini link portalnya, Kak:\n\n".implode("\n", array_unique($lines))
            ."\n\nMau saya arahkan ke jurnal tertentu juga?";
    }

    public function comparisonReply(Collection $entries, Collection $journals, array $codes): string
    {
        $blocks = [];

        foreach (array_slice($codes, 0, 3) as $code) {
            $journal = $journals->firstWhere('journal_code', $code);

            if ($journal === null) {
                continue;
            }

            $facts = array_filter([
                'Bahasa' => $this->languageFact($entries, $code),
                'APC' => $this->priceFrom((string) $this->journalEntry($entries, $code, ['apc'])?->answer),
                'SINTA' => $this->sintaFact($entries, $code),
                'Jadwal' => trim((string) $journal->months) !== '' ? trim((string) $journal->months) : null,
                'Review' => $this->reviewFact($entries, $code),
            ], fn ($value): bool => $value !== null && $value !== '');

            $lines = [];

            foreach ($facts as $label => $value) {
                $lines[] = $label.': '.$value;
            }

            $blocks[] = '*'.$code.'* — '.$journal->journal_name."\n".implode("\n", $lines);
        }

        if ($blocks === []) {
            return $this->clarifyJournalReply();
        }

        return "Ini perbandingan singkatnya, Kak:\n\n".implode("\n\n", $blocks)."\n\nMau saya bantu pilih salah satu sesuai bidang naskahnya?";
    }

    public function titleRecommendationReply(Collection $entries, Collection $journals, Collection $matches): string
    {
        $best = $matches->first();

        if ($best === null) {
            return $this->clarifyJournalReply();
        }

        $focus = $this->focusSnippet($entries, $best->journal_code);
        $reason = $focus !== '' ? 'karena fokusnya '.$focus : 'karena bidangnya paling dekat dengan judul itu';
        $alternatives = $matches->skip(1)->take(2)->pluck('journal_code')->filter()->implode(' dan ');

        $reply = 'Untuk judul itu, '.$best->journal_code.' ('.$best->journal_name.') paling pas, Kak, '.$reason
            .(str_ends_with($reason, '…') ? '' : '.');
        $reply .= "\n\nBahasa naskahnya Indonesia atau Inggris?";
        $reply .= $alternatives !== ''
            ? ' Kalau mau, saya bisa bandingkan dengan '.$alternatives.' juga.'
            : ' Kalau mau, saya bisa bantu cek jurnal lain yang lebih dekat.';

        return $reply;
    }

    public function isPublisherQuestion(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\beastasouth\b/u', $text)
            && (bool) preg_match('/\b(?:apa itu|itu apa|tentang|profil|pengertian|siapa)\b/u', $text)
            && ! (bool) preg_match('/\bjurnal\b/u', $text);
    }

    public function isPriceQuestion(string $message): bool
    {
        return (bool) preg_match('/\b(?:harga|biaya|tarif|apc|bayar)\b/u', TextNormalizer::normalize($message));
    }

    public function isConfusionQuestion(string $message): bool
    {
        return (bool) preg_match('/\b(?:bingung|bantu pilih|bantu carikan|saran|rekomendasi|pilihkan|bantu arahkan)\b/u', TextNormalizer::normalize($message));
    }

    public function isContactQuestion(string $message): bool
    {
        return (bool) preg_match('/\b(?:kontak|contact|hubungi|menghubungi|email|editor)\b/u', TextNormalizer::normalize($message));
    }

    public function isComparisonQuestion(string $message): bool
    {
        return (bool) preg_match('/\b(?:perbedaan|beda|bandingkan|banding|vs|versus|lebih bagus|lebih cocok)\b/u', TextNormalizer::normalize($message));
    }

    public function isOffTopic(string $message): bool
    {
        return (bool) preg_match('/\b(?:seblak|sepatu|baju|makanan|nasi|bakso|mie|kopi|cuaca|hujan|politik|pemilu|presiden|artis|film|lagu|game|motor|mobil|jodoh|pacar|pinjol|utang|resep|diet|skincare)\b/u', TextNormalizer::normalize($message));
    }

    public function isArticleTitle(string $message): bool
    {
        $text = TextNormalizer::normalize($message);
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) < 6 || mb_strlen($text) < 45) {
            return false;
        }

        if (preg_match('/\b(?:berapa|bagaimana|gimana|cara|apakah|kapan|dimana|siapa|mengapa|kenapa|boleh|bisa)\b/u', $text)) {
            return false;
        }

        return (bool) preg_match('/\b(?:implementasi|analisis|pengaruh|perancangan|pengembangan|studi|evaluasi|sistem|aplikasi|berbasis|metode|model|clustering|deteksi|prediksi|optimasi|rancang)\b/u', $text);
    }

    private function languageFact(Collection $entries, string $code): ?string
    {
        $text = Humanizer::cleanAnswer((string) $this->journalEntry($entries, $code, ['bahasa'])?->answer);

        if (preg_match('/:\s*(.+)$/u', $text, $match)) {
            return trim(preg_replace('/^Bahasa\s+/iu', '', trim($match[1])), " .\t\n");
        }

        return $text !== '' ? mb_substr(preg_replace('/^Bahasa\s+/iu', '', $text), 0, 90) : null;
    }

    private function sintaFact(Collection $entries, string $code): ?string
    {
        $text = Humanizer::cleanAnswer((string) $this->journalEntry($entries, $code, ['sinta'])?->answer);

        return preg_match('/SINTA\s?\d+/u', $text, $match) ? $match[0] : null;
    }

    private function reviewFact(Collection $entries, string $code): ?string
    {
        $text = Humanizer::cleanAnswer((string) $this->journalEntry($entries, $code, ['lama_review', 'review'])?->answer);

        if ($text === '') {
            return null;
        }

        $first = preg_split('/(?<=[.!?])\s+/u', $text)[0] ?? $text;

        return mb_substr(trim($first), 0, 120);
    }

    private function priceFrom(string $answer): ?string
    {
        $text = Humanizer::cleanAnswer($answer);

        return preg_match('/(?:Rp|USD)\s?[\d.,]+/u', $text, $match) ? rtrim($match[0], '.,') : null;
    }

    private function focusSnippet(Collection $entries, ?string $code): string
    {
        $entry = $entries->first(fn (KnowledgeBase $item): bool => $item->journal_code === $code
            && $item->category === 'fokus_scope');

        if ($entry === null) {
            return '';
        }

        $text = Humanizer::cleanAnswer((string) $entry->answer);
        $text = preg_replace('/^(?:Fokus dan ruang lingkup|Fokus|Bidang|Ruang lingkup)\s+[^:]{0,140}:\s*/iu', '', $text) ?? $text;
        $text = preg_replace('/^(?:Fokus|Bidang)\s+[A-Z0-9]+\s+(?:adalah|meliputi|mencakup)\s+/iu', '', $text) ?? $text;
        $text = trim($text);

        if (mb_strlen($text) <= 110) {
            return rtrim($text, ' .,');
        }

        $snippet = mb_substr($text, 0, 110);
        $lastSpace = mb_strrpos($snippet, ' ');

        if ($lastSpace !== false && $lastSpace > 60) {
            $snippet = mb_substr($snippet, 0, $lastSpace);
        }

        $snippet = rtrim($snippet, ' .,');

        return mb_strtolower(mb_substr($snippet, 0, 1)).mb_substr($snippet, 1).'…';
    }

    private function clarifyJournalReply(): string
    {
        return 'Boleh sebutkan nama jurnal atau bidang artikelnya, Kak? Nanti saya bantu arahkan ke jurnal yang paling pas.';
    }

    private function synonyms(array $tokens): array
    {
        $map = [
            'manajemen' => ['management'],
            'bisnis' => ['business'],
            'hukum' => ['law'],
            'komputer' => ['computer'],
            'sistem' => ['system'],
            'informasi' => ['information'],
            'keuangan' => ['finance', 'financial'],
            'akuntansi' => ['accounting'],
            'ekonomi' => ['economic', 'economics'],
            'pendidikan' => ['education'],
            'sosial' => ['social'],
            'humaniora' => ['humanities'],
            'pengabdian' => ['community'],
            'masyarakat' => ['community'],
            'kecerdasan' => ['intelligence'],
            'buatan' => ['artificial'],
            'kmeans' => ['komputer', 'data'],
            'clustering' => ['komputer', 'data'],
            'clistering' => ['komputer', 'data'],
            'klastering' => ['komputer', 'data'],
            'cluster' => ['komputer', 'data'],
            'machine' => ['komputer'],
            'learning' => ['komputer'],
            'web' => ['sistem', 'informasi'],
            'aplikasi' => ['sistem', 'informasi'],
            'deteksi' => ['komputer'],
            'prediksi' => ['komputer'],
            'optimasi' => ['komputer'],
        ];

        $extra = [];

        foreach ($tokens as $token) {
            foreach ($map[$token] ?? [] as $synonym) {
                $extra[] = $synonym;
            }
        }

        return $extra;
    }

    public function monthReply(Collection $journals, string $month): string
    {
        $month = ucfirst($month);
        $list = $this->byMonth($journals, $month);

        if ($list->isEmpty()) {
            return "Untuk bulan {$month}, belum ada jurnal Eastasouth yang dijadwalkan terbit, Kak. Coba bulan lain atau sebutkan nama jurnalnya, nanti saya cek.";
        }

        $lines = $list->map(fn (KnowledgeBase $journal): string => '• '.$journal->journal_code.' — '.$journal->journal_name)->implode("\n");

        return "Untuk edisi bulan {$month}, ada {$list->count()} jurnal Eastasouth yang terbit, Kak:\n\n{$lines}\n\nKalau mau, sebutkan bidang artikelnya, nanti saya bantu pilihkan yang paling cocok.";
    }

    public function fieldMonthReply(Collection $journals, string $month): string
    {
        $month = ucfirst($month);
        $list = $this->byMonth($journals, $month);

        if ($list->isEmpty()) {
            return "Dari bidang yang Kakak sebut, belum ada jurnal yang dijadwalkan terbit pada bulan {$month}, Kak. Coba bulan lain atau sebutkan nama jurnalnya, nanti saya cek jadwalnya.";
        }

        $lines = $list->map(fn (KnowledgeBase $journal): string => '• '.$journal->journal_code.' — '.$journal->journal_name.' (terbit: '.$journal->months.')')->implode("\n");

        return "Dari bidang yang Kakak sebut, ada {$list->count()} jurnal yang terbit pada bulan {$month}:\n\n{$lines}";
    }

    public function journalsReply(Collection $journals): string
    {
        $sections = $journals
            ->groupBy(fn (KnowledgeBase $journal): string => $journal->portal ?: 'Eastasouth Institute')
            ->sortBy(function (Collection $items, string $portal): int {
                $position = array_search($portal, self::PORTAL_ORDER, true);

                return $position === false ? 99 : $position;
            })
            ->map(function (Collection $items, string $portal): string {
                $lines = $items->map(fn (KnowledgeBase $journal): string => '• '.$journal->journal_code.' — '.$journal->journal_name)->implode("\n");

                return "*{$portal} ({$items->count()} jurnal)*\n{$lines}";
            })
            ->implode("\n\n");

        return "Total ada {$journals->count()} jurnal Eastasouth di tiga portal OJS, Kak. Ini daftarnya:\n\n{$sections}\n\nKalau sudah ada gambaran bidang artikelnya, sebutkan saja, nanti saya bantu pilihkan jurnal yang paling pas.";
    }

    public function fieldReply(Collection $journals): string
    {
        $lines = $journals->map(function (KnowledgeBase $journal): string {
            $line = '• '.$journal->journal_code.' — '.$journal->journal_name;
            $months = trim((string) $journal->months);

            return $months === '' ? $line : $line.' (terbit: '.$months.')';
        })->implode("\n");

        return "Untuk bidang itu, ada {$journals->count()} jurnal yang paling relevan, Kak:\n\n{$lines}\n\nBahasa naskahnya Indonesia atau Inggris? Kalau Kak kirim judul atau ringkasan artikelnya, saya bisa bantu cek mana yang paling sesuai.";
    }

    public function journalScheduleReply(KnowledgeBase $journal): string
    {
        $months = trim((string) $journal->months);
        $label = $journal->journal_code.' — '.$journal->journal_name;

        if ($months === '') {
            return "Jadwal terbit jurnal {$label} belum ada di data kami, Kak. Kak bisa tanyakan langsung ke redaksi jurnalnya.";
        }

        return "Jadwal terbit jurnal {$label}: {$months}.";
    }

    public function scheduleReply(Collection $journals): string
    {
        $lines = $journals->map(function (KnowledgeBase $journal): string {
            $months = trim((string) $journal->months);

            return '• '.$journal->journal_code.' — '.$journal->journal_name.': '.($months !== '' ? $months : 'belum tercatat');
        })->implode("\n");

        return "Jadwal terbit {$journals->count()} jurnal Eastasouth, Kak:\n\n{$lines}";
    }

    public function isScheduleQuestion(string $message): bool
    {
        $text = mb_strtolower($message, 'UTF-8');

        if (preg_match('/\b(?:biaya|apc|tarif|harga)\b/u', $text)) {
            return false;
        }

        return (bool) preg_match('/\bterbit(?:nya)?\b|\bpenerbitan\b/u', $text);
    }

    private function matchesToken(string $haystack, string $token): bool
    {
        if (mb_strlen($token) >= 4) {
            // Match at a word start so "data" does not hit "perdata", while
            // still allowing common Indonesian suffixes ("manajemennya").
            return (bool) preg_match('/\b'.preg_quote($token, '/').'/u', $haystack);
        }

        return (bool) preg_match('/\b'.preg_quote($token, '/').'\b/u', $haystack);
    }

    public function isDiscoveryQuestion(string $message): bool
    {
        $text = mb_strtolower($message, 'UTF-8');

        return (bool) preg_match('/\b(?:daftar|semua|apa saja|rekomendasi|cocok|carikan|pilihkan|bidang)\b/u', $text)
            || (bool) preg_match('/\bjurnal\b[^.]{0,30}\b(?:untuk|tentang|bidang)\b/u', $text);
    }

    public function mentionsPortal(string $message): bool
    {
        $text = mb_strtolower($message, 'UTF-8');

        foreach (self::PORTALS as $portal) {
            if (str_contains($text, $portal)) {
                return true;
            }
        }

        return false;
    }

    public function isAllJournalsQuestion(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        if ($text === '') {
            return false;
        }

        // Questions about accreditation or ranking still belong to the SINTA
        // summary, not to the complete journal directory.
        if (preg_match('/\b(?:sinta|akreditasi)\b/u', $text)) {
            return false;
        }

        if (preg_match('/\b(?:daftar|list)\s+jurnal\w*/u', $text)) {
            return true;
        }

        if (preg_match('/\bjurnal(?:nya)?\s+(?:apa\s+saja|apa\s+aja|ada\s+apa\s+saja|yang\s+ada)\b/u', $text)) {
            return true;
        }

        if (preg_match('/\b(?:sebutkan|sebut|tampilkan|kasih|beri|kirimkan)\b[^.]{0,40}\bjurnal/u', $text)) {
            return true;
        }

        if (preg_match('/\b(?:semua|seluruh)\s+jurnal\w*/u', $text)) {
            return true;
        }

        if (preg_match('/\b(?:17|tujuh\s+belas)\s+jurnal\b/u', $text)) {
            return true;
        }

        return (bool) preg_match('/\bjurnal\w*\b[^.]{0,40}\b(?:list|daftar)\w*\b/u', $text);
    }

    /**
     * Short replies such as "coba sebutkan" or "ada listnya?" only make sense
     * when the bot has just offered or summarised the journal directory.
     */
    public function isJournalListFollowUp(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        if ($text === '') {
            return false;
        }

        $prefix = '(?:(?:iya|ya|yah|ok|oke|boleh|bisa|mau|silakan|silahkan|coba|tolong|mohon|kak|kakak|min|admin)\s+)*';
        $verb = '(?:sebutkan|sebut|tampilkan|kirimkan|kasih|beri|list|daftar)';
        $tail = '(?:\s+(?:aja|saja|juga|semua|dong|ya|kak|kakak|min|admin|nama|nama\s+nama|jurnal|jurnalnya|list|listnya|daftar|daftarnya|itu|nya))*';

        if (preg_match('/^'.$prefix.$verb.$tail.'$/u', $text)) {
            return true;
        }

        return (bool) preg_match('/^(?:ada\s+)?(?:list|daftar)(?:nya)?(?:\s+(?:tidak|nggak|gak|dong|kak|kakak|min|admin|ya|sih))?$/u', $text);
    }

    public function isJournalOnly(string $message, KnowledgeBase $journal): bool
    {
        if (preg_match('/\b(?:fokus|scope|ruang lingkup|bidang|topik)\b/u', mb_strtolower($message, 'UTF-8'))) {
            return false;
        }

        $code = mb_strtolower((string) $journal->journal_code, 'UTF-8');
        $tokens = array_values(array_filter(
            TextNormalizer::tokens($message),
            fn (string $token): bool => $token !== $code && ! in_array($token, self::GENERIC_TOKENS, true),
        ));

        return $tokens === [];
    }
}
