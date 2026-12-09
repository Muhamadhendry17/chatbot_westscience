<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Services\Chatbot\TextNormalizer;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportWhatsAppHistory extends Command
{
    protected $signature = 'chat:import-history
        {path? : Lokasi file CSV hasil ekspor WhatsApp}
        {--skip-conversations : Lewati impor ke halaman Percakapan}
        {--with-kb : Sekaligus ekstrak Q&A ke Knowledge Base (opsional, hasilnya perlu ditinjau)}
        {--dry-run : Hitung saja tanpa menyimpan}
        {--show=0 : Tampilkan contoh Q&A (khusus --with-kb --dry-run)}';

    protected $description = 'Impor riwayat WhatsApp dari CSV ke halaman Percakapan dan Knowledge Base';

    private const TOPIC = '/biaya|apc|tarif|gratis|submit|submission|pengiriman|template|format|pedoman|author guideline|issn|sinta|akreditasi|scope|fokus|bidang|review|revisi|turnitin|plagiasi|similarity|open access|lisensi|doi|indeks|scopus|garuda|portal|website|kontak|email|syarat|ketentuan|halaman|referensi|abstrak|bahasa|fasttrack|reguler|edisi|volume|terbit|loa/iu';

    private const BAD = '/terima kasih telah menghubungi|sedang tidak ada di tempat|terlampir|invoice|trf|transfer|kuitansi|bukti|atas nama|no(?:mor)? rek|rekening|sudah kami|akan segera|malam ini|hari ini|besok|tanggal \d|\d+ (?:sept|okt|nov|des|jan|feb|mar|apr|mei|jun|jul|agu)|naskah kakak|pap(?:er|er) kakak|artikel kakak|judul kakak|punya kakak|sudah terbit|sudah publish|sudah diupload|sudah dikirim|segera diproses|sedang (?:di)?proses|dalam proses|mohon maaf baru/iu';

    private const SKIP_REPLY = '/^(?:baik|bisa|siap|oke|ok|sama-sama|sama sama|terlampir|betul|selamat|hallo|halo|hai|hi|hey|p|test|tes|sudah|noted|gratis|iya|ya|boleh|silakan|silahkan)(?:[\s,.!?]|kak|kakak|min|ya|dong|nih)*$/iu';

    private const GREETING = '/^(?:selamat (?:pagi|siang|sore|malam)|hi researcher|hallo|halo|hai|hi|assalamu|waalaikum)\b/iu';

    public function handle(): int
    {
        $path = (string) ($this->argument('path') ?: base_path('exports/wa_chat_history_utama_20261127_text_only.csv'));

        if (! is_file($path)) {
            $this->error("File CSV tidak ditemukan: {$path}");

            return self::FAILURE;
        }

        try {
            [$chats, $total] = $this->readCsv($path);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Total pesan: {$total}, total chat: ".count($chats).'.');

        if (! $this->option('skip-conversations')) {
            $this->importConversations($chats);
        }

        if ($this->option('with-kb')) {
            $this->importKnowledgeBase($chats);
        }

        return self::SUCCESS;
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new \RuntimeException("Gagal membuka CSV: {$path}");
        }

        try {
            $header = fgetcsv($handle);
            $header = array_map(
                fn ($name): string => strtolower(trim(str_replace("\xEF\xBB\xBF", '', (string) $name), "\" \t\n\r\0\x0B")),
                $header ?: [],
            );
            $index = array_flip($header);
            $missingHeaders = array_diff(['chat_id', 'body'], $header);

            if ($missingHeaders !== []) {
                throw new \RuntimeException('CSV tidak memiliki kolom wajib: '.implode(', ', $missingHeaders).'.');
            }

            $chats = [];
            $total = 0;

            while (($line = fgetcsv($handle)) !== false) {
                if ($line === [null] || count($line) < count($header)) {
                    continue;
                }

                $cell = function (string $key) use ($line, $index): string {
                    $position = $index[$key] ?? null;

                    return $position === null ? '' : trim((string) ($line[$position] ?? ''));
                };
                $chatId = $cell('chat_id');

                if ($chatId === '') {
                    continue;
                }

                $total++;

                $chats[$chatId][] = [
                    'ts' => $this->timestamp($cell('timestamp_unix'), $cell('datetime_wib')),
                    'from_me' => strtolower($cell('from_me')) === 'true',
                    'is_group' => strtolower($cell('is_group')) === 'true',
                    'body' => $cell('body'),
                    'type' => $cell('message_type'),
                    'external_id' => $cell('message_id'),
                    'sender_name' => $cell('sender_name'),
                    'chat_name' => $cell('chat_name'),
                ];
            }
        } finally {
            fclose($handle);
        }

        return [$chats, $total];
    }

    private function timestamp(string $unix, string $datetime): int
    {
        $ts = (int) $unix;

        if ($ts > 0) {
            return $ts;
        }

        $parsed = strtotime($datetime);

        return $parsed !== false ? $parsed : time();
    }

    private function importConversations(array $chats): void
    {
        $dry = (bool) $this->option('dry-run');
        $conversationCount = 0;
        $messageCount = 0;

        foreach ($chats as $chatId => $messages) {
            usort($messages, fn (array $a, array $b): int => $a['ts'] <=> $b['ts']);

            $phone = $this->phoneFor($chatId);
            $name = $this->nameFor($messages);
            $lastAt = Carbon::createFromTimestamp(max(array_column($messages, 'ts')), config('app.timezone'));

            if (! $dry) {
                $conversation = Conversation::updateOrCreate(
                    ['phone' => $phone],
                    array_filter([
                        'chat_id' => substr($chatId, 0, 100),
                        'name' => $name,
                        'last_message_at' => $lastAt,
                    ], fn ($value): bool => $value !== null),
                );
            } else {
                $conversation = null;
            }

            $conversationCount++;

            $records = [];

            foreach ($messages as $message) {
                if ($message['body'] === '') {
                    continue;
                }

                $createdAt = Carbon::createFromTimestamp($message['ts'], config('app.timezone'));

                $records[] = [
                    'conversation_id' => $conversation?->id ?? 0,
                    'direction' => $message['from_me'] ? 'out' : 'in',
                    'sender' => $message['from_me'] ? 'admin' : 'customer',
                    'body' => $message['body'],
                    'knowledge_base_id' => null,
                    'is_answered' => 1,
                    'resolved_at' => null,
                    'processed_at' => $createdAt,
                    'external_id' => $this->externalId($chatId, $message),
                    'status' => $message['from_me'] ? 'sent' : 'received',
                    'error' => null,
                    'created_at' => $createdAt,
                    'updated_at' => $createdAt,
                ];
            }

            $messageCount += count($records);

            if ($dry) {
                continue;
            }

            foreach (array_chunk($records, 500) as $chunk) {
                DB::table('messages')->upsert(
                    $chunk,
                    ['external_id'],
                    ['conversation_id', 'direction', 'sender', 'body', 'status', 'is_answered', 'processed_at', 'updated_at'],
                );
            }
        }

        $this->info(($dry ? '[dry-run] ' : '')."Percakapan: {$conversationCount}, pesan: {$messageCount}.");
    }

    private function importKnowledgeBase(array $chats): void
    {
        $dry = (bool) $this->option('dry-run');
        $pairs = [];

        foreach ($chats as $chatId => $messages) {
            usort($messages, fn (array $a, array $b): int => $a['ts'] <=> $b['ts']);

            $lastQuestion = null;
            $lastQuestionAt = 0;

            foreach ($messages as $message) {
                if ($message['from_me']) {
                    if ($lastQuestion === null) {
                        continue;
                    }

                    $question = $this->cleanQuestion($lastQuestion);
                    $answer = $this->cleanReply($message['body']);

                    if (! $this->keepPair($question, $answer, $lastQuestionAt, $message['ts'])) {
                        continue;
                    }

                    $pairs[$this->pairKey($question, $answer)] = [
                        'question' => $question,
                        'answer' => $answer,
                    ];

                    continue;
                }

                if ($message['body'] !== '' && mb_strlen($message['body']) >= 10) {
                    $lastQuestion = $message['body'];
                    $lastQuestionAt = $message['ts'];
                }
            }
        }

        if ($dry && (int) $this->option('show') > 0) {
            $limit = (int) $this->option('show');
            $shown = 0;

            foreach ($pairs as $pair) {
                if ($shown++ >= $limit) {
                    break;
                }

                $this->line('Q: '.Str::limit($pair['question'], 160));
                $this->line('A: '.Str::limit($pair['answer'], 240));
                $this->newLine();
            }
        }

        $created = 0;
        $skipped = 0;

        foreach ($pairs as $pair) {
            $sourceId = 'wa'.substr(sha1($pair['question'].'|'.$pair['answer']), 0, 28);
            $exists = KnowledgeBase::where('source_id', $sourceId)->exists();

            if ($exists) {
                $skipped++;

                continue;
            }

            if ($dry) {
                $created++;

                continue;
            }

            KnowledgeBase::create([
                'source_id' => $sourceId,
                'title' => Str::limit($pair['question'], 147),
                'question' => $pair['question'],
                'keywords' => $this->keywords($pair['question']),
                'answer' => $pair['answer'],
                'journal_code' => 'ALL',
                'journal_name' => 'Eastasouth Institute',
                'portal' => 'Riwayat WhatsApp',
                'category' => 'riwayat_whatsapp',
                'is_active' => false,
            ]);

            $created++;
        }

        $this->info(($dry ? '[dry-run] ' : '')."Knowledge Base baru: {$created} (nonaktif, perlu ditinjau), sudah ada: {$skipped}.");
    }

    private function keepPair(string $question, string $answer, int $questionAt, int $answerAt): bool
    {
        if (mb_strlen($question) < 10 || mb_strlen($question) > 400) {
            return false;
        }

        if (mb_strlen($answer) < 50 || mb_strlen($answer) > 900) {
            return false;
        }

        if ($answerAt - $questionAt > 21600) {
            return false;
        }

        $normalizedQuestion = TextNormalizer::normalize($question);
        $normalizedAnswer = TextNormalizer::normalize($answer);

        if ($normalizedQuestion === '' || $normalizedAnswer === '' || $normalizedQuestion === $normalizedAnswer) {
            return false;
        }

        if (preg_match(self::SKIP_REPLY, $answer) || preg_match(self::GREETING, $answer)) {
            return false;
        }

        if (preg_match(self::BAD, $answer) || preg_match(self::BAD, $question)) {
            return false;
        }

        return (bool) preg_match(self::TOPIC, $answer);
    }

    private function cleanReply(string $text): string
    {
        $text = $this->stripGreeting($text);

        $text = preg_replace(
            '/^(?:(?:baik|siap|oke|ok|tentu|baiklah)\b(?:\s+(?:kakak|kak|ibu|bapak))?[\s,.!?]*)+/iu',
            '',
            $text,
        ) ?? $text;

        $text = preg_replace('/^(?:terima kasih|makasih)[\s,.!?]*/iu', '', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $text = trim($text);

        if ($text !== '') {
            $text = mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
        }

        return $text;
    }

    private function cleanQuestion(string $text): string
    {
        $text = $this->stripGreeting($text);
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private function stripGreeting(string $text): string
    {
        $text = trim($text);

        for ($i = 0; $i < 3; $i++) {
            $cleaned = preg_replace(
                '/^(?:selamat\s+(?:pagi|siang|sore|malam)|hi researcher|hallo|halo|hai|hi|assalamualaikum(?:\s+wr\s+wb)?|waalaikumsalam(?:\s+wr\s+wb)?)[\s,.!?]*/iu',
                '',
                $text,
            ) ?? $text;

            if ($cleaned === $text) {
                break;
            }

            $text = $cleaned;
        }

        return trim($text);
    }

    private function keywords(string $question): string
    {
        $tokens = array_slice(TextNormalizer::tokens($question), 0, 20);

        return implode(', ', array_unique(array_merge($tokens, ['riwayat whatsapp', 'admin', 'cs'])));
    }

    private function pairKey(string $question, string $answer): string
    {
        $normalize = fn (string $text): string => trim(preg_replace('/\s+/u', ' ', preg_replace('/[^\pL\pN\s]/u', ' ', mb_strtolower($text)) ?? $text) ?? $text);

        return $normalize($question).'||'.$normalize($answer);
    }

    private function externalId(string $chatId, array $message): string
    {
        $seed = $message['external_id'] !== ''
            ? $message['external_id']
            : $message['ts'].'|'.($message['from_me'] ? 'out' : 'in').'|'.$message['body'];

        return 'wa:'.substr(sha1($chatId.'|'.$seed), 0, 60);
    }

    private function phoneFor(string $chatId): string
    {
        if (str_ends_with($chatId, '@s.whatsapp.net')) {
            $digits = preg_replace('/\D+/', '', explode('@', $chatId)[0]) ?? '';

            return $digits !== '' ? substr($digits, 0, 40) : substr($chatId, 0, 40);
        }

        if (str_ends_with($chatId, '@lid')) {
            return substr('lid:'.explode('@', $chatId)[0], 0, 40);
        }

        return substr($chatId, 0, 40);
    }

    private function nameFor(array $messages): ?string
    {
        $chatName = trim((string) ($messages[0]['chat_name'] ?? ''));

        if ($chatName !== '') {
            return Str::limit($chatName, 147);
        }

        $names = [];

        foreach ($messages as $message) {
            if (! $message['from_me'] && trim($message['sender_name']) !== '') {
                $names[$message['sender_name']] = ($names[$message['sender_name']] ?? 0) + 1;
            }
        }

        if ($names === []) {
            return null;
        }

        arsort($names);

        return Str::limit((string) array_key_first($names), 147);
    }
}
