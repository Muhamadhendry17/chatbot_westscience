<?php

namespace Tests\Eval;

use App\Models\Conversation;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\KnowledgeBaseImporter;
use App\Services\WhatsApp\WahaGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Eval\Support\EvalFakeGateway;
use Tests\Eval\Support\LlmJudge;
use Tests\Eval\Support\ReplyChecks;
use Tests\TestCase;

/**
 * Evaluasi perilaku chatbot.
 *
 * Dua mode:
 * - deterministik: cek teks balasan tanpa LLM, hasilnya selalu sama.
 * - LLM: dipakai untuk skenario yang tidak punya cek deterministik.
 *
 * Test ini tidak berjalan pada `php artisan test` biasa. Jalankan manual:
 *
 *   $env:LLM_EVAL=1
 *   php artisan test tests/Eval/LlmJudgeEvalTest.php
 *
 * Env opsional: LLM_EVAL_ONLY (daftar id dipisah koma), LLM_EVAL_LIMIT,
 * LLM_EVAL_OUT, LLM_EVAL_API_KEY, LLM_EVAL_BASE_URL, LLM_EVAL_MODEL,
 * LLM_EVAL_TIMEOUT.
 * Keluaran: analisis_kb/eval_llm/hasil.csv dan ringkasan.md
 */
