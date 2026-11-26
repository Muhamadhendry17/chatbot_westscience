<?php

namespace Tests\Feature;

use App\Models\KnowledgeBase;
use App\Models\Setting;
use App\Services\Chatbot\AiResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_suggestion_returns_the_original_knowledge_base_answer(): void
    {
        Setting::set('ai_enabled', '1');
        Setting::set('ai_api_key', 'ai-key');
        Setting::set('ai_base_url', 'https://api.test/v1');
        Setting::set('ai_model', 'test-model');

        $entry = KnowledgeBase::create([
            'title' => 'Cara Submit Artikel',
            'question' => 'Bagaimana cara submit artikel?',
            'keywords' => 'cara kirim naskah',
            'answer' => 'Silakan kirim naskah melalui website jurnal.',
            'link' => 'https://example.com/submit',
            'is_active' => true,
        ]);

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => '{"id":'.$entry->id.'}'],
                ]],
            ]),
        ]);

        $suggestion = app(AiResolver::class)->suggestAnswer(
            'bagaimana cara upload naskah?',
            KnowledgeBase::active()->get(),
        );

        Http::assertSent(fn ($request) => str_contains($request->url(), '/chat/completions'));
        $this->assertSame(
            'Silakan kirim naskah melalui website jurnal.'."\n\n".'https://example.com/submit',
            $suggestion,
        );
    }
}
