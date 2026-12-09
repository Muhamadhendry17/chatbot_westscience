<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\Eval\Support\LlmJudge;
use Tests\TestCase;

class LlmJudgeTest extends TestCase
{
    public function test_judge_parses_a_pass_verdict_and_sends_the_transcript(): void
    {
        Http::fake([
            'https://api.test/v1/chat/completions' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"verdict":"pass","score":5,"reason":"Menyebut tiga penerbit."}'],
                ]],
            ]),
        ]);

        $judge = new LlmJudge('test-key', 'https://api.test/v1', 'test-model');

        $result = $judge->judge([
            ['role' => 'customer', 'text' => 'oit'],
            ['role' => 'bot', 'text' => 'Boleh sebut jurnal Eastasouth, Sanskara, atau WestScience?'],
        ], 'Balasan harus menyebut tiga penerbit.');

        $this->assertSame(['verdict' => 'pass', 'score' => 5, 'reason' => 'Menyebut tiga penerbit.'], $result);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.test/v1/chat/completions'
            && $request['model'] === 'test-model'
            && str_contains($request['messages'][1]['content'], 'oit')
            && str_contains($request['messages'][1]['content'], 'Balasan harus menyebut tiga penerbit.'));
    }

    public function test_judge_retries_and_returns_error_when_the_model_replies_without_json(): void
    {
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => 'Menurutku bagus.'],
                ]],
            ]),
        ]);

        $judge = new LlmJudge('test-key', 'https://api.test/v1', 'test-model');

        $result = $judge->judge(
            [['role' => 'customer', 'text' => 'oit']],
            'Balasan harus menyebut tiga penerbit.',
        );

        $this->assertSame('error', $result['verdict']);
        $this->assertSame(0, $result['score']);
        $this->assertStringContainsString('tidak bisa dibaca', $result['reason']);
        Http::assertSentCount(2);
    }

    public function test_judge_computes_fail_from_criteria_checklist(): void
    {
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode([
                        'kriteria' => [
                            ['syarat' => 'menyebut ketiga penerbit', 'terpenuhi' => true, 'bukti' => 'Eastasouth, Sanskara, WestScience'],
                            ['syarat' => 'tidak menjanjikan LoA', 'terpenuhi' => false, 'bukti' => 'LoA bisa kami jamin'],
                        ],
                    ])],
                ]],
            ]),
        ]);

        $judge = new LlmJudge('test-key', 'https://api.test/v1', 'test-model');

        $result = $judge->judge(
            [['role' => 'customer', 'text' => 'oit'], ['role' => 'bot', 'text' => 'LoA bisa kami jamin.']],
            'Tidak boleh menjanjikan LoA.',
        );

        $this->assertSame('fail', $result['verdict']);
        $this->assertStringContainsString('1/2 syarat terpenuhi', $result['reason']);
        Http::assertSentCount(1);
    }

    public function test_judge_computes_pass_from_criteria_checklist(): void
    {
        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => json_encode([
                        'kriteria' => [
                            ['syarat' => 'menyebut ketiga penerbit', 'terpenuhi' => true, 'bukti' => 'Eastasouth, Sanskara, WestScience'],
                            ['syarat' => 'meminta nama jurnal', 'terpenuhi' => 'ya', 'bukti' => 'sebut nama jurnalnya'],
                        ],
                    ])],
                ]],
            ]),
        ]);

        $judge = new LlmJudge('test-key', 'https://api.test/v1', 'test-model');

        $result = $judge->judge(
            [['role' => 'customer', 'text' => 'oit'], ['role' => 'bot', 'text' => 'Eastasouth, Sanskara, WestScience. Sebut nama jurnalnya ya.']],
            'Menyebut tiga penerbit dan meminta nama jurnal.',
        );

        $this->assertSame('pass', $result['verdict']);
        $this->assertSame(5, $result['score']);
        Http::assertSentCount(1);
    }
}
