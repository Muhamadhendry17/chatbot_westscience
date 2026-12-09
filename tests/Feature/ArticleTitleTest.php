<?php

namespace Tests\Feature;

use App\Models\KnowledgeBase;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticleTitleTest extends TestCase
{
    use RefreshDatabase;

    private int $counter = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(['id' => 'out-1'], 200)]);

        Setting::set('gateway', 'waha');
        Setting::set('waha_url', 'http://waha.test');
        Setting::set('default_message', 'Silakan sebutkan jurnal atau topiknya, Kak.');

        $this->seedEntry([
            'title' => 'Fokus ESISCS',
            'question' => 'Apa fokus dan scope jurnal ESISCS?',
            'keywords' => 'ESISCS, fokus scope, The Eastasouth Journal of Information System and Computer Science, fokus, keamanan siber, jaringan komputer, sistem informasi',
            'answer' => 'ESISCS berfokus pada sistem informasi, komputer, keamanan siber, dan jaringan komputer.',
            'journal_code' => 'ESISCS',
            'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'fokus_scope',
            'months' => 'Januari, Mei, September',
        ]);

        $this->seedEntry([
            'title' => 'Urgent',
            'question' => 'Penting banget, deadline saya besok',
            'keywords' => 'urgent, ALL, Eastasouth Institute, urgent, deadline, dipercepat, wisuda, cepat',
            'answer' => 'Paham, kak, kamu kejar waktu ya. Saya bantu semaksimal bisa.',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'portal' => 'Eastasouth Institute',
            'category' => 'urgent',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedEntry(array $attributes): void
    {
        KnowledgeBase::create(array_merge([
            'knowledge_scope' => 'east_sanskara',
            'is_active' => true,
        ], $attributes));
    }

    private function send(string $text): void
    {
        $this->counter++;

        $this->postJson('/api/webhook/whatsapp/'.Setting::webhookSecret(), [
            'event' => 'message',
            'session' => 'default',
            'payload' => [
                'id' => 'm-'.$this->counter,
                'from' => '6281234567890@c.us',
                'fromMe' => false,
                'body' => $text,
            ],
        ])->assertOk();
    }

    private function replies(): Collection
    {
        return Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();
    }

    private function replyTo(string $text): string
    {
        $this->send($text);

        return mb_strtolower($this->replies()->implode(' '));
    }

    public function test_cybercrime_title_is_routed_to_esiscs_instead_of_urgent_reply(): void
    {
        $reply = $this->replyTo('Ancaman Cybercrime dan Pentingnya Literasi Keamanan Digital');

        $this->assertStringContainsString('esiscs', $reply);
        $this->assertStringNotContainsString('kejar waktu', $reply);
        $this->assertStringNotContainsString('deadline', $reply);
    }

    public function test_unmatched_title_asks_for_field_instead_of_guessing(): void
    {
        $reply = $this->replyTo('Kearifan Lokal dalam Upacara Adat Suku Baduy');

        $this->assertStringContainsString('judulnya sudah aku catat', $reply);
        $this->assertStringContainsString('bidangnya apa', $reply);
        $this->assertStringNotContainsString('kejar waktu', $reply);
    }
}
