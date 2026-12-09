<?php

namespace App\Console\Commands;

use App\Services\Chatbot\ConversationFlow;
use App\Services\Chatbot\JournalDirectory;
use App\Services\Chatbot\KnowledgeMatcher;
use App\Services\Chatbot\TextNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class EvaluateKnowledgeBase extends Command
{
    private const WESTSCIENCE_JOURNALS = [
        'jakws', 'jekws', 'jmws', 'wsis', 'wsshs', 'wsjee', 'wsbm', 'jpws',
        'jpdws', 'jpkws', 'jgws', 'wsiss', 'wslhr', 'wsnt', 'jbmws', 'wsee',
    ];

    private const JOURNAL_NAMES = [
        'multidisiplin', 'interdisciplinary', 'social and humanities',
        'business and management', 'pengabdian', 'pendidikan', 'psikologi',
        'konseling', 'geosains', 'islamic studies', 'law and human rights',
        'nature and technology', 'bisnis dan manajemen',
    ];

    protected $signature = 'kb:evaluate
        {--kb= : Path CSV knowledge base}
        {--chat= : Path CSV riwayat chat}
        {--limit=300 : Jumlah pesan uji}
        {--seed=20261127 : Seed sampling}
        {--threshold=0.6 : Ambang batas skor pencocokan}
        {--show=8 : Jumlah contoh pesan per kategori}';

    protected $description = 'Evaluasi knowledge base chatbot terhadap pesan pelanggan asli';

    public function handle(KnowledgeMatcher $matcher, JournalDirectory $directory): int
    {
        $kbPath = (string) ($this->option('kb') ?: base_path('exports/westscience_press_knowledge_base_v1.csv'));
        $chatPath = (string) ($this->option('chat') ?: base_path('exports/wa_chat_history_utama_20261127_text_only.csv'));
        $limit = max(1, (int) $this->option('limit'));
        $threshold = (float) $this->option('threshold');

        $entries = $this->loadKnowledgeBase($kbPath);

        if ($entries->isEmpty()) {
            $this->error("Knowledge base kosong atau tidak bisa dibaca: {$kbPath}");

            return self::FAILURE;
        }

        $messages = $this->loadMessages($chatPath);

        if ($messages === []) {
            $this->error("Tidak ada pesan pelanggan yang bisa dievaluasi: {$chatPath}");

            return self::FAILURE;
        }

        $total = count($messages);
        $sample = $this->sample($messages, $limit, (int) $this->option('seed'));

        $stats = [
            'matched' => 0,
            'clarify_journal' => 0,
            'ambiguous' => 0,
            'no_match' => 0,
            'off_topic' => 0,
        ];
        $collisions = [];
        $examples = [
            'clarify_journal' => [],
            'ambiguous' => [],
            'no_match' => [],
        ];

        foreach ($sample as $text) {
            $body = ConversationFlow::stripGreeting($text);
            $ranked = $matcher->rank($body, $entries);
            $best = $matcher->pick($ranked, $threshold);

            if ($best !== null) {
                $stats['matched']++;

                continue;
            }

            $ambiguous = $ranked !== [] && $ranked[0]->score >= $threshold;

            if (! $ambiguous) {
                if ($directory->isOffTopic($body)) {
                    $stats['off_topic']++;
                } else {
                    $stats['no_match']++;
                    $this->remember($examples['no_match'], $body);
                }

                continue;
            }

            $key = $this->collisionKey($ranked);
            $collisions[$key] = ($collisions[$key] ?? 0) + 1;

            if ($this->isPriceOrScheduleQuestion($body) && ! $this->mentionsJournal($body)) {
                $stats['clarify_journal']++;
                $this->remember($examples['clarify_journal'], $body);
            } else {
                $stats['ambiguous']++;
                $this->remember($examples['ambiguous'], $body);
            }
        }

        $evaluated = count($sample);
        $answered = $stats['matched'] + $stats['clarify_journal'];

        $this->newLine();
        $this->line('KB      : '.$kbPath.' ('.$entries->count().' entri)');
        $this->line('Chat    : '.$chatPath);
        $this->line("Sampel  : {$evaluated} pesan unik dari {$total} pesan pelanggan");
        $this->line('Ambang  : '.$threshold);
        $this->newLine();

        $this->table(
            ['Kategori', 'Jumlah', 'Persen'],
            [
                ['Cocok ke entri', $stats['matched'], $this->percent($stats['matched'], $evaluated)],
                ['Ambiguitas harga/jadwal -> tanya jurnal', $stats['clarify_journal'], $this->percent($stats['clarify_journal'], $evaluated)],
                ['Ambiguitas topik -> klarifikasi', $stats['ambiguous'], $this->percent($stats['ambiguous'], $evaluated)],
                ['Tidak cocok', $stats['no_match'], $this->percent($stats['no_match'], $evaluated)],
                ['Di luar topik', $stats['off_topic'], $this->percent($stats['off_topic'], $evaluated)],
            ],
        );

        $this->line('Potensi terjawab (cocok + tanya jurnal): '.$answered.'/'.$evaluated.' ('.$this->percent($answered, $evaluated).')');
        $this->newLine();

        $this->renderCollisions($collisions);
        $this->renderExamples('Ambiguitas harga/jadwal', $examples['clarify_journal']);
        $this->renderExamples('Ambiguitas topik', $examples['ambiguous']);
        $this->renderExamples('Tidak cocok', $examples['no_match']);

        return self::SUCCESS;
    }

    private function loadKnowledgeBase(string $path): Collection
    {
        $rows = $this->readCsv($path);

        if ($rows === []) {
            return collect();
        }

        return collect($rows)->map(function (array $row): ?object {
            $question = trim($row['question'] ?? '');
            $answer = trim($row['answer'] ?? '');

            if ($question === '' || $answer === '') {
                return null;
            }

            return (object) [
                'id' => trim($row['id'] ?? ''),
                'title' => mb_substr($question, 0, 150),
                'question' => $question,
                'answer' => $answer,
                'keywords' => (string) ($row['keywords'] ?? ''),
                'category' => (string) ($row['category'] ?? ''),
                'journal_code' => (string) ($row['journal_code'] ?? 'ALL'),
                'journal_name' => (string) ($row['journal_name'] ?? ''),
            ];
        })->filter()->values();
    }

    private function loadMessages(string $path): array
    {
        $rows = $this->readCsv($path);
        $messages = [];
        $seen = [];

        foreach ($rows as $row) {
            if (filter_var($row['is_group'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            if (filter_var($row['from_me'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $body = trim((string) ($row['body'] ?? ''));

            if (mb_strlen($body) < 5 || str_starts_with($body, 'Hi Researcher!')) {
                continue;
            }

            if (preg_match('/^\[media:[a-z]+\]$/u', $body)) {
                continue;
            }

            if (ConversationFlow::isGreeting($body)
                || ConversationFlow::closingReply($body) !== null
                || ConversationFlow::promptReply($body) !== null
                || ConversationFlow::helpRequestReply($body) !== null) {
                continue;
            }

            $key = TextNormalizer::normalize($body);

            if ($key === '' || isset($seen[$key])) {
                continue;
            }

            if (mb_strlen($key) < 80 && preg_match('/\b(?:terima kasih|terimakasih|makasih|thanks|thank you|sama sama)\b/u', $key)) {
                continue;
            }

            if (! str_contains($body, '?') && ! $this->hasIntentKeyword($key)
                && count(TextNormalizer::tokens($body)) < 8) {
                continue;
            }

            $seen[$key] = true;
            $messages[] = $body;
        }

        return $messages;
    }

    private function sample(array $messages, int $limit, int $seed): array
    {
        if ($limit >= count($messages)) {
            return $messages;
        }

        mt_srand($seed);
        $keys = (array) array_rand($messages, $limit);
        $sample = array_map(fn (int $key): string => $messages[$key], $keys);

        sort($sample);

        return $sample;
    }

    private function readCsv(string $path): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            return [];
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            return [];
        }

        try {
            $header = fgetcsv($handle);

            if ($header === false || $header === [null]) {
                return [];
            }

            $keys = array_map(
                fn ($name): string => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $name))),
                $header,
            );
            $keys = array_map(fn (string $key): string => trim($key, ' "'), $keys);

            $rows = [];

            while (($line = fgetcsv($handle)) !== false) {
                if ($line === [null]) {
                    continue;
                }

                $line = array_pad(array_slice($line, 0, count($keys)), count($keys), '');
                $rows[] = array_combine($keys, $line) ?: [];
            }

            return $rows;
        } finally {
            fclose($handle);
        }
    }

    private function hasIntentKeyword(string $text): bool
    {
        return (bool) preg_match('/\b(?:berapa|harga|biaya|tarif|apc|submit|link|jurnal|terbit|jadwal|loa|status|revisi|plagiasi|template|halaman|invoice|bayar|transfer|diskon|sinta|bahasa|inggris|indonesia|penulis|publish|kuota|fasttrack|skripsi|tesis|akun|ojs|email|kontak|doi|issn|scopus|garuda|copernicus|tanggal|bulan|hari|tahun|nomor|alamat|portal|scope|fokus|bidang)\b/u', $text);
    }

    private function isPriceOrScheduleQuestion(string $body): bool
    {
        $text = TextNormalizer::normalize($body);

        return (bool) preg_match('/\b(?:harga|biaya|tarif|apc|bayar|pembayaran|fasttrack|fast track)\b/u', $text)
            || (bool) preg_match('/\b(?:terbit|jadwal|kapan|bulan|edisi|kuota|slot|publish)\b/u', $text);
    }

    private function mentionsJournal(string $body): bool
    {
        $text = TextNormalizer::normalize($body);

        foreach (self::WESTSCIENCE_JOURNALS as $code) {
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

    private function collisionKey(array $ranked): string
    {
        $first = (string) ($ranked[0]->entry->id ?? '?');
        $second = (string) ($ranked[1]->entry->id ?? '?');

        return $first.' <-> '.$second;
    }

    private function remember(array &$examples, string $body): void
    {
        if (count($examples) < max(1, (int) $this->option('show'))) {
            $examples[] = $body;
        }
    }

    private function renderCollisions(array $collisions): void
    {
        arsort($collisions);

        if ($collisions === []) {
            $this->line('Tidak ada tabrakan entri.');

            return;
        }

        $this->line('Tabrakan entri terbanyak:');

        foreach (array_slice($collisions, 0, 10, true) as $pair => $count) {
            $this->line('  '.$pair.' : '.$count.' pesan');
        }

        $this->newLine();
    }

    private function renderExamples(string $label, array $examples): void
    {
        if ($examples === []) {
            return;
        }

        $this->line($label.':');

        foreach ($examples as $example) {
            $this->line('  - '.preg_replace('/\s+/u', ' ', $example));
        }

        $this->newLine();
    }

    private function percent(int $value, int $total): string
    {
        return $total === 0 ? '0.0%' : number_format($value / $total * 100, 1).'%';
    }
}
