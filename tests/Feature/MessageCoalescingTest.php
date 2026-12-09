<?php

namespace Tests\Feature;

use App\Jobs\ProcessIncomingMessage;
use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\IncomingMessageBatcher;
use App\Services\Chatbot\KnowledgeBaseImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class MessageCoalescingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response(['id' => 'out-1'], 200)]);

        Setting::set('gateway', 'waha');
        Setting::set('waha_url', 'http://waha.test');
        Setting::set('default_message', 'Silakan sebutkan jurnal atau topiknya, Kak.');

        $csv = glob(base_path('exports/eastasouth_institute_chatbot_knowledge_base_v6*'))[0];
        app(KnowledgeBaseImporter::class)->import($csv, true);
    }

    private function runJob(Message $message): void
    {
        (new ProcessIncomingMessage($message->id))->handle(
            app(ChatbotService::class),
            app(IncomingMessageBatcher::class),
        );
    }

    public function test_consecutive_messages_are_both_answered_with_latest_context(): void
    {
        config(['chatbot.coalesce_window_ms' => 300]);

        $this->assertBurstAnswered('ESAF', 'Maret', '6281999000200');
        $this->assertBurstAnswered('SAK', 'Januari', '6281999000201');
    }

    public function test_jmws_profile_and_schedule_are_both_answered(): void
    {
        config(['chatbot.coalesce_window_ms' => 300]);

        KnowledgeBase::create([
            'title' => 'Profil JMWS',
            'question' => 'Apa itu JMWS?',
            'keywords' => 'JMWS, Jurnal Multidisiplin West Science',
            'answer' => 'JMWS adalah jurnal Westscience Press, Sinta 5 dengan APC reguler Rp 500.000.',
            'journal_code' => 'JMWS',
            'journal_name' => 'Jurnal Multidisiplin West Science',
            'category' => 'profil',
            'months' => 'Januari-Desember',
            'knowledge_scope' => 'westscience',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'phone' => '6281999000202',
            'knowledge_scope' => 'westscience',
            'knowledge_scope_confirmed' => true,
            'selected_knowledge_scopes' => ['westscience'],
        ]);
        $first = $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'jurnal JMWS',
        ]);
        $second = $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'terbit kapan',
        ]);

        $this->runJob($first);
        $this->runJob($second);

        $firstText = $conversation->messages()
            ->where('direction', 'out')
            ->where('reply_to_message_id', $first->id)
            ->pluck('body')
            ->implode("\n");
        $secondText = $conversation->messages()
            ->where('direction', 'out')
            ->where('reply_to_message_id', $second->id)
            ->pluck('body')
            ->implode("\n");

        $this->assertStringContainsString('JMWS', $firstText);
        $this->assertStringContainsString('Rp 500.000', $firstText);
        $this->assertStringContainsString('JMWS', $secondText);
        $this->assertStringContainsString('Januari-Desember', $secondText);
        $this->assertStringNotContainsString('17 jurnal', $secondText);
    }

    public function test_latest_inbound_journal_wins_over_older_bot_context(): void
    {
        $esaf = KnowledgeBase::where('journal_code', 'ESAF')
            ->where('category', 'profil')
            ->firstOrFail();

        $conversation = Conversation::create(['phone' => '6281999000203']);
        $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'jurnal ESAF',
        ]);
        $conversation->messages()->create([
            'direction' => 'out',
            'sender' => 'bot',
            'body' => 'ESAF adalah jurnal Eastasouth Scientific Journals.',
            'knowledge_base_id' => $esaf->id,
            'processed_at' => now(),
        ]);

        $first = $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'jurnal ESLE',
        ]);
        $second = $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'terbit kapan',
        ]);

        $this->runJob($second);

        $secondText = $conversation->messages()
            ->where('direction', 'out')
            ->where('reply_to_message_id', $second->id)
            ->pluck('body')
            ->implode("\n");

        $this->assertStringContainsString('ESLE', $secondText);
        $this->assertStringNotContainsString('ESAF', $secondText);
        $this->assertStringNotContainsString('17 jurnal', $secondText);
        $this->assertNull($first->fresh()->processed_at);
    }

    private function assertBurstAnswered(string $code, string $month, string $phone): void
    {
        $conversation = Conversation::create(['phone' => $phone]);
        $first = $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'jurnal '.$code,
        ]);
        $second = $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'terbit kapan',
        ]);

        $this->runJob($first);

        $this->assertNull($first->fresh()->processed_at);
        $this->assertSame(0, $conversation->messages()->where('direction', 'out')->count());

        $this->runJob($second);

        $this->assertNotNull($first->fresh()->processed_at);
        $this->assertNotNull($second->fresh()->processed_at);

        $firstText = $conversation->messages()
            ->where('direction', 'out')
            ->where('reply_to_message_id', $first->id)
            ->orderBy('id')
            ->pluck('body')
            ->implode("\n");
        $secondText = $conversation->messages()
            ->where('direction', 'out')
            ->where('reply_to_message_id', $second->id)
            ->orderBy('id')
            ->pluck('body')
            ->implode("\n");

        $this->assertStringContainsString($code, $firstText);
        $this->assertStringContainsString('adalah jurnal', $firstText);
        $this->assertStringNotContainsString('Jadwal terbit', $firstText);
        $this->assertStringContainsString($code, $secondText);
        $this->assertStringContainsString($month, $secondText);
        $this->assertStringNotContainsString('17 jurnal', $secondText);
        $this->assertStringNotContainsString('WSBM', $secondText);
        $this->assertTrue((bool) $first->fresh()->is_answered);
        $this->assertTrue((bool) $second->fresh()->is_answered);
    }
}
