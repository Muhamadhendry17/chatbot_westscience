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
        'cocok', 'rekomendasi', 'carikan', 'pilih', 'pilihkan', 'contoh', 'info',
        'cari', 'mencari', 'ada', 'untuk', 'saja', 'lebih', 'detail', 'profil', 'mengenai',
        'scope', 'fokus', 'ruang', 'lingkup', 'kapan', 'jadwal', 'bulan', 'edisi',
        'tanggal', 'semua', 'mana', 'publish', 'bingung',
    ];

    /**
     * Kata akademik, sapaan, dan objek penelitian yang tidak boleh menentukan
     * bidang jurnal. Daftar ini memakai bentuk mentah (belum di-stem) karena
     * pencocokan fokus dilakukan terhadap teks fokus yang juga mentah.
     */
    private const FIELD_STOPWORDS = [
        'pengaruh', 'terhadap', 'hubungan', 'analisis', 'dampak', 'peran', 'strategi',
        'penerapan', 'implementasi', 'evaluasi', 'pengembangan', 'perancangan', 'studi',
        'kajian', 'kasus', 'masa', 'depan', 'dunia', 'kehidupan', 'perkembangan',
        'pesatnya', 'mengubah', 'berbagai', 'secara', 'dalam', 'pada', 'yang', 'dan',
        'atau', 'baru', 'utama', 'meningkatkan', 'memengaruhi', 'berbasis', 'melalui',
        'serta', 'akan', 'telah', 'sudah', 'masih', 'bisa', 'dapat', 'boleh', 'apakah',
        'bagaimana', 'gimana', 'berapa', 'apa', 'saya', 'aku', 'kami', 'mau', 'ingin',
        'pengen', 'tolong', 'bantu', 'mohon', 'kak', 'kakak', 'min', 'admin', 'halo',
        'hai', 'hii', 'selamat', 'pagi', 'siang', 'sore', 'malam', 'assalamualaikum',
        'izin', 'bertanya', 'tanya', 'nanya', 'dong', 'ya', 'nih', 'sih', 'deh', 'kok',
        'banget', 'sangat', 'paling', 'sesuai', 'menjadi', 'adalah', 'merupakan',
        'tersebut', 'di', 'ke', 'dari', 'untuk', 'dengan', 'sebagai', 'bagi', 'oleh',
        'ini', 'itu', 'para', 'suatu',
        'perusahaan', 'manufaktur', 'bei', 'indonesia', 'daerah', 'kota', 'kabupaten',
        'provinsi', 'desa', 'masyarakat', 'publik', 'umum',
        'the', 'of', 'on', 'in', 'for', 'and', 'a', 'an', 'to', 'with', 'effect',
        'impact', 'influence', 'analysis', 'study', 'case', 'based', 'using', 'toward',
        'towards', 'among', 'between', 'this', 'that', 'these', 'those', 'its', 'their',
        'from', 'by', 'at', 'as', 'is', 'are', 'was', 'were', 'be', 'been', 'has',
        'have', 'had', 'do', 'does', 'did', 'research', 'paper', 'article', 'journal',
        'title', 'topic', 'publish', 'publication', 'manuscript',
    ];

    /** Jurnal pengabdian masyarakat hanya relevan jika naskah memang pengabdian. */
    private const COMMUNITY_CODES = ['EJECS', 'EJIMCS', 'EJINCS', 'EJPCS', 'JPWS'];

    private const COMMUNITY_CUE = '/\b(?:pengabdian|penyuluhan|pemberdayaan|pendampingan|pkm|kkn|posyandu|desa binaan|masyarakat sasaran|community service)\b|(?=.*\bpelatihan\b)(?=.*\b(?:guru|siswa|masyarakat|umkm|warga|desa|komunitas|kader|posyandu)\b)/iu';

    private const SHORT_TOKENS = ['ai', 'ml', 'hci', 'bi', 'sdm', 'ham', 'csr', 'ojs', 'ui', 'ux', 'iot'];

    /**
     * Kategori obrolan singkat yang tidak pernah menjadi jawaban yang tepat
     * untuk sebuah judul/topik naskah, meskipun ada kata yang kebetulan sama.
     */
    private const CONVERSATIONAL_CATEGORIES = [
        'urgent', 'ragu_legit', 'data_pribadi', 'tanya_status_pribadi',
        'terima_kasih', 'penutup', 'pamit', 'perkenalan', 'mulai_tanya',
        'respon_pendek', 'respon_paham', 'pujian', 'semangat', 'kabar',
        'marah', 'minta_maaf', 'minta_jaminan', 'mahal', 'tawar_apc',
        'konfirmasi_bayar', 'tidak_tahu', 'klarifikasi', 'pertanyaan_kurang_jelas',
        'fallback_umum', 'diluar_topik', 'diluar_topik_umum',
        'wa_curhat', 'wa_gaya', 'wa_ai', 'wa_multi', 'wa_ulang', 'wa_spam',
    ];

    private const ROUTING_ALIASES = [
        '/\b(?:laporan keberlanjutan|sustainability|esg|pengungkapan csr)\b/iu' => 'sustainability report corporate governance akuntansi',
        '/\b(?:sistem pakar|forward chaining|kerusakan laptop|diagnosis)\b/iu' => 'sistem informasi kecerdasan buatan komputer',
        '/\b(?:kepala sekolah|disiplin guru)\b/iu' => 'kebijakan pendidikan kurikulum sekolah',
        '/\b(?:self.?efficacy|self.?esteem|efikasi diri|percaya diri|stres akademik|prososial|ujian)\b/iu' => 'psikologi stres akademik kesehatan mental',
        '/\b(?:beton|kuat tekan|teknik sipil|struktur)\b/iu' => 'teknik sipil beton pertanian',
        '/\b(?:pupuk|kompos|padi|pertanian|tanaman)\b/iu' => 'pertanian pupuk tanaman padi',
        '/\b(?:tax avoidance|penghindaran pajak)\b/iu' => 'pajak akuntansi penghindaran pajak',
        '/\b(?:pengentasan kemiskinan|kemiskinan|poverty)\b/iu' => 'ekonomi pembangunan kemiskinan pengentasan',
        '/\b(?:employer branding|employee retention|retensi karyawan|turnover)\b/iu' => 'manajemen sumber daya manusia karyawan retensi',
        '/\b(?:inflation|exchange rate|nilai tukar|inflasi)\b/iu' => 'inflasi nilai tukar suku bunga ekonomi',
        '/\b(?:audit quality|earnings management|manajemen laba|kualitas audit)\b/iu' => 'audit kualitas audit laba akuntansi',
        '/\b(?:kepuasan pelanggan|loyalitas pelanggan|loyalitas|minat beli)\b/iu' => 'pemasaran kepuasan konsumen kepuasan pelanggan loyalitas minat beli',
        '/\b(?:wacana kritis|pemberitaan|framing|media daring)\b/iu' => 'komunikasi media wacana budaya linguistik berita',
        '/\b(?:rancang bangun|aplikasi|android)\b/iu' => 'sistem informasi aplikasi perangkat lunak',
        '/\b(?:gizi|balita|penyuluhan)\b/iu' => 'pengabdian penyuluhan gizi masyarakat',
        '/\b(?:terapi|pasien|klinis|keperawatan|kebidanan|farmasi|kedokteran|pra-operasi)\b/iu' => 'kesehatan klinis keperawatan terapi pasien penyakit',
        '/\b(?:diabetes|melitus|hipertensi|kanker|stroke)\b/iu' => 'kesehatan klinis kedokteran penyakit pasien',
        '/\b(?:nanopartikel|fotokatalis)\b/iu' => 'teknik sains kimia fisika',
        '/\b(?:anak usia dini|paud|kecerdasan sosial|permainan tradisional)\b/iu' => 'pendidikan anak usia dini paud kurikulum pembelajaran',
        '/\b(?:agile|scrum|perangkat lunak|software|sdlc)\b/iu' => 'rekayasa perangkat lunak sistem informasi',
        '/\b(?:long short.?term memory|lstm|deep learning|machine learning|neural network)\b/iu' => 'machine learning deep learning kecerdasan buatan sistem informasi',
        '/(?!(?=.*\b(?:audit|akuntansi|keuangan|pajak|ekonomi)\b))\b(?:artificial intelligence|kecerdasan buatan|algoritma|pemrograman)\b/iu' => 'kecerdasan buatan sistem informasi komputer',
        '/\b(?:teknologi digital|transformasi digital|era digital|dunia digital|digitalisasi)\b/iu' => 'sistem informasi teknologi komputer',
        '/\b(?:blockchain|transaksi digital|keamanan data|data pribadi|privasi data|big data|basis data|cloud computing|internet of things|iot|keamanan siber|cybersecurity|cybercrime|kejahatan siber)\b/iu' => 'sistem informasi komputer',
        '/\b(?:pengabdian|penyuluhan|pemberdayaan|pendampingan|pelatihan|pkm|kkn|posyandu|desa binaan|masyarakat sasaran|community service)\b/iu' => 'pengabdian masyarakat',
        '/\b(?:literature review|kajian literatur|studi literatur|tinjauan pustaka|systematic review)\b/iu' => 'interdisipliner multidisiplin',
        '/(?=.*\b(?:literasi keuangan|financial literacy)\b)(?=.*\b(?:kewirausahaan|wirausaha|entrepreneurship|entrepreneur)\b)/iu' => 'kewirausahaan ekonomi literasi keuangan',
        '/\b(?:fintech|qris|pembayaran digital|technology acceptance model)\b/iu' => 'adopsi teknologi fintech transformasi digital',
        '/\b(?:wakaf|zakat|akuntansi syariah|perbankan syariah)\b/iu' => 'akuntansi syariah zakat wakaf',
        '/\b(?:etika bisnis|reputasi perusahaan|tanggung jawab sosial|csr)\b/iu' => 'manajemen risiko etika bisnis reputasi perusahaan',
        '/\b(?:otonomi daerah|kewenangan|hukum tata negara|pemerintahan daerah)\b/iu' => 'hukum tata negara otonomi daerah kewenangan konstitusi',
        '/\b(?:sejarah|filsafat|linguistik)\b/iu' => 'sosial sosiologi antropologi budaya sejarah',
    ];

    private const ROUTING_PRIORITIES = [
        '/\b(?:nanopartikel|fotokatalis)\b/iu' => ['teknik', 'kimia', 'fisika'],
        '/\b(?:fintech|qris|pembayaran digital|technology acceptance model)\b/iu' => ['adopsi teknologi', 'fintech', 'transformasi digital'],
        '/\b(?:long short.?term memory|lstm|deep learning|machine learning|neural network)\b/iu' => ['machine learning', 'deep learning'],
        '/\b(?:agile|scrum|perangkat lunak|software|sdlc)\b/iu' => ['rekayasa perangkat lunak', 'usability'],
        '/\b(?:anak usia dini|paud|kecerdasan sosial|permainan tradisional)\b/iu' => ['paud', 'pendidikan anak usia dini', 'pendidikan karakter'],
        '/\b(?:ekspansi|bisnis internasional|manajemen strategis|keunggulan kompetitif)\b/iu' => ['manajemen strategis', 'bisnis internasional', 'keunggulan kompetitif'],
        '/\b(?:etika bisnis|reputasi perusahaan|tanggung jawab sosial|csr)\b/iu' => ['etika bisnis', 'reputasi perusahaan', 'manajemen risiko'],        '/\b(?:otonomi daerah|kewenangan|hukum tata negara|pemerintahan daerah)\b/iu' => ['hukum tata negara', 'konstitusi', 'otonomi daerah'],
        '/\b(?:sejarah|filsafat|linguistik)\b/iu' => ['sejarah', 'sosiologi', 'antropologi'],
        '/\b(?:self.esteem|prososial|self.efficacy|efikasi)\b/iu' => ['psikologi', 'perilaku prososial', 'kesehatan mental'],
        '/\b(?:kepuasan pelanggan|loyalitas|minat beli|brand image)\b/iu' => ['kepuasan konsumen', 'loyalitas pelanggan', 'minat beli'],
        '/\b(?:wacana kritis|framing|pemberitaan)\b/iu' => ['komunikasi', 'framing berita'],
        '/\b(?:audit quality|earnings management|kualitas audit)\b/iu' => ['kualitas audit'],
        '/\b(?:pengentasan kemiskinan|kemiskinan)\b/iu' => ['kemiskinan'],
        '/\b(?:rancang bangun|aplikasi|android)\b/iu' => ['sistem informasi', 'rekayasa perangkat lunak'],
        '/\b(?:cybercrime|kejahatan siber|keamanan siber|cybersecurity)\b/iu' => ['keamanan siber', 'keamanan informasi', 'cybersecurity'],
        '/\b(?:kepala sekolah|disiplin guru)\b/iu' => ['kebijakan pendidikan', 'kurikulum'],
        '/\b(?:gizi|balita)\b/iu' => ['edukasi gizi', 'penyuluhan kesehatan'],
        '/\b(?:terapi|pasien|pra-operasi)\b/iu' => ['kesehatan klinis', 'keperawatan'],
        '/\b(?:pupuk|kompos|padi|beton|kuat tekan)\b/iu' => ['teknik sipil', 'pertanian'],
    ];

    private const JOURNAL_TYPO_STOPWORDS = [
        'ada', 'aku', 'apa', 'atau', 'buat', 'dan', 'dari', 'di', 'dong', 'ini', 'itu',
        'iya', 'kak', 'kakak', 'kalau', 'karena', 'ke', 'kok', 'mau', 'nya', 'saja',
        'saya', 'sih', 'sudah', 'ya', 'yang',
        'sma', 'smk', 'smp', 'sd', 'mi', 'mts', 'ma', 'pt', 'cv', 'ud',
        'dll', 'dsb', 'uu', 'pp', 'ri', 'pns', 'tni', 'polri', 'cek',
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
                && ! in_array(TextNormalizer::normalize((string) $entry->journal_code), ['singkatan', 'no', 'nomor'], true)
                && $entry->journal_name)
            ->sortByDesc(fn (KnowledgeBase $entry): int => mb_strlen(trim((string) $entry->journal_name)))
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

    public function findJournalCodeInEntries(Collection $entries, string $message): ?string
    {
        $tokens = TextNormalizer::tokens($message);

        return $entries
            ->first(function (KnowledgeBase $entry) use ($tokens): bool {
                $code = TextNormalizer::normalize((string) $entry->journal_code);

                return $code !== '' && $code !== 'all' && in_array($code, $tokens, true);
            })
            ?->journal_code;
    }

    public function requestedSintaRank(string $message): ?string
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/\b(?:non[\s-]*sinta|tanpa\s+sinta|belum\s+sinta)\b/iu', $text)) {
            return 'Non Sinta';
        }

        return preg_match('/\bsinta\s*([1-6])\b/iu', $text, $match)
            ? 'SINTA '.(int) $match[1]
            : null;
    }

    public function isSintaJournalSearch(string $message): bool
    {
        return $this->requestedSintaRank($message) !== null;
    }

    public function isSintaListRequest(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\b(?:sebutkan|sebut|daftar|list|tampilkan|kasih|beri|minta)\b/u', $text)
            || (bool) preg_match('/\b(?:apa\s*(?:aja|saja)|semua|seluruh|aja)\b/u', $text);
    }

    public function journalsBySintaRank(Collection $entries, Collection $journals, string $rank): Collection
    {
        return $journals
            ->filter(fn (KnowledgeBase $journal): bool => $this->sintaRankFact($entries, (string) $journal->journal_code) === $rank)
            ->values();
    }

    public function sintaFieldReply(Collection $matches, string $rank, string $field): string
    {
        if ($matches->isEmpty()) {
            return "Aku belum menemukan jurnal {$rank} yang sesuai untuk bidang {$field} di data yang tersedia, Kak.";
        }

        $lines = $matches
            ->map(fn (KnowledgeBase $journal): string => '• '.$journal->journal_code.' — '.$journal->journal_name)
            ->implode("\n");

        return "Untuk bidang {$field}, jurnal {$rank} yang cocok:\n{$lines}\n\nStatus mengikuti data yang tersedia. Periode akreditasi bisa dikonfirmasi ke penerbit.";
    }

    public function sintaListReply(Collection $journals, string $rank): string
    {
        if ($journals->isEmpty()) {
            return "Belum ada jurnal {$rank} di data yang tersedia, Kak.";
        }

        $sections = $journals
            ->groupBy(fn (KnowledgeBase $journal): string => $journal->portal ?: 'Lainnya')
            ->map(function (Collection $items, string $portal): string {
                $lines = $items
                    ->map(fn (KnowledgeBase $journal): string => '- '.$journal->journal_code.' - '.$journal->journal_name)
                    ->implode("\n");

                return "*{$portal} ({$items->count()})*\n{$lines}";
            })
            ->implode("\n\n");

        return "Jurnal {$rank} yang ada di data kami ({$journals->count()}):\n\n{$sections}\n\nStatus mengikuti data yang tersedia. Periode akreditasi bisa dikonfirmasi ke penerbit.";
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

    public function byField(Collection $entries, Collection $journals, string $message, ?string $preferredCode = null): Collection
    {
        $text = TextNormalizer::normalize($message);
        $tokens = $this->fieldTokens($text);

        foreach (self::ROUTING_ALIASES as $pattern => $aliases) {
            if (preg_match($pattern, $text)) {
                $tokens = array_merge($tokens, $this->fieldTokens($aliases));
            }
        }

        $tokens = array_values(array_unique(array_merge($tokens, $this->synonyms($tokens))));

        if ($tokens === []) {
            return collect();
        }

        $allowCommunity = $this->hasCommunityCue($text);

        $focus = $entries
            ->whereIn('category', ['fokus_scope', 'profil'])
            ->where('journal_code', '!=', 'ALL')
            ->filter(fn (KnowledgeBase $entry): bool => $allowCommunity
                || ! $this->isCommunityJournal($entry->journal_code, $entry->journal_name));

        $scores = [];
        $matched = [];
        $nameMatches = [];

        foreach ($journals as $journal) {
            if (! $allowCommunity && $this->isCommunityJournal($journal->journal_code, $journal->journal_name)) {
                continue;
            }

            $name = mb_strtolower($journal->journal_name.' '.$journal->journal_code, 'UTF-8');

            foreach ($tokens as $token) {
                if ($this->matchesToken($name, $token)) {
                    $nameMatches[$journal->journal_code] = true;
                    break;
                }
            }
        }

        foreach ($focus as $entry) {
            $code = (string) $entry->journal_code;
            $haystack = mb_strtolower(($entry->answer ?? '').' '.($entry->keywords ?? ''), 'UTF-8');
            $haystack = str_replace(
                array_filter([
                    mb_strtolower(trim((string) $entry->journal_name), 'UTF-8'),
                    mb_strtolower(trim($code), 'UTF-8'),
                ]),
                ' ',
                $haystack,
            );

            foreach ($tokens as $token) {
                if (isset($matched[$code][$token])) {
                    continue;
                }

                if ($this->matchesToken($haystack, $token)) {
                    $matched[$code][$token] = true;
                    $scores[$code] = ($scores[$code] ?? 0) + 1;
                }
            }
        }

        foreach (array_keys($nameMatches) as $code) {
            $scores[$code] = ($scores[$code] ?? 0) + 2;
        }

        if ($scores === []) {
            return collect();
        }

        // Ambil jurnal dengan bukti terkuat, plus satu tingkat di bawahnya
        // supaya follow-up "yang lain" masih punya alternatif yang masuk akal.
        $best = max($scores);
        $floor = max(1, $best - 1);
        $codes = array_keys(array_filter($scores, fn (int $score): bool => $score >= $floor));

        return $journals
            ->whereIn('journal_code', $codes)
            ->sortBy(fn (KnowledgeBase $journal): string => ($preferredCode !== null && $journal->journal_code === $preferredCode ? '0' : '1')
                .str_pad((string) (999 - ($scores[$journal->journal_code] ?? 0)), 3, '0', STR_PAD_LEFT)
                .$journal->journal_code)
            ->values();
    }

    /** @return array<int, string> */
    private function fieldTokens(string $text): array
    {
        $text = TextNormalizer::normalize($text);
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokens = [];

        foreach ($words as $word) {
            if (in_array($word, self::SHORT_TOKENS, true)) {
                $tokens[$word] = true;

                continue;
            }

            if (mb_strlen($word, 'UTF-8') < 4
                || in_array($word, self::GENERIC_TOKENS, true)
                || in_array($word, self::FIELD_STOPWORDS, true)) {
                continue;
            }

            $tokens[$word] = true;
        }

        return array_keys($tokens);
    }

    private function hasCommunityCue(string $text): bool
    {
        return (bool) preg_match(self::COMMUNITY_CUE, $text);
    }

    private function isCommunityJournal(?string $code, ?string $name = null): bool
    {
        if (in_array(strtoupper(trim((string) $code)), self::COMMUNITY_CODES, true)) {
            return true;
        }

        $name = mb_strtolower((string) $name, 'UTF-8');

        return str_contains($name, 'community service') || str_contains($name, 'pengabdian');
    }

    public function isFieldOnly(string $message): bool
    {
        $tokens = array_values(array_filter(
            TextNormalizer::tokens($message),
            fn (string $token): bool => ! in_array($token, self::GENERIC_TOKENS, true),
        ));

        return count($tokens) <= 4;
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

    public function hasScheduleConflict(Collection $entries, KnowledgeBase $journal): bool
    {
        return $entries->contains(function (KnowledgeBase $entry) use ($journal): bool {
            if ($entry->journal_code !== $journal->journal_code
                || ! in_array($entry->category, ['frekuensi', 'bulan_terbit', 'waktu_terbit'], true)
                || in_array($entry->verification_status, ['terverifikasi', 'terverifikasi_dari_pengumuman'], true)) {
                return false;
            }

            return (bool) preg_match(
                '/\b(?:dua versi|beda|berbeda|tidak konsisten|tertukar)\b/iu',
                (string) $entry->answer,
            );
        });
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
            ->groupBy(fn (KnowledgeBase $entry): string => trim((string) $entry->portal) ?: 'Lainnya');

        if ($groups->isEmpty()) {
            return ['Aku belum punya daftar APC per jurnalnya, kak. Tanya langsung ke pengelola jurnal aja.'];
        }

        $parts = [];

        foreach ($groups as $portal => $journals) {
            $lines = $journals->map(function (KnowledgeBase $entry): string {
                $price = $this->priceFrom((string) $entry->answer);

                return '• '.$entry->journal_code.' — '.$entry->journal_name.': '.($price ?? 'belum tercatat');
            })->implode("\n");

            $prefix = $parts === [] ? "Ini daftar APC tiap jurnal, Kak.\n\n" : '';
            $parts[] = $prefix.'*'.$portal."*\n".$lines;
        }

        $last = array_key_last($parts);
        $parts[$last] .= "\n\nNominal bisa berubah. Kalau ada jurnal tertentu yang mau dicek, sebut kodenya ya, kak.";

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
            return ['Aku belum punya daftar APC per jurnalnya, kak.'];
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
                ."\n\nAku pisahkan karena kursnya berubah-ubah. Nominal bisa berubah, kak.";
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
            return ['USD', $this->toNumber($match[1], 'USD')];
        }

        if (preg_match('/\bRp\s?([\d.,]+)/u', $text, $match)) {
            return ['IDR', $this->toNumber($match[1], 'IDR')];
        }

        return null;
    }

    private function toNumber(string $value, string $currency): float
    {
        $value = preg_replace('/[^\d.,]/', '', $value) ?? '';

        if ($currency === 'USD') {
            return (float) str_replace(',', '', $value);
        }

        return (float) str_replace(',', '.', str_replace('.', '', $value));
    }

    private function formatPrice(string $currency, float $amount): string
    {
        $decimals = $currency === 'USD' && floor($amount) !== $amount ? 2 : 0;

        return ($currency === 'USD' ? 'USD ' : 'Rp ').number_format($amount, $decimals, ',', '.');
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

        return "Ini link portalnya, kak:\n\n".implode("\n", array_unique($lines))
            ."\n\nMau aku arahkan ke jurnal tertentu juga?";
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
                'Fokus' => $this->focusSnippet($entries, $code),
                'Bahasa' => $this->languageFact($entries, $code),
                'APC' => $this->priceFrom((string) $this->journalEntry($entries, $code, ['apc'])?->answer),
                'Status' => $this->sintaFact($entries, $code),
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

        return "Ini perbandingan singkatnya, kak:\n\n".implode("\n\n", $blocks)
            ."\n\nKalau ada judul atau abstrak, kirim ya. Aku bantu cek mana yang paling sesuai dengan fokus naskahnya.";
    }

    public function comparisonWithoutTitleReply(Collection $entries, Collection $journals, array $codes): string
    {
        $lines = collect(array_slice($codes, 0, 3))
            ->map(function (string $code) use ($entries, $journals): ?string {
                if ($journals->firstWhere('journal_code', $code) === null) {
                    return null;
                }

                $focus = $this->shortFocusSnippet($entries, $code);

                return $focus === '' ? $code : $code.' berfokus pada '.$focus;
            })
            ->filter()
            ->implode("\n");

        if ($lines === '') {
            return $this->clarifyJournalReply();
        }

        return "Perbandingan umum:\n{$lines}\n\nSudah ada judulnya, Kak? Kirim, biar aku bantu pilih yang paling sesuai.";
    }

    public function titleRecommendationReply(Collection $entries, Collection $journals, Collection $matches, string $userMessage = ''): string
    {
        $best = $matches->first();

        if ($best === null) {
            return $this->clarifyJournalReply();
        }

        $hasQuotedTitle = $this->hasQuotedArticleTitle($userMessage);

        if (! $this->isArticleTitle($userMessage) && ! $hasQuotedTitle) {
            return ConversationFlow::articleTitleQuestionReply();
        }

        $focus = $this->shortFocusSnippet($entries, $best->journal_code);

        $reply = 'Untuk topik itu, '.$best->journal_code.' paling pas'
            .($focus !== '' ? ' karena fokusnya '.$focus : '')
            .'.';
        $language = $this->languageFact($entries, $best->journal_code);

        if ($language === 'Inggris') {
            $reply .= ' Naskahnya wajib berbahasa Inggris.';
        } elseif ($language !== null && $language !== 'belum tercatat') {
            $reply .= " Naskah bisa berbahasa {$language}.";
        } elseif ($language === 'belum tercatat' || $language === null) {
            $reply .= " Bahasa naskah {$best->journal_code} belum tercatat; aku konfirmasi dulu ke tim.";
        }

        return $reply;
    }

    public function titleComparisonReply(
        Collection $entries,
        Collection $journals,
        array $comparisonCodes,
        Collection $matches,
    ): string {
        $codes = array_slice(array_values(array_unique($comparisonCodes)), 0, 3);
        $best = $matches->first();

        if ($best === null) {
            return 'Dari judul itu belum cukup untuk memilih antara '.implode(' dan ', $codes)
                .'. Boleh kirim abstrak atau tujuan penelitiannya?';
        }

        $bestFocus = $this->shortFocusSnippet($entries, $best->journal_code);
        $reply = 'Dari judul itu, '.$best->journal_code.' lebih sesuai'
            .($bestFocus !== '' ? ' karena fokusnya '.$bestFocus : '')
            .'.';

        $otherCode = collect($codes)->first(fn (string $code): bool => $code !== $best->journal_code);
        $otherFocus = $otherCode !== null ? $this->shortFocusSnippet($entries, $otherCode) : '';

        if ($otherCode !== null && $otherFocus !== '') {
            $reply .= ' '.$otherCode.' lebih fokus pada '.$otherFocus.'.';
        }

        $language = $this->languageFact($entries, $best->journal_code);

        if ($language === 'Inggris') {
            $reply .= ' Naskah wajib berbahasa Inggris.';
        } elseif ($language !== null && $language !== 'belum tercatat') {
            $reply .= " Naskah bisa berbahasa {$language}.";
        } elseif ($language === 'belum tercatat') {
            $reply .= " Ketentuan bahasa {$best->journal_code} belum tercatat; aku konfirmasi dulu ke tim.";
        }

        return $reply;
    }

    public function isPublisherQuestion(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\b(?:eastasouth|west\s*science|westscience)\b/u', $text)
            && (bool) preg_match('/\b(?:apa itu|itu apa|tentang|profil|pengertian|siapa)\b/u', $text)
            && ! (bool) preg_match('/\bjurnal\b/u', $text);
    }

    public function isPriceQuestion(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/\bharga\s+(?:saham|pasar|jual|beli|pokok|produk|barang|rumah|emas|tiket|obat)\b/u', $text)) {
            return false;
        }

        if (preg_match('/\b(?:luar negeri|internasional|asing|foreign)\b/u', $text)) {
            return false;
        }

        return (bool) preg_match('/\b(?:harga|biaya|tarif|apc|bayar|pembayaran)\w*\b/u', $text)
            || (bool) preg_match('/\bfasttrack\b|\bfast\s+track\b/u', $text);
    }

    /**
     * @return array<int, string>
     */
    public function categoryIntent(string $message): array
    {
        $text = TextNormalizer::normalize($message);

        $map = [
            '/\b(?:fokus|scope|ruang lingkup|bidang kajian|cakupan)\w*\b/u' => ['fokus_scope'],
            '/\bsinta\w*\b/u' => ['sinta'],
            '/\bbahasa\w*\b/u' => ['bahasa'],
            '/\b(?:pedoman|panduan|author guideline|guideline)\w*\b/u' => ['pedoman'],
            '/\b(?:lama review|durasi review|waktu review|berapa lama review)\w*\b/u' => ['lama_review'],
            '/\b(?:butuh|perlu|memakan|berapa)\s+lama\b|\blama\s+(?:review|terbit|proses|publikasi)\w*/u' => ['lama_review', 'review'],
            '/\b(?:review\s+(?:article|artikel)|(?:article|artikel)\s+review)\b/u' => ['jenis_artikel', 'kesesuaian_naskah'],
            '/\b(?:review\w*|peer\s*review|reviewer\w*)\b/u' => ['review', 'lama_review'],
            '/\b(?:arsip\w*|back issue|edisi lama|volume|vol\.?|nomor\s+terbit|nomor\s+issue)\b/u' => ['arsip'],
            '/\b(?:bulan\s+terbit\w*|jadwal\s+terbit\w*|kapan\s+terbit\w*|terbitnya|edisi\s+(?:bulan|apa|kapan|berapa)|bulan\s+(?:apa|berapa))\b/u' => ['bulan_terbit', 'waktu_terbit'],
            '/\b(?:abstrak|abstract)\w*\b/u' => ['abstrak'],
            '/\b(?:l[ie]s\w*n\w*|licen[cs]\w*|hak cipta|copyright)\b/u' => ['lisensi'],
            '/\b(?:kontak|email|e-mail|redaksi)\w*\b/u' => ['kontak'],
            '/\btemplate\w*\b/u' => ['template'],
            '/\b(?:akun|login|ojs|lupa password)\w*\b/u' => ['akun_ojs'],
            '/\b(?:submission|submit|kirim naskah|unggah naskah)\w*\b/u' => ['submission'],
            '/\b(?:biaya|tarif|apc|bayar|pembayaran)\w*\b.{0,30}\b(?:luar negeri|internasional|asing|foreign)\b/u' => ['biaya_internasional'],
            '/\b(?:luar negeri|internasional|asing|foreign)\b.{0,30}\b(?:biaya|tarif|apc|bayar|pembayaran)\w*\b/u' => ['biaya_internasional'],
            '/\b(?:apc|biaya|tarif|bayar|pembayaran|fasttrack)\w*\b/u' => ['apc', 'biaya_pembayaran', 'biaya_submission', 'fasttrack'],
            '/\b(?:p\s*-?\s*issn|pissn)\b/u' => ['pissn'],
            '/\b(?:e\s*-?\s*issn|eissn)\b/u' => ['eissn'],
            '/\bissn\b/u' => ['pissn', 'eissn'],
            '/\b(?:batas|panjang naskah|jumlah kata|jumlah karakter)\w*\b/u' => ['batas_naskah'],
            '/\b(?:kesesuaian|artikel seperti apa|jenis artikel)\w*\b/u' => ['kesesuaian_naskah', 'jenis_artikel'],
            '/\b(?:open access|akses terbuka|akses gratis|free access|dibaca gratis|baca gratis|gratis\s+(?:di)?baca)\b/u' => ['open_access'],
            '/\b(?:similarity|similari\w*|tur[nit][a-z]*n[a-z]*|tunr[a-z]*n[a-z]*|plagia\w*)\b/u' => ['similarity'],
            '/\b(?:frekuensi|jumlah terbit|berapa kali terbit)\w*\b/u' => ['frekuensi', 'jumlah_terbit'],
            '/\b(?:editorial|dewan editor)\w*\b/u' => ['editorial'],
            '/\b(?:ref\w*si|daftar pustaka|gaya sitasi)\b/u' => ['referensi'],
            '/\b(?:gratis|berbayar|bebas biaya)\w*\b/u' => ['biaya_submission', 'biaya_pembayaran', 'apc', 'ringkasan_apc'],
            '/\b(?:nama jurnal|kepanjangan|singkatan|akronim)\w*\b/u' => ['nama_jurnal'],
            '/\b(?:link|tautan|website|url)\w*\b/u' => ['link'],
        ];

        $categories = [];

        foreach ($map as $pattern => $values) {
            if (preg_match($pattern, $text)) {
                $categories = array_merge($categories, $values);
            }
        }

        foreach (preg_split('/[^a-z]+/', $text) ?: [] as $word) {
            $length = mb_strlen($word);

            if ($length >= 6 && levenshtein($word, 'template') <= 2) {
                $categories[] = 'template';
            }

            $base = preg_replace('/(?:nya|kah|lah)$/', '', $word) ?? $word;
            $looksLikeAcronymQuestion = (str_starts_with($base, 'k') && levenshtein($base, 'kepanjangan') <= 3)
                || ($length >= 8 && str_starts_with($word, 'singk'))
                || ($length >= 7 && levenshtein($word, 'akronim') <= 2);

            if ($looksLikeAcronymQuestion) {
                $categories[] = 'nama_jurnal';
            }
        }

        if (in_array('open_access', $categories, true)
            && ! preg_match('/\b(?:apc|biaya|tarif|bayar|pembayaran|fasttrack)\w*\b/u', $text)) {
            $categories = array_values(array_diff($categories, [
                'biaya_submission', 'biaya_pembayaran', 'apc', 'ringkasan_apc',
            ]));
        }

        return array_values(array_unique($categories));
    }

    public function isConfusionQuestion(string $message): bool
    {
        return (bool) preg_match('/\b(?:bingung|bantu pilih|bantu carikan|saran|rekomendasi|pilihkan|bantu arahkan)\b/u', TextNormalizer::normalize($message));
    }

    public function isAlternativeRequest(string $message): bool
    {
        return (bool) preg_match(
            '/^(?:yang lain|lainnya|alternatif lain|pilihan lain|ada yang lain|ada alternatif lain)(?:\s+(?:kak|ya|dong|sih))?$/u',
            TextNormalizer::normalize($message),
        );
    }

    public function isContactQuestion(string $message): bool
    {
        return (bool) preg_match('/\b(?:kontak|contact|hubungi|menghubungi|email|editor)\b/u', TextNormalizer::normalize($message));
    }

    public function isComparisonQuestion(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\b(?:perbedaan|beda|bandingkan|banding|vs|versus|lebih bagus|lebih cocok)\b/u', $text)
            || (bool) preg_match('/\b(?:tadi katanya|kok sekarang|yang benar|mana yang benar)\b/u', $text);
    }

    public function isOffTopic(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/\b(?:jurnal|naskah|artikel|scope|ruang lingkup|sesuai|cocok|relevan|publish|publikasi|submit|terbit|edisi)\b/u', $text)) {
            return false;
        }

        return (bool) preg_match('/\b(?:seblak|sepatu|baju|makanan|nasi|bakso|mie|kopi|cuaca|hujan|politik|pemilu|presiden|artis|film|lagu|game|motor|mobil|jodoh|pacar|pinjol|utang|resep|diet|skincare|bitcoin|kripto|crypto|ethereum)\b/u', $text);
    }

    public function isLanguageRequirementQuestion(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\b(?:harus|wajib|perlu)\b[^?]{0,40}\bbahasa\b/u', $text)
            || (bool) preg_match('/\bbahasa\s+apa\b/u', $text);
    }

    public function languagePolicyReply(Collection $entries, string $code): ?string
    {
        $language = $this->languageFact($entries, $code);

        if ($language === 'Inggris') {
            return "Untuk {$code}, judul dan isi naskah wajib berbahasa Inggris.";
        }

        if ($language === 'Indonesia') {
            return "Untuk {$code}, bahasa naskah yang tercatat adalah Bahasa Indonesia. Tetap ikuti template jurnalnya ya, Kak.";
        }

        if (in_array($language, ['Indonesia atau Inggris', 'Inggris atau Indonesia', 'Indonesia dan Inggris', 'Inggris dan Indonesia'], true)) {
            return "Untuk {$code}, naskah bisa berbahasa Indonesia atau Inggris. Tetap ikuti template jurnalnya ya, Kak.";
        }

        return null;
    }

    public function isScopeQuestion(string $message): bool
    {
        return (bool) preg_match('/\b(?:scope|ruang lingkup|sesuai|cocok|relevan)\b/u', TextNormalizer::normalize($message));
    }

    public function isArticleTitle(string $message): bool
    {
        $text = TextNormalizer::normalize($message);
        $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($this->isComparisonQuestion($text)) {
            return false;
        }

        if ($this->hasQuotedArticleTitle($message)) {
            return true;
        }

        if (count($words) < 6 || mb_strlen($text) < 40) {
            return false;
        }

        if (preg_match('/\b(?:berapa|bagaimana|gimana|cara|apakah|apa|kapan|dimana|di mana|siapa|mengapa|kenapa|boleh|bisa)\b/u', $text)) {
            return false;
        }

        return true;
    }

    private function hasQuotedArticleTitle(string $message): bool
    {
        return (bool) preg_match('/\bjudul\b[^"“]{0,40}["“][^"”]{20,}["”]/iu', $message);
    }

    /**
     * Deteksi judul yang ditulis dengan huruf kapital di awal kata
     * (mis. "Ancaman Cybercrime dan Pentingnya Literasi Digital").
     */
    public function isTitleCased(string $message): bool
    {
        $words = preg_split('/\s+/u', trim($message), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) < 4) {
            return false;
        }

        $lowercaseConnectives = [
            'dan', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'yang', 'atau',
            'dalam', 'the', 'of', 'and', 'in', 'on', 'for', 'to', 'a', 'an',
        ];

        $significant = 0;
        $capitalized = 0;

        foreach ($words as $word) {
            $clean = preg_replace('/[^\pL]/u', '', $word) ?? '';
            $lower = mb_strtolower($clean, 'UTF-8');

            if ($clean === '' || in_array($lower, $lowercaseConnectives, true)) {
                continue;
            }

            $significant++;

            if (mb_strtoupper(mb_substr($clean, 0, 1), 'UTF-8') === mb_substr($clean, 0, 1)) {
                $capitalized++;
            }
        }

        return $significant >= 4 && ($capitalized / $significant) >= 0.75;
    }

    public function isConversationalCategory(?string $category): bool
    {
        $category = (string) $category;

        return in_array($category, self::CONVERSATIONAL_CATEGORIES, true)
            || str_starts_with($category, 'sapaan');
    }

    public function isRoutingCandidate(string $message): bool
    {
        $text = mb_strtolower(trim($message), 'UTF-8');
        $words = preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($words) < 5) {
            return false;
        }

        if (preg_match('/\b(?:berapa|biaya|apc|sinta|issn|jadwal|kapan|bagaimana|gimana|cara|apakah|boleh|bisa|link|alamat|kontak|email|template|format|review|turnitin|similarity)\b/u', $text)) {
            return false;
        }

        return (bool) preg_match('/\b(?:pengaruh|analisis|penerapan|sistem|pertanggungjawaban|peran|strategi|dampak|rancang|hubungan|penyuluhan|perlindungan|implementasi|evaluasi|pengembangan|perancangan|model|prediksi|deteksi|klasifikasi|studi|the effect|the impact|inflation|deep learning|audit quality|employer branding|beban kerja|stres|perawat|kepuasan pelanggan|loyalitas|literasi keuangan|media sosial|minat beli|tax avoidance|nilai perusahaan|likuiditas|leverage|harga saham|self efficacy|efikasi|kecemasan|beton|kuat tekan|pupuk|kompos|padi|terapi|pasien|klinis|keperawatan|diabetes|melitus|nanopartikel|fotokatalis|adopsi|fintech|qris|akuntabilitas|etika|reputasi|otonomi|kewenangan|sejarah|self.esteem|prososial|artificial intelligence|kecerdasan buatan|machine learning|blockchain|data pribadi|keamanan data|keamanan siber|cybersecurity|teknologi digital|transformasi digital|era digital|dunia digital|digitalisasi|big data|internet of things)\b/u', $text);
    }

    public function routingEntry(Collection $entries, string $message): ?KnowledgeBase
    {
        $routing = $entries->where('category', 'routing_topik')->values();

        if ($routing->isEmpty()) {
            return null;
        }

        foreach (self::ROUTING_PRIORITIES as $pattern => $phrases) {
            if (! preg_match($pattern, $message)) {
                continue;
            }

            $subset = $routing->filter(function (KnowledgeBase $entry) use ($phrases): bool {
                $haystack = mb_strtolower(($entry->question ?? '').' '.($entry->keywords ?? ''), 'UTF-8');

                foreach ($phrases as $phrase) {
                    if (str_contains($haystack, $phrase)) {
                        return true;
                    }
                }

                return false;
            })->values();

            if ($subset->isNotEmpty()) {
                $routing = $subset;

                break;
            }
        }

        $query = $message;

        foreach (self::ROUTING_ALIASES as $pattern => $phrase) {
            if (preg_match($pattern, $message)) {
                $query .= ' '.$phrase;
            }
        }

        $ranked = (new KnowledgeMatcher)->rank($query, $routing);

        if ($ranked === [] || $ranked[0]->score < 0.6) {
            return null;
        }

        return $ranked[0]->entry;
    }

    private function languageFact(Collection $entries, string $code): ?string
    {
        $text = Humanizer::cleanAnswer((string) $this->journalEntry($entries, $code, ['bahasa'])?->answer);

        if ($text === '') {
            $generalLanguage = $entries->first(function (KnowledgeBase $entry) use ($code): bool {
                $journalNames = TextNormalizer::normalize((string) $entry->journal_name);
                $journalCode = TextNormalizer::normalize($code);

                return $entry->journal_code === 'ALL'
                    && $entry->category === 'bahasa'
                    && preg_match('/\b'.preg_quote($journalCode, '/').'\b/u', $journalNames)
                    && str_contains(
                        TextNormalizer::normalize((string) $entry->answer),
                        'jurnal lain umumnya boleh bahasa indonesia atau inggris',
                    );
            });

            return $generalLanguage !== null ? 'Indonesia atau Inggris' : null;
        }

        $text = preg_replace('~https?://\S+~iu', '', $text) ?? $text;
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? $text);

        if (preg_match('/\b(?:belum|tidak)\s+(?:menyebut|dapat dipastikan|terverifikasi|tercatat|ada)\b/iu', $text)) {
            return 'belum tercatat';
        }

        if (preg_match('/\b(?:Bahasa\s+)?(Indonesia\s+(?:dan|atau|maupun)\s+Inggris|Inggris\s+(?:dan|atau|maupun)\s+Indonesia)\b/iu', $text, $match)) {
            return $match[1];
        }

        if (preg_match('/\bBahasa\s+(Indonesia|Inggris)\b/iu', $text, $match)) {
            return $match[1];
        }

        if (preg_match('/\b(Indonesia|Inggris)\b/iu', $text, $match)) {
            return $match[1];
        }

        return 'belum tercatat';
    }

    private function sintaRankFact(Collection $entries, string $code): ?string
    {
        $fact = $this->sintaFact($entries, $code);

        if ($fact === null) {
            return null;
        }

        if (preg_match('/\bnon[\s-]*sinta\b/iu', $fact)) {
            return 'Non Sinta';
        }

        return preg_match('/\bsinta\s?([1-6])\b/iu', $fact, $match)
            ? 'SINTA '.(int) $match[1]
            : null;
    }

    private function sintaFact(Collection $entries, string $code): ?string
    {
        $text = Humanizer::cleanAnswer((string) $this->journalEntry($entries, $code, ['status_jurnal', 'sinta'])?->answer);
        $rank = null;

        if (preg_match('/\bnon[\s-]*sinta\b/iu', $text)) {
            $rank = 'Non Sinta';
        } elseif (preg_match('/\bsinta\s?([1-6])\b/iu', $text, $match)) {
            $rank = 'SINTA '.(int) $match[1];
        }

        $level = preg_match('/\b(nasional|internasional)\b/iu', $text, $match) ? ucfirst(mb_strtolower($match[1])) : null;

        return $rank !== null
            ? ($level !== null ? $level.', ' : '').$rank
            : $level;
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

        $entry ??= $entries->first(fn (KnowledgeBase $item): bool => $item->journal_code === $code
            && $item->category === 'profil');

        if ($entry === null) {
            $journal = $entries->first(fn (KnowledgeBase $item): bool => $item->journal_code === $code);
            $journalName = TextNormalizer::normalize((string) $journal?->journal_name);

            $entry = $entries->first(function (KnowledgeBase $item) use ($code, $journalName): bool {
                if ($item->journal_code !== 'ALL' || $item->category !== 'profil') {
                    return false;
                }

                return ($journalName !== ''
                        && TextNormalizer::normalize((string) $item->journal_name) === $journalName)
                    || preg_match('/\b'.preg_quote(TextNormalizer::normalize($code), '/').'\b/u', TextNormalizer::normalize((string) $item->answer));
            });
        }

        if ($entry === null) {
            return '';
        }

        $text = Humanizer::cleanAnswer((string) $entry->answer);
        if ($entry->category === 'profil'
            && preg_match('/\bfokusnya\s+([^.!?]+)/iu', $text, $match)) {
            $text = $match[1];
        }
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

    private function shortFocusSnippet(Collection $entries, string $code): string
    {
        $focus = $this->focusSnippet($entries, $code);
        $focus = preg_split('/[,;:]|\btermasuk\b/iu', $focus, 2)[0] ?? $focus;
        $focus = trim($focus, " \t\n\r\0\x0B.");

        if (mb_strlen($focus) <= 65) {
            return $focus;
        }

        $focus = mb_substr($focus, 0, 62);

        return (preg_replace('/\s+\S*$/u', '', $focus) ?? $focus).'...';
    }

    private function clarifyJournalReply(): string
    {
        return 'Boleh sebut nama jurnal atau bidang artikelnya, kak? Nanti aku arahkan ke jurnal yang paling pas.';
    }

    private function synonyms(array $tokens): array
    {
        $map = [
            'manajemen' => ['management'],
            'management' => ['manajemen'],
            'bisnis' => ['business'],
            'business' => ['bisnis', 'usaha'],
            'hukum' => ['law'],
            'law' => ['hukum'],
            'komputer' => ['computer'],
            'computer' => ['komputer'],
            'sistem' => ['system'],
            'system' => ['sistem'],
            'informasi' => ['information'],
            'information' => ['informasi'],
            'teknologi' => ['technology'],
            'technology' => ['teknologi'],
            'keuangan' => ['finance', 'financial'],
            'finance' => ['keuangan'],
            'financial' => ['keuangan'],
            'akuntansi' => ['accounting'],
            'accounting' => ['akuntansi'],
            'akuntans' => ['accounting'],
            'ekonomi' => ['economic', 'economics'],
            'economic' => ['ekonomi'],
            'economics' => ['ekonomi'],
            'entrepreneurship' => ['kewirausahaan', 'usaha'],
            'entrepreneur' => ['kewirausahaan', 'usaha'],
            'marketing' => ['pemasaran'],
            'pendidikan' => ['education'],
            'education' => ['pendidikan'],
            'sosial' => ['social'],
            'social' => ['sosial'],
            'humaniora' => ['humanities'],
            'humanities' => ['humaniora'],
            'pengabdian' => ['community'],
            'masyarakat' => ['community'],
            'kecerdasan' => ['intelligence'],
            'intelligence' => ['kecerdasan'],
            'buatan' => ['artificial'],
            'artificial' => ['kecerdasan'],
            'psikologi' => ['psychology'],
            'psychology' => ['psikologi'],
            'kesehatan' => ['health', 'medical'],
            'health' => ['kesehatan'],
            'medical' => ['kesehatan'],
            'keperawatan' => ['nursing'],
            'nursing' => ['keperawatan'],
            'pertanian' => ['agriculture'],
            'agriculture' => ['pertanian'],
            'komunikasi' => ['communication'],
            'communication' => ['komunikasi'],
            'blockchain' => ['komputer', 'data'],
            'cyber' => ['komputer', 'keamanan', 'siber'],
            'cybersecurity' => ['komputer', 'keamanan', 'siber'],
            'sustainability' => ['keberlanjutan', 'lingkungan'],
            'interdisipliner' => ['interdisciplinary'],
            'multidisiplin' => ['interdisciplinary'],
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
            return "Untuk bulan {$month}, belum ada jurnal yang dijadwalkan terbit, kak. Coba bulan lain atau sebut nama jurnalnya, nanti aku cek.";
        }

        $lines = $list->map(fn (KnowledgeBase $journal): string => '• '.$journal->journal_code.' — '.$journal->journal_name)->implode("\n");

        return "Untuk edisi bulan {$month}, ada {$list->count()} jurnal yang terbit, kak:\n\n{$lines}\n\nKalau mau, sebut bidang artikelnya, nanti aku bantu pilih yang paling cocok.";
    }

    public function fieldMonthReply(Collection $journals, string $month): string
    {
        $month = ucfirst($month);
        $list = $this->byMonth($journals, $month);

        if ($list->isEmpty()) {
            return "Dari bidang itu, belum ada jurnal yang terbit bulan {$month}, kak. Coba bulan lain atau sebut nama jurnalnya, nanti aku cek jadwalnya.";
        }

        $lines = $list->map(fn (KnowledgeBase $journal): string => '• '.$journal->journal_code.' — '.$journal->journal_name.' (terbit: '.$journal->months.')')->implode("\n");

        return "Dari bidang itu, ada {$list->count()} jurnal yang terbit bulan {$month}:\n\n{$lines}";
    }

    public function journalsReply(Collection $journals): string
    {
        $sections = $journals
            ->groupBy(fn (KnowledgeBase $journal): string => $journal->portal ?: 'Lainnya')
            ->sortBy(function (Collection $items, string $portal): int {
                $position = array_search($portal, self::PORTAL_ORDER, true);

                return $position === false ? 99 : $position;
            })
            ->map(function (Collection $items, string $portal): string {
                $lines = $items->map(fn (KnowledgeBase $journal): string => '• '.$journal->journal_code.' — '.$journal->journal_name)->implode("\n");

                return "*{$portal} ({$items->count()} jurnal)*\n{$lines}";
            })
            ->implode("\n\n");

        return "Jurnal yang bisa kakak pilih ada {$journals->count()}, kak. Ini daftarnya:\n\n{$sections}\n\nKalau sudah ada gambaran bidang artikelnya, sebut aja, nanti aku bantu pilih jurnal yang paling pas.";
    }

    public function journalsForPublishers(Collection $journals, array $publishers): Collection
    {
        return $journals
            ->filter(function (KnowledgeBase $journal) use ($publishers): bool {
                $portal = TextNormalizer::normalize((string) $journal->portal);
                $scope = (string) $journal->knowledge_scope;

                if (in_array(InstitutionRouter::PUBLISHER_WESTSCIENCE, $publishers, true)
                    && $scope === InstitutionRouter::WESTSCIENCE) {
                    return true;
                }

                if (in_array(InstitutionRouter::PUBLISHER_SANSKARA, $publishers, true)
                    && $scope === InstitutionRouter::EAST_SANSKARA
                    && str_contains($portal, 'sanskara')) {
                    return true;
                }

                return in_array(InstitutionRouter::PUBLISHER_EASTASOUTH, $publishers, true)
                    && $scope === InstitutionRouter::EAST_SANSKARA
                    && ! str_contains($portal, 'sanskara');
            })
            ->values();
    }

    public function fieldReply(Collection $journals): string
    {
        $lines = $journals->map(function (KnowledgeBase $journal): string {
            $line = '• '.$journal->journal_code.' — '.$journal->journal_name;
            $months = trim((string) $journal->months);

            return $months === '' ? $line : $line.' (terbit: '.$months.')';
        })->implode("\n");

        return "Untuk bidang itu, ada {$journals->count()} jurnal yang paling relevan, kak:\n\n{$lines}\n\nBahasa naskahnya Indonesia atau Inggris? Kalau kamu kirim judul atau ringkasan artikelnya, aku bisa bantu cek mana yang paling sesuai.";
    }

    public function journalScheduleReply(KnowledgeBase $journal, ?KnowledgeBase $generalSchedule = null): string
    {
        $months = trim((string) $journal->months);
        $label = $journal->journal_code.' — '.$journal->journal_name;

        if ($months === '') {
            $generalAnswer = TextNormalizer::normalize((string) $generalSchedule?->answer);

            if ($generalSchedule?->category === 'waktu_terbit'
                && preg_match('/\b(?:tiap|setiap) bulan\b/u', $generalAnswer)) {
                $reply = "Jadwal terbit jurnal {$label}: tersedia setiap bulan.";

                if (preg_match('/paling lambat.{0,30}akhir bulan/u', $generalAnswer)) {
                    $reply .= ' Untuk layanan reguler, artikel terbit paling lambat pada akhir bulan edisi.';
                }

                if (preg_match('/cek dulu ke tim/u', $generalAnswer)) {
                    $reply .= ' Jadwal dan kuota terbitan terdekat perlu dikonfirmasi ke tim.';
                }

                return $reply;
            }

            return "Untuk jadwal terbit {$label}, aku belum punya datanya, kak. Bisa tanya langsung ke redaksi jurnalnya.";
        }

        return "Jadwal terbit jurnal {$label}: {$months}.";
    }

    public function scopeAndScheduleReply(
        Collection $entries,
        KnowledgeBase $journal,
        ?KnowledgeBase $generalSchedule = null,
    ): string {
        $code = (string) $journal->journal_code;
        $focus = $this->focusSnippet($entries, $code);
        $scopeReply = $focus !== ''
            ? "Topik yang kakak ajukan dapat dipertimbangkan untuk {$code} karena fokus jurnal ini {$focus}. Kecocokan final tetap mengikuti abstrak dan penilaian editor."
            : "Aku belum menemukan rincian scope {$code} yang cukup untuk memastikan kesesuaian topiknya. Abstrak dan naskah lengkap perlu ditinjau editor.";
        $language = $this->journalEntry($entries, $code, ['bahasa']);
        $languageReply = $language !== null
            ? Humanizer::cleanAnswer((string) $language->answer)
            : null;

        return implode("\n\n", array_filter([
            $scopeReply,
            $languageReply,
            $this->journalScheduleReply($journal, $generalSchedule),
        ], fn (?string $part): bool => $part !== null && trim($part) !== ''));
    }

    public function scheduleReply(Collection $journals): string
    {
        $lines = $journals->map(function (KnowledgeBase $journal): string {
            $months = trim((string) $journal->months);

            return '• '.$journal->journal_code.' — '.$journal->journal_name.': '.($months !== '' ? $months : 'belum tercatat');
        })->implode("\n");

        return "Jadwal terbit {$journals->count()} jurnal, Kak:\n\n{$lines}";
    }

    public function isScheduleQuestion(string $message): bool
    {
        $text = mb_strtolower($message, 'UTF-8');

        if (preg_match('/\b(?:butuh|perlu|memakan)\s+berapa\s+lama\b/u', $text)) {
            return false;
        }

        if (preg_match('/\b(?:volume|vol\.?|nomor\s+terbit|nomor\s+issue|arsip|archive)\b/u', $text)) {
            return false;
        }

        $hasScheduleCue = (bool) preg_match('/\b(?:jadwal|kapan|bulan|edisi)\b/u', $text);
        $hasPublicationCue = (bool) preg_match('/\b(?:terbit(?:nya)?|penerbitan|publish|publikasi)\b/u', $text);
        $hasParticipationCue = (bool) preg_match('/\b(?:ikut|ikutkan|diikutkan)\b/u', $text);
        $hasPriceCue = (bool) preg_match('/\b(?:biaya|apc|tarif|harga|bayar|loa|letter of acceptance)\b/u', $text);
        $hasEditionQuestion = (bool) preg_match('/\b(?:edisi|bulan)\b[^?]{0,25}\b(?:apa|berapa|kapan|mana)\b/u', $text)
            || (bool) preg_match('/\b(?:apa|berapa|kapan|mana)\b[^?]{0,25}\b(?:edisi|bulan)\b/u', $text);

        if ($hasScheduleCue && ($hasPublicationCue || $hasParticipationCue || ($hasEditionQuestion && ! $hasPriceCue))) {
            return true;
        }

        if ($hasPriceCue) {
            return false;
        }

        return (bool) preg_match('/\b(?:terbit(?:nya)?|penerbitan)\b/u', $text);
    }

    private function matchesToken(string $haystack, string $token): bool
    {
        if (mb_strlen($token) >= 4) {
            return (bool) preg_match('/\b'.preg_quote($token, '/').'/u', $haystack);
        }

        return (bool) preg_match('/\b'.preg_quote($token, '/').'\b/u', $haystack);
    }

    public function isDiscoveryQuestion(string $message): bool
    {
        $text = mb_strtolower($message, 'UTF-8');

        return (bool) preg_match('/\b(?:daftar|semua|apa saja|rekomendasi|cocok|carikan|pilihkan|bidang)\b/u', $text)
            || (bool) preg_match('/\bjurnal\b[^.]{0,30}\b(?:untuk|tentang|bidang)\b/u', $text)
            || (bool) preg_match('/\b(?:mau|ingin)\s+(?:publish|terbit)\b/u', $text);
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

        if (preg_match('/\b(?:sinta|akreditasi)\b/u', $text)) {
            return false;
        }

        if (preg_match('/\b(?:daftar|list)\s+jurnal\w*/u', $text)) {
            return true;
        }

        if (preg_match('/\bjurnal(?:nya)?\s+(?:apa\s+saja|apa\s+aja|ada\s+apa\s+saja|yang\s+ada)\b/u', $text)) {
            return true;
        }

        if (preg_match('/\b(?:ada|punya)\s+jurnal\w*\s+(?:apa\s+saja|apa\s+aja)\b/u', $text)) {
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
        if (preg_match('/\b(?:fokus|scope|ruang lingkup|bidang|topik|cakupan)\w*\b/u', mb_strtolower($message, 'UTF-8'))) {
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