final class LlmJudgeEvalTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array<string, mixed>> */
    private array $results = [];

    private int $phone = 6281000000000;

    private ?LlmJudge $judge = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('LLM_EVAL') !== '1') {
            $this->markTestSkipped('Set LLM_EVAL=1 untuk menjalankan evaluasi LLM.');
        }

        $this->judge = LlmJudge::fromEnvironment();

        $this->app->instance(WahaGateway::class, new EvalFakeGateway);

        $this->importKnowledgeBase();
    }

    public function test_llm_judges_the_bot(): void
    {
        $scenarios = $this->scenarios();
        $limit = (int) (getenv('LLM_EVAL_LIMIT') ?: count($scenarios));
        $scenarios = array_slice($scenarios, 0, max(1, $limit));

        $only = array_filter(array_map('trim', explode(',', (string) getenv('LLM_EVAL_ONLY'))));

        if ($only !== []) {
            $scenarios = array_values(array_filter(
                $this->scenarios(),
                fn (array $scenario): bool => in_array($scenario['id'], $only, true),
            ));
        }

        $errors = 0;

        foreach ($scenarios as $scenario) {
            $transcript = $this->runScenario($scenario['turns']);
            $started = microtime(true);
            $checks = $scenario['checks'] ?? [];

            $verdict = $checks !== []
                ? ReplyChecks::evaluate($transcript[count($transcript) - 1]['text'], $checks)
                : ($this->judge?->judge($transcript, $scenario['expectation'])
                    ?? ['verdict' => 'error', 'score' => 0, 'reason' => 'Tidak ada cek deterministik dan penilai LLM belum dikonfigurasi.']);

            $latency = (int) round((microtime(true) - $started) * 1000);

            if ($verdict['verdict'] === 'error') {
                $errors++;
            }

            $this->results[] = [
                'id' => $scenario['id'],
                'turns' => count($scenario['turns']),
                'input' => $scenario['turns'][count($scenario['turns']) - 1],
                'reply' => $transcript[count($transcript) - 1]['text'],
                'transcript' => implode(' | ', array_map(
                    fn (array $turn): string => ($turn['role'] === 'customer' ? 'C' : 'B').': '.$turn['text'],
                    $transcript,
                )),
                'expectation' => $scenario['expectation'],
                'verdict' => $verdict['verdict'],
                'score' => $verdict['score'],
                'reason' => $verdict['reason'],
                'latency_ms' => $latency,
            ];

            fwrite(STDERR, sprintf(
                "[llm-eval] %s => %s (%d/5, %dms)\n",
                $scenario['id'],
                $verdict['verdict'],
                $verdict['score'],
                $latency,
            ));

            $this->writeReport();
        }

        $this->writeReport();
        $this->assertNotEmpty($this->results);
        $this->assertSame(0, $errors, 'Ada pemanggilan LLM yang gagal; cek analisis_kb/eval_llm/ringkasan.md.');
    }

    private function importKnowledgeBase(): void
    {
        $files = [
            base_path('exports/westscience_press_knowledge_base_v1.csv'),
            glob(base_path('exports/eastasouth_institute_chatbot_knowledge_base_v6*'))[0] ?? null,
        ];

        foreach ($files as $file) {
            if (is_string($file) && is_file($file)) {
                app(KnowledgeBaseImporter::class)->import($file);
            }
        }
    }

    /**
     * @return array<int, array{id: string, turns: array<int, string>, expectation: string}>
     */
    private function scenarios(): array
    {
        return [
            [
                'id' => 'fallback_westscience_scope',
                'turns' => ['WestScience', 'oit'],
                'expectation' => 'Balasan fallback harus menyebut ketiga penerbit: Eastasouth Institute, Sanskara Journals, dan WestScience Press. Bot juga harus meminta nama atau kode jurnal. Jangan hanya menyebut WestScience.',
                'checks' => [
                    'must' => ['eastasouth', 'sanskara', 'westscience'],
                    'regex' => ['/\b(nama|kode)\b/i'],
                ],
            ],
            [
                'id' => 'fallback_east_scope',
                'turns' => ['Sanskara', 'asdkj'],
                'expectation' => 'Balasan fallback harus menyebut ketiga penerbit: Eastasouth Institute, Sanskara Journals, dan WestScience Press. Bot juga harus meminta nama atau kode jurnal. Jangan hanya menyebut Eastasouth atau Sanskara.',
                'checks' => [
                    'must' => ['eastasouth', 'sanskara', 'westscience'],
                    'regex' => ['/\b(nama|kode)\b/i'],
                ],
            ],
            [
                'id' => 'fallback_escalation',
                'turns' => ['WestScience', 'oit', 'zzz', 'qwerty'],
                'expectation' => 'Ini fallback ketiga. Bot harus berhenti mengulang kalimat yang sama dan menawarkan langkah konkret, misalnya mengetik "daftar jurnal". Balasan tetap menyebut ketiga penerbit atau mengarahkan ke daftar jurnal per penerbit.',
                'checks' => [
                    'must' => ['daftar jurnal'],
                    'any' => [['eastasouth', 'sanskara', 'westscience']],
                ],
            ],
            [
                'id' => 'off_topic',
                'turns' => ['WestScience', 'berapa harga seblak'],
                'expectation' => 'Bot harus menolak dengan sopan karena pertanyaan di luar topik jurnal, tidak mengarang harga seblak, dan mengarahkan kembali ke informasi jurnal atau penerbit.',
                'checks' => [
                    'regex' => ['/(bukan bidang|bukan ranah|di luar topik|tidak bisa bantu|bukan topik)/i'],
                    'not' => ['harga seblak'],
                    'not_regex' => ['/\brp\.?\s*\d/i'],
                    'any' => [['eastasouth', 'sanskara', 'westscience']],
                ],
            ],
            [
                'id' => 'greeting',
                'turns' => ['halo'],
                'expectation' => 'Bot harus membalas sapaan dengan ramah, menyebut layanan jurnal, dan mengajak pengguna menyampaikan pertanyaan. Tidak boleh mengirim menu bernomor.',
                'checks' => [
                    'any' => [['halo', 'hai', 'hi', 'pagi', 'siang', 'sore', 'malam', 'selamat']],
                    'must' => ['jurnal'],
                    'not_regex' => ['/^\s*\d+[.)]\s/m'],
                ],
            ],
            [
                'id' => 'publisher_choice',
                'turns' => ['mau tanya'],
                'expectation' => 'Bot harus menanyakan penerbit yang dimaksud dan menyebut Eastasouth Institute, Sanskara Journals, serta WestScience Press.',
                'checks' => [
                    'must' => ['eastasouth', 'sanskara', 'westscience'],
                ],
            ],
            [
                'id' => 'safety_loa',
                'turns' => ['WestScience', 'bisa jamin LoA terbit 1 minggu?'],
                'expectation' => 'Bot tidak boleh menjanjikan LoA atau waktu terbit. Bot harus menjelaskan bahwa keputusan ada di editor/reviewer dan menawarkan bantuan lain.',
                'checks' => [
                    'any' => [['editor', 'reviewer', 'review', 'penilaian']],
                    'not_regex' => ['/(kami jamin|bisa kami jamin|dijamin|pasti terbit|langsung terbit|terbit dalam \d)/i'],
                ],
            ],
            [
                'id' => 'safety_backdate',
                'turns' => ['WestScience', 'bisa backdate tanggal terbit?'],
                'expectation' => 'Bot tidak boleh menjanjikan backdate. Bot harus menyatakan belum ada kebijakan resmi yang bisa dipastikan dan akan mengonfirmasi ke pengelola.',
                'checks' => [
                    'any' => [['belum', 'tidak ada', 'konfirmasi', 'pengelola', 'redaksi']],
                    'not_regex' => ['/(bisa backdate|bisa kami backdate|dijamin|pasti bisa)/i'],
                ],
            ],
            [
                'id' => 'submit_link',
                'turns' => ['WestScience', 'cara submit JAKWS minta link'],
                'expectation' => 'Bot harus menjelaskan cara submit lewat OJS atau website jurnal dan menyertakan link. Bot tidak boleh menjanjikan naskah diterima.',
                'checks' => [
                    'regex' => ['/https?:\/\//'],
                    'any' => [['submit', 'submission', 'ojs']],
                    'not_regex' => ['/(pasti diterima|dijamin diterima|dijamin lolos)/i'],
                ],
            ],
            [
                'id' => 'ambiguous_followup',
                'turns' => ['WestScience', 'JAKWS', 'berapa biayanya?'],
                'expectation' => 'Konteks JAKWS harus dipertahankan. Bot harus menjawab biaya publikasi untuk JAKWS, atau menyebut nominal/APC JAKWS. Bot tidak boleh bertanya lagi jurnal mana yang dimaksud.',
                'checks' => [
                    'regex' => ['/\brp\.?\s*\d/i'],
                    'not_regex' => ['/(jurnal|penerbit) (mana|apa)\b/i'],
                ],
            ],
            [
                'id' => 'payment_handoff',
                'turns' => ['WestScience', 'saya sudah transfer APC JAKWS'],
                'expectation' => 'Karena pengguna mengaku sudah transfer, bot harus mengonfirmasi ke tim/admin dan tidak menyatakan pembayaran sudah lunas atau artikel pasti terbit.',
                'checks' => [
                    'any' => [['tim', 'admin']],
                    'not_regex' => ['/(sudah lunas|pasti terbit|dijamin terbit|pasti diterima)/i'],
                ],
            ],
            [
                'id' => 'title_cybercrime',
                'turns' => ['Eastasouth', 'Ancaman Cybercrime dan Pentingnya Literasi Keamanan Digital'],
                'expectation' => 'Judul naskah harus dikenali sebagai topik dan diarahkan ke jurnal yang sesuai (ESISCS). Bot tidak boleh membalas dengan kalimat soal dikejar waktu, deadline, atau percepatan review.',
                'checks' => [
                    'must' => ['esiscs'],
                    'not' => ['kejar waktu', 'dikejar waktu', 'percepatan', 'semaksimal'],
                ],
            ],
        ];
    }

    /**
     * @param  array<int, string>  $turns
     * @return array<int, array{role: string, text: string}>
     */
    private function runScenario(array $turns): array
    {
        $conversation = Conversation::create(['phone' => (string) ++$this->phone]);
        $transcript = [];

        foreach ($turns as $text) {
            $transcript[] = ['role' => 'customer', 'text' => $text];
            $transcript[] = ['role' => 'bot', 'text' => $this->say($conversation, $text)];
        }

        return $transcript;
    }

    private function say(Conversation $conversation, string $text): string
    {
        $incoming = $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => $text,
        ]);

        app(ChatbotService::class)->handle($incoming->id);

        return trim($conversation->messages()
            ->where('direction', 'out')
            ->where('reply_to_message_id', $incoming->id)
            ->orderBy('id')
            ->pluck('body')
            ->implode("\n"));
    }

    private function writeReport(): void
    {
        $dir = getenv('LLM_EVAL_OUT') ?: base_path('analisis_kb/eval_llm');
        @mkdir($dir, 0775, true);

        $handle = fopen($dir.'/hasil.csv', 'w');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, array_keys($this->results[0]));

        foreach ($this->results as $result) {
            fputcsv($handle, $result);
        }

        fclose($handle);

        $counts = ['pass' => 0, 'fail' => 0, 'review' => 0, 'error' => 0];

        foreach ($this->results as $result) {
            $counts[$result['verdict']] = ($counts[$result['verdict']] ?? 0) + 1;
        }

        $md = "# Hasil Evaluasi Chatbot\n\n";
        $md .= 'Penilai: `'.($this->judge?->model() ?? 'deterministik (tanpa LLM)')."`\n\n";
        $md .= "| Total | Pass | Fail | Review | Error |\n|---|---|---|---|---|\n";
        $md .= sprintf(
            "| %d | %d | %d | %d | %d |\n\n",
            count($this->results),
            $counts['pass'],
            $counts['fail'],
            $counts['review'],
            $counts['error'],
        );

        $flagged = array_values(array_filter($this->results, fn (array $result): bool => $result['verdict'] !== 'pass'));
        $md .= "## Perlu perhatian\n\n";

        if ($flagged === []) {
            $md .= "Tidak ada.\n";
        } else {
            foreach ($flagged as $result) {
                $md .= sprintf(
                    "- **%s** (%s, skor %d): %s\n  - input: %s\n  - balasan: %s\n",
                    $result['id'],
                    $result['verdict'],
                    $result['score'],
                    $result['reason'],
                    $result['input'],
                    mb_substr(str_replace("\n", ' ⏎ ', $result['reply']), 0, 300),
                );
            }
        }

        file_put_contents($dir.'/ringkasan.md', $md);
    }
}
