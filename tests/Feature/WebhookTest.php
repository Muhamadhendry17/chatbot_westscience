<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Models\User;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\ConversationFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private ?string $lidPhoneNumber = null;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(function ($request) {
            if (str_contains($request->url(), 'down.test/')) {
                return Http::response('boom', 500);
            }

            if (str_contains($request->url(), '/lids/')) {
                $pn = $this->lidPhoneNumber ? $this->lidPhoneNumber.'@c.us' : null;

                return Http::response(['pn' => $pn], 200);
            }

            return Http::response(['id' => 'out-1'], 200);
        });

        Setting::set('gateway', 'waha');
        Setting::set('waha_url', 'http://waha.test');

        KnowledgeBase::create([
            'title' => 'Cara Submit Artikel',
            'question' => 'Bagaimana cara submit artikel?',
            'keywords' => 'cara kirim naskah, mau submit artikel',
            'answer' => 'Silakan submit melalui website jurnal.',
            'link' => 'https://example.com/submit',
            'category' => 'submission',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'knowledge_scope' => 'east_sanskara',
            'is_active' => true,
        ]);
    }

    private function url(?string $secret = null): string
    {
        return '/api/webhook/whatsapp/'.($secret ?? Setting::webhookSecret());
    }

    private function waha(string $id, string $text, string $from = '6281234567890@c.us', bool $fromMe = false): array
    {
        return ['event' => 'message', 'session' => 'default', 'payload' => [
            'id' => $id, 'from' => $from, 'fromMe' => $fromMe, 'body' => $text,
        ]];
    }

    private function assertReplySent(string $contains): void
    {
        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/sendText')
            && str_contains($request['text'], $contains));
    }

    public function test_answers_from_knowledge_base_without_a_link_until_it_is_requested(): void
    {
        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah'))->assertOk();

        $this->assertReplySent('Silakan submit melalui website jurnal.');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/sendText')
            && str_contains((string) ($request['text'] ?? ''), 'http'));
        $this->assertDatabaseHas('messages', ['direction' => 'in', 'is_answered' => true]);
        $this->assertDatabaseHas('messages', ['direction' => 'out', 'sender' => 'bot', 'status' => 'sent']);
    }

    public function test_waha_lid_is_resolved_to_the_whatsapp_phone_number(): void
    {
        $lid = '243756573937805@lid';
        $phone = '6281234567890';
        $this->lidPhoneNumber = $phone;

        $this->postJson($this->url(), $this->waha('lid-1', 'cara kirim naskah', $lid))->assertOk();

        $this->assertDatabaseHas('conversations', [
            'phone' => $phone,
            'chat_id' => $lid,
        ]);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/sendText')
            && $request['chatId'] === $lid);
    }

    public function test_unresolved_waha_lid_is_not_displayed_as_a_phone_number(): void
    {
        $lid = '243756573937805@lid';

        $this->postJson($this->url(), $this->waha('lid-2', 'cara kirim naskah', $lid))->assertOk();

        $conversation = Conversation::firstOrFail();

        $this->assertSame('lid:243756573937805', $conversation->phone);
        $this->assertSame('Kontak WhatsApp', $conversation->displayName());
        $this->assertSame('Nomor tidak tersedia (disamarkan WhatsApp)', $conversation->displayPhone());
    }

    public function test_resolved_lid_is_merged_into_an_existing_phone_conversation(): void
    {
        $lid = '243756573937805@lid';
        $phone = '6281234567890';

        $existing = Conversation::create(['phone' => $phone, 'name' => 'Budi']);
        $existing->messages()->create(['direction' => 'in', 'sender' => 'customer', 'body' => 'pesan lama']);

        $this->postJson($this->url(), $this->waha('lid-3', 'cara kirim naskah', $lid))->assertOk();

        $placeholder = Conversation::where('phone', 'lid:243756573937805')->firstOrFail();

        Cache::forget('waha:lid-phone:'.sha1($lid));
        $this->lidPhoneNumber = $phone;

        $this->postJson($this->url(), $this->waha('lid-4', 'cara kirim naskah lagi', $lid))->assertOk();

        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseHas('conversations', [
            'id' => $existing->id,
            'phone' => $phone,
            'chat_id' => $lid,
        ]);
        $this->assertDatabaseMissing('conversations', ['id' => $placeholder->id]);
        $this->assertDatabaseHas('messages', ['conversation_id' => $existing->id, 'external_id' => 'lid-3']);
        $this->assertDatabaseHas('messages', ['conversation_id' => $existing->id, 'external_id' => 'lid-4']);
    }

    public function test_does_not_append_link_for_a_plain_question(): void
    {
        KnowledgeBase::create([
            'title' => 'Profil Jurnal Uji',
            'question' => 'Apa itu jurnal uji?',
            'keywords' => 'jurnal uji, profil jurnal uji',
            'answer' => 'Jurnal Uji adalah jurnal ilmiah untuk pengujian. Situs resmi: https://example.com/inline.',
            'link' => 'https://example.com/profil',
            'category' => 'profil',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'apa itu jurnal uji'))->assertOk();

        $this->assertReplySent('Jurnal Uji adalah jurnal ilmiah');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/sendText')
            && str_contains((string) ($request['text'] ?? ''), 'http'));
    }

    public function test_replies_like_an_admin_without_source_citations(): void
    {
        KnowledgeBase::create([
            'title' => 'SINTA SMB',
            'question' => 'SMB SINTA berapa?',
            'keywords' => 'smb sinta, sinta smb',
            'answer' => 'Pengumuman di situs resmi SMB menyebut akreditasi SINTA 4. Ini merujuk pengumuman jurnal, bukan pengecekan status peringkat real-time pada basis data SINTA; pastikan periode akreditasi jika penting untuk persyaratan institusi.',
            'journal_code' => 'SMB',
            'category' => 'sinta',
            'is_active' => true,
        ]);

        KnowledgeBase::create([
            'title' => 'APC SMB',
            'question' => 'Berapa APC SMB?',
            'keywords' => 'smb apc, apc smb',
            'answer' => 'Biaya publikasi (APC) SMB menurut halaman resmi biaya/kebijakan: Rp 750.000. Besaran dapat berubah; verifikasi nominal, syarat, dan cara bayar langsung melalui halaman jurnal sebelum melakukan transaksi.',
            'journal_code' => 'SMB',
            'category' => 'apc',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'smb sinta berapa?'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'berapa apc smb?'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('SMB sudah terakreditasi SINTA 4.', $replies[0]);
        $this->assertStringContainsString('Biaya publikasi (APC) SMB: Rp 750.000.', $replies[1]);

        foreach ($replies as $reply) {
            $this->assertStringNotContainsString('menurut', $reply);
            $this->assertStringNotContainsString('situs resmi', $reply);
            $this->assertStringNotContainsString('halaman resmi', $reply);
            $this->assertStringNotContainsString('pengumuman', $reply);
            $this->assertStringNotContainsString('verifikasi', $reply);
        }
    }

    public function test_answers_both_issns_for_the_named_journal(): void
    {
        foreach ([
            ['eissn', 'e-ISSN SMB yang tercantum dalam sumber resmi: 2963-024X.'],
            ['pissn', 'p-ISSN SMB menurut halaman resmi jurnal: 2985-7783.'],
        ] as [$category, $answer]) {
            KnowledgeBase::create([
                'title' => strtoupper($category).' SMB',
                'question' => 'Berapa '.$category.' SMB?',
                'keywords' => 'smb '.$category,
                'answer' => $answer,
                'journal_code' => 'SMB',
                'journal_name' => 'Sanskara Manajemen dan Bisnis',
                'category' => $category,
                'is_active' => true,
            ]);
        }

        $this->postJson($this->url(), $this->waha('m1', 'ISSN SMB berapa'))->assertOk();

        $reply = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->last();

        $this->assertStringContainsString('e-ISSN SMB: 2963-024X.', $reply);
        $this->assertStringContainsString('p-ISSN SMB: 2985-7783.', $reply);
    }

    public function test_sends_link_when_user_asks_for_it(): void
    {
        KnowledgeBase::create([
            'title' => 'Profil Jurnal Uji',
            'question' => 'Apa itu jurnal UJI?',
            'keywords' => 'UJI, profil jurnal UJI',
            'answer' => 'Jurnal Uji adalah jurnal ilmiah untuk pengujian. Situs resmi: https://example.com/inline.',
            'link' => 'https://example.com/profil',
            'journal_code' => 'UJI',
            'journal_name' => 'Jurnal Uji',
            'category' => 'profil',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'minta link UJI'))->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->url(), '/api/sendText')
            && str_contains((string) ($request['text'] ?? ''), 'https://example.com/profil'));
    }

    public function test_suggests_journals_when_user_mentions_a_field(): void
    {
        KnowledgeBase::create([
            'title' => 'Fokus ESMB',
            'question' => 'Apa fokus dan scope jurnal ESMB?',
            'journal_code' => 'ESMB',
            'journal_name' => 'The Eastasouth Management and Business',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'fokus_scope',
            'months' => 'Januari, Mei, September',
            'keywords' => 'ESMB, manajemen dan bisnis',
            'answer' => 'Fokus ESMB adalah manajemen dan bisnis: strategi, pemasaran, SDM, dan kewirausahaan.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'ada jurnal tentang manajemen?'))->assertOk();

        $this->assertReplySent('ESMB');
        $this->assertReplySent('paling relevan');
        $this->assertReplySent('Januari, Mei, September');
    }

    public function test_scope_word_with_a_field_lists_matching_journals_without_the_word_jurnal(): void
    {
        KnowledgeBase::create([
            'title' => 'Fokus SMB',
            'question' => 'Apa fokus dan scope jurnal SMB?',
            'journal_code' => 'SMB',
            'journal_name' => 'Sanskara Manajemen dan Bisnis',
            'portal' => 'Sanskara Journals',
            'category' => 'fokus_scope',
            'months' => 'Maret, Juli, November',
            'keywords' => 'SMB, manajemen dan bisnis',
            'answer' => 'Fokus SMB adalah manajemen dan bisnis: strategi, pemasaran, SDM, dan kewirausahaan.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'ini scope manajemen'))->assertOk();

        $this->assertReplySent('paling relevan');
        $this->assertReplySent('SMB — Sanskara Manajemen dan Bisnis (terbit: Maret, Juli, November)');
    }

    public function test_field_question_with_schedule_shows_only_relevant_journals_and_their_months(): void
    {
        KnowledgeBase::create([
            'title' => 'Fokus ESMB',
            'question' => 'Apa fokus dan scope jurnal ESMB?',
            'journal_code' => 'ESMB',
            'journal_name' => 'The Eastasouth Management and Business',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'fokus_scope',
            'months' => 'Januari, Mei, September',
            'keywords' => 'ESMB, manajemen dan bisnis',
            'answer' => 'Fokus ESMB adalah manajemen dan bisnis: strategi, pemasaran, SDM, dan kewirausahaan.',
            'is_active' => true,
        ]);

        KnowledgeBase::create([
            'title' => 'Fokus ESLHR',
            'question' => 'Apa fokus dan scope jurnal ESLHR?',
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'fokus_scope',
            'months' => 'Februari, Juni, Oktober',
            'keywords' => 'ESLHR, hukum dan HAM',
            'answer' => 'Fokus ESLHR adalah ilmu hukum dan hak asasi manusia.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'Halo, apa ada jurnal scope manajemen dan kapan terbitnya'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $reply = $replies->implode(' ');

        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringContainsString('Januari, Mei, September', $reply);
        $this->assertStringNotContainsString('ESLHR', $reply);
        $this->assertStringNotContainsString('Total ada', $reply);
    }

    public function test_answers_publishing_months_for_a_specific_journal(): void
    {
        KnowledgeBase::create([
            'title' => 'Profil ESLHR',
            'question' => 'Apa itu jurnal ESLHR?',
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'profil',
            'months' => 'Februari, Juni, Oktober',
            'keywords' => 'ESLHR, profil jurnal ESLHR',
            'answer' => 'Profil ESLHR.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'kapan jurnal ESLHR terbit'))->assertOk();

        $this->assertReplySent('Februari, Juni, Oktober');
        $this->assertReplySent('Jadwal terbit jurnal ESLHR');
    }

    public function test_remembers_the_journal_when_asked_about_its_schedule_next(): void
    {
        KnowledgeBase::create([
            'title' => 'Profil ESLHR',
            'question' => 'Apa itu jurnal ESLHR?',
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'profil',
            'months' => 'Februari, Juni, Oktober',
            'keywords' => 'ESLHR, profil jurnal ESLHR',
            'answer' => 'Profil ESLHR.',
            'is_active' => true,
        ]);

        KnowledgeBase::create([
            'title' => 'Profil ESMB',
            'question' => 'Apa itu jurnal ESMB?',
            'journal_code' => 'ESMB',
            'journal_name' => 'The Eastasouth Management and Business',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'profil',
            'months' => 'Januari, Mei, September',
            'keywords' => 'ESMB, profil jurnal ESMB',
            'answer' => 'Profil ESMB.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'apa itu jurnal ESLHR?'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'kapan terbitnya?'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('Jadwal terbit jurnal ESLHR', $replies->last());
        $this->assertStringContainsString('Februari, Juni, Oktober', $replies->last());
        $this->assertStringNotContainsString('Januari, Mei, September', $replies->last());
    }

    public function test_lists_all_publishing_schedules_when_asked_generally(): void
    {
        foreach ([
            ['ESMB', 'The Eastasouth Management and Business', 'Januari, Mei, September'],
            ['ESLHR', 'The Easta Journal Law and Human Rights', 'Februari, Juni, Oktober'],
        ] as [$code, $name, $months]) {
            KnowledgeBase::create([
                'title' => 'Fokus '.$code,
                'question' => 'Apa fokus jurnal '.$code.'?',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => $months,
                'keywords' => $code.', fokus jurnal '.$code,
                'answer' => 'Fokus '.$code.'.',
                'is_active' => true,
            ]);
        }

        $this->postJson($this->url(), $this->waha('m1', 'jadwal terbit semua jurnal apa saja?'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $reply = $replies->implode("\n");

        $this->assertStringContainsString('Jadwal terbit 2 jurnal', $reply);
        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringContainsString('Januari, Mei, September', $reply);
        $this->assertStringContainsString('ESLHR', $reply);
        $this->assertStringContainsString('Februari, Juni, Oktober', $reply);
    }

    public function test_remembers_the_journal_discussed_in_previous_messages(): void
    {
        KnowledgeBase::create([
            'title' => 'Biaya Publikasi ESLHR',
            'question' => 'Berapa biaya publikasi jurnal ESLHR?',
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'apc',
            'months' => 'Februari, Juni, Oktober',
            'keywords' => 'ESLHR, ESLHR apc, ESLHR biaya publikasi',
            'answer' => 'Biaya publikasi (APC) ESLHR Rp 500.000.',
            'link' => 'https://example.com/eslhr',
            'is_active' => true,
        ]);

        KnowledgeBase::create([
            'title' => 'Biaya Publikasi ESMB',
            'question' => 'Berapa biaya publikasi jurnal ESMB?',
            'journal_code' => 'ESMB',
            'journal_name' => 'The Eastasouth Management and Business',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'apc',
            'months' => 'Januari, Mei, September',
            'keywords' => 'ESMB, ESMB apc, ESMB biaya publikasi',
            'answer' => 'Biaya publikasi (APC) ESMB Rp 1.750.000.',
            'link' => 'https://example.com/esmb',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'berapa biaya publikasi jurnal ESLHR?'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'kalau biayanya?'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('Rp 500.000', $replies->last());
        $this->assertStringNotContainsString('Rp 1.750.000', $replies->last());
    }

    public function test_lists_journals_by_month_without_links(): void
    {
        KnowledgeBase::create([
            'title' => 'Profil ESLHR',
            'question' => 'Apa itu jurnal ESLHR?',
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'profil',
            'months' => 'Februari, Juni, Oktober',
            'answer' => 'Profil ESLHR.',
            'is_active' => true,
        ]);

        KnowledgeBase::create([
            'title' => 'Profil ESMB',
            'question' => 'Apa itu jurnal ESMB?',
            'journal_code' => 'ESMB',
            'journal_name' => 'The Eastasouth Management and Business',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'profil',
            'months' => 'Januari, Mei, September',
            'answer' => 'Profil ESMB.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'jurnal di bulan februari'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $reply = $replies->implode("\n");

        $this->assertStringContainsString('Februari', $reply);
        $this->assertStringContainsString('ESLHR', $reply);
        $this->assertStringNotContainsString('ESMB', $reply);
        $this->assertStringNotContainsString('http', $reply);
    }

    public function test_shows_typing_before_bot_reply_and_clears_it_afterward(): void
    {
        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah'))->assertOk();

        $requests = Http::recorded()->map(fn ($requestAndResponse) => $requestAndResponse[0])->values();

        $this->assertSame(
            ['/api/default/presence', '/api/sendText', '/api/default/presence'],
            $requests->map(fn ($request) => parse_url($request->url(), PHP_URL_PATH))->all(),
        );
        $this->assertSame('typing', $requests[0]['presence']);
        $this->assertSame('paused', $requests[2]['presence']);
    }

    public function test_still_sends_reply_when_typing_indicator_fails(): void
    {
        Http::fake([
            '*/presence' => Http::response(['message' => 'failed'], 500),
            '*' => Http::response(['id' => 'out-1'], 200),
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah'))->assertOk();

        $this->assertReplySent('Silakan submit melalui website jurnal.');
        $this->assertDatabaseHas('messages', ['direction' => 'out', 'status' => 'sent']);
    }

    public function test_sends_configured_default_message_when_nothing_matches(): void
    {
        Setting::set('default_message', 'Pesan default uji');

        $this->postJson($this->url(), $this->waha('m1', 'qwerty zxcvbn'))->assertOk();

        $this->assertReplySent('Pesan default uji');
        $this->assertDatabaseHas('messages', ['direction' => 'in', 'is_answered' => false]);
        $this->assertDatabaseHas('fallback_questions', ['message' => 'qwerty zxcvbn']);
    }

    public function test_third_fallback_within_the_window_offers_the_journal_list(): void
    {
        $this->postJson($this->url(), $this->waha('m1', 'qwerty zxcvbn'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'asdfgh jklmn'))->assertOk();
        $this->postJson($this->url(), $this->waha('m3', 'poiuyt lkjhg'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $last = $replies->last();

        $this->assertStringContainsString('daftar jurnal', $last);
        $this->assertStringContainsString('Eastasouth Institute', $last);
        $this->assertStringContainsString('Sanskara Journals', $last);
        $this->assertStringContainsString('WestScience Press', $last);
    }

    public function test_numeric_reply_to_fallback_is_answered_from_knowledge_base(): void
    {
        KnowledgeBase::where('title', 'Cara Submit Artikel')->delete();

        KnowledgeBase::create([
            'title' => 'Cara Submit Artikel (Umum)',
            'question' => 'Bagaimana cara submit artikel ke Eastasouth?',
            'keywords' => 'cara submit artikel, kirim naskah',
            'answer' => 'Pilih jurnal yang sesuai, daftar akun OJS, lalu klik New Submission.',
            'link' => 'https://example.com/eslhr-submission',
            'journal_code' => 'ALL',
            'category' => 'submission',
            'is_active' => true,
        ]);

        Setting::set('default_message', 'Ketik angkanya aja: 1 daftar jurnal, 2 cara submit artikel');

        $this->postJson($this->url(), $this->waha('m1', 'berapa harga sepatu'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', '2'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('Pilih jurnal yang sesuai', $replies->last());
        $this->assertStringNotContainsString('https://example.com/eslhr-submission', $replies->last());
        $this->assertDatabaseHas('messages', ['direction' => 'in', 'body' => '2', 'is_answered' => true]);
    }

    public function test_numeric_option_continues_the_journal_being_discussed(): void
    {
        KnowledgeBase::create([
            'title' => 'Kebijakan APC Umum',
            'question' => 'Apakah semua jurnal Eastasouth gratis publikasi?',
            'keywords' => 'apc, biaya publikasi',
            'answer' => 'Tidak. Tiap jurnal punya APC sendiri.',
            'journal_code' => 'ALL',
            'category' => 'apc',
            'is_active' => true,
        ]);

        KnowledgeBase::create([
            'title' => 'Biaya Publikasi ESLHR',
            'question' => 'Berapa biaya publikasi jurnal ESLHR?',
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'apc',
            'keywords' => 'ESLHR, ESLHR apc, ESLHR biaya publikasi',
            'answer' => 'Biaya publikasi (APC) ESLHR Rp 500.000.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'berapa biaya publikasi jurnal ESLHR?'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'nomor 3'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('Rp 500.000', $replies->last());
        $this->assertStringNotContainsString('Tiap jurnal punya APC sendiri', $replies->last());
    }

    public function test_numeric_option_one_lists_journals_without_links(): void
    {
        foreach ([['ESLHR', 'The Easta Journal Law and Human Rights'], ['ESMB', 'The Eastasouth Management and Business']] as [$code, $name]) {
            KnowledgeBase::create([
                'title' => 'Profil '.$code,
                'question' => 'Apa itu jurnal '.$code.'?',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'profil',
                'answer' => 'Profil '.$code.'.',
                'is_active' => true,
            ]);
        }

        $this->postJson($this->url(), $this->waha('m1', '1'))->assertOk();

        $reply = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->implode("\n");

        $this->assertStringContainsString('ESLHR', $reply);
        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringNotContainsString('http', $reply);
    }

    public function test_numeric_option_for_journal_choice_asks_for_the_field(): void
    {
        $this->postJson($this->url(), $this->waha('m1', '6'))->assertOk();

        $this->assertReplySent('Bidang dan judulnya tentang apa');
    }

    public function test_numeric_option_for_review_time_generalizes_without_a_journal(): void
    {
        KnowledgeBase::create([
            'title' => 'Lama Review ESLHR',
            'question' => 'Berapa lama proses review atau publikasi di ESLHR?',
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'lama_review',
            'answer' => 'Keterangan proses review di portal ESLHR mencantumkan perkiraan peninjauan rata-rata sekitar satu bulan dan publikasi sekitar tiga bulan.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', '4'))->assertOk();

        $reply = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->implode("\n");

        $this->assertStringContainsString('satu bulan', $reply);
        $this->assertStringContainsString('jurnal-jurnal Eastasouth', $reply);
        $this->assertStringNotContainsString('portal ESLHR', $reply);
    }

    public function test_numeric_option_for_template_uses_context_journal_and_sends_link(): void
    {
        KnowledgeBase::create([
            'title' => 'Biaya Publikasi SISH',
            'question' => 'Berapa biaya publikasi jurnal SISH?',
            'journal_code' => 'SISH',
            'journal_name' => 'Sanskara Ilmu Sosial dan Humaniora',
            'portal' => 'Sanskara Journals',
            'category' => 'apc',
            'keywords' => 'SISH, SISH apc, SISH biaya publikasi',
            'answer' => 'Biaya publikasi (APC) SISH Rp 600.000.',
            'is_active' => true,
        ]);

        KnowledgeBase::create([
            'title' => 'Template SISH',
            'question' => 'Di mana download template jurnal SISH?',
            'journal_code' => 'SISH',
            'journal_name' => 'Sanskara Ilmu Sosial dan Humaniora',
            'portal' => 'Sanskara Journals',
            'category' => 'template',
            'answer' => 'Template terbaru SISH tersedia di situs jurnalnya.',
            'link' => 'https://example.com/sish-template',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'berapa biaya publikasi jurnal SISH?'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'nomor lima'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('Ini link template SISH', $replies->last());
        $this->assertStringContainsString('https://example.com/sish-template', $replies->last());
    }

    public function test_off_topic_message_after_journal_discussion_is_declined_and_recorded(): void
    {
        KnowledgeBase::create([
            'title' => 'Profil EJINCS',
            'question' => 'Apa itu jurnal EJINCS?',
            'journal_code' => 'EJINCS',
            'journal_name' => 'Easta Journal of Innovative Community Services',
            'portal' => 'Eastasouth Journals of Community Service',
            'category' => 'profil',
            'keywords' => 'EJINCS, pengabdian kepada masyarakat',
            'answer' => 'EJINCS adalah jurnal pengabdian kepada masyarakat.',
            'is_active' => true,
        ]);

        Setting::set('default_message', 'MENU FALLBACK UJI');

        $this->postJson($this->url(), $this->waha('m1', 'apa itu jurnal EJINCS?'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'berapa harga seblak'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringNotContainsString('MENU FALLBACK UJI', $replies->last());
        $this->assertMatchesRegularExpression('/di luar topik|belum bisa bantu|bukan bidangku/u', $replies->last());
        $this->assertDatabaseHas('messages', [
            'direction' => 'in',
            'body' => 'berapa harga seblak',
            'is_answered' => false,
        ]);
        $this->assertDatabaseHas('fallback_questions', ['message' => 'berapa harga seblak']);
    }

    public function test_bare_greeting_and_intent_after_journal_discussion_are_not_answered_as_journal(): void
    {
        KnowledgeBase::create([
            'title' => 'Profil EJINCS',
            'question' => 'Apa itu jurnal EJINCS?',
            'journal_code' => 'EJINCS',
            'journal_name' => 'Easta Journal of Innovative Community Services',
            'portal' => 'Eastasouth Journals of Community Service',
            'category' => 'profil',
            'keywords' => 'EJINCS, pengabdian kepada masyarakat',
            'answer' => 'EJINCS adalah jurnal pengabdian kepada masyarakat.',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('m1', 'apa itu jurnal EJINCS?'))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'pagi'))->assertOk();
        $this->postJson($this->url(), $this->waha('m3', 'mau tanya'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $replies[2]);
        $this->assertStringContainsString('Silakan tanya soal jurnal Eastasouth', $replies[3]);
        $this->assertStringContainsString('Sanskara Journals', $replies[3]);
        $this->assertStringContainsString('WestScience Press', $replies[3]);
        $this->assertStringNotContainsString('EJINCS adalah jurnal pengabdian', $replies[2]);
        $this->assertStringNotContainsString('EJINCS adalah jurnal pengabdian', $replies[3]);
    }

    public function test_bare_kak_opener_gets_the_time_based_greeting(): void
    {
        $this->postJson($this->url(), $this->waha('bare-kak', 'kak'))->assertOk();

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertStringContainsString('Hi Researcher!', $replies[0]);
        $this->assertStringContainsString('Eastasouth Institute', implode(' ', $replies->all()));
        $this->assertStringNotContainsString('Silakan tanya soal jurnal', implode(' ', $replies->all()));
    }

    public function test_inactive_knowledge_base_is_never_used(): void
    {
        KnowledgeBase::query()->update(['is_active' => false]);
        Setting::set('default_message', 'Pesan default uji');

        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah'))->assertOk();

        $this->assertReplySent('Pesan default uji');
    }

    public function test_duplicate_webhook_gets_one_reply(): void
    {
        $this->postJson($this->url(), $this->waha('same', 'cara kirim naskah'))->assertOk();
        $this->postJson($this->url(), $this->waha('same', 'cara kirim naskah'))->assertOk();

        Http::assertSentCount(3);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_duplicate_webhook_retries_an_incoming_message_left_unprocessed(): void
    {
        $conversation = Conversation::create(['phone' => '6281234567890']);
        $conversation->messages()->create([
            'direction' => 'in',
            'sender' => 'customer',
            'body' => 'cara kirim naskah',
            'external_id' => 'pending-retry',
        ]);

        $this->postJson($this->url(), $this->waha('pending-retry', 'cara kirim naskah'))->assertOk()
            ->assertJson(['duplicate' => true]);

        $this->assertDatabaseCount('messages', 2);
        $incoming = Message::where('external_id', 'pending-retry')->firstOrFail();
        $this->assertNotNull($incoming->processed_at);
        $this->assertTrue($incoming->is_answered);
        $this->assertDatabaseHas('messages', ['direction' => 'out', 'status' => 'sent']);
    }

    public function test_identical_messages_without_external_ids_are_both_processed(): void
    {
        $payload = $this->waha('same-text', 'cara kirim naskah');
        unset($payload['payload']['id']);

        $this->postJson($this->url(), $payload)->assertOk();
        $this->postJson($this->url(), $payload)->assertOk();

        $this->assertDatabaseCount('messages', 4);
        $this->assertSame(2, Message::where('direction', 'in')->count());
        $this->assertSame(2, Message::where('direction', 'out')->count());
    }

    public function test_failed_bot_reply_is_unanswered_and_can_be_retried(): void
    {
        Setting::set('waha_url', 'http://down.test');

        $this->postJson($this->url(), $this->waha('failed-send', 'cara kirim naskah'))->assertOk();

        $incoming = Message::where('direction', 'in')->firstOrFail();
        $outgoing = Message::where('direction', 'out')->firstOrFail();

        $this->assertFalse($incoming->is_answered);
        $this->assertSame($incoming->id, $outgoing->reply_to_message_id);
        $this->assertSame('failed', $outgoing->status);

        Setting::set('waha_url', 'http://waha.test');
        $retried = app(ChatbotService::class)->retryFailedMessage($outgoing);

        $this->assertSame('sent', $retried->status);
        $this->assertTrue($incoming->fresh()->is_answered);
        $this->assertDatabaseCount('messages', 2);
    }

    public function test_admin_can_retry_a_failed_bot_message_from_the_conversation_view(): void
    {
        Setting::set('waha_url', 'http://down.test');
        $this->postJson($this->url(), $this->waha('admin-retry', 'cara kirim naskah'))->assertOk();

        $conversation = Conversation::firstOrFail();
        $outgoing = Message::where('direction', 'out')->firstOrFail();
        Setting::set('waha_url', 'http://waha.test');

        Livewire::actingAs(User::create([
            'name' => 'Admin',
            'email' => 'admin@example.test',
            'password' => 'test-password',
        ]))
            ->test(\App\Livewire\Conversations::class)
            ->set('selectedId', $conversation->id)
            ->call('retryFailedMessage', $outgoing->id)
            ->assertHasNoErrors()
            ->assertSee('Pesan berhasil dikirim ulang.');

        $this->assertSame('sent', $outgoing->fresh()->status);
    }

    public function test_failed_replies_with_multiple_parts_stay_unanswered_until_all_parts_send(): void
    {
        Setting::set('waha_url', 'http://down.test');
        KnowledgeBase::create([
            'title' => 'Multi-part answer',
            'question' => 'How do I send a two-part test manuscript?',
            'keywords' => 'kirim naskah uji dua bagian khusus',
            'answer' => "Bagian pertama menjelaskan cara menyiapkan dokumen dan memeriksa semua syarat pengiriman naskah sebelum membuka portal submission. Bagian kedua menjelaskan langkah mengunggah berkas serta memantau status artikel setelah proses pengiriman selesai.",
            'category' => 'submission',
            'journal_code' => 'ALL',
            'is_active' => true,
        ]);

        $this->postJson($this->url(), $this->waha('multipart', 'kirim naskah uji dua bagian khusus'))->assertOk();

        $incoming = Message::where('direction', 'in')->firstOrFail();
        $failedReplies = Message::where('direction', 'out')->where('status', 'failed')->get();

        $this->assertCount(2, $failedReplies);
        $this->assertFalse($incoming->fresh()->is_answered);

        Setting::set('waha_url', 'http://waha.test');
        app(ChatbotService::class)->retryFailedMessage($failedReplies->first());
        $this->assertFalse($incoming->fresh()->is_answered);

        app(ChatbotService::class)->retryFailedMessage($failedReplies->last());
        $this->assertTrue($incoming->fresh()->is_answered);
    }

    public function test_no_reply_when_admin_has_taken_over(): void
    {
        Conversation::create(['phone' => '6281234567890', 'bot_paused_until' => now()->addHour()]);

        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah'))->assertOk();

        Http::assertNothingSent();
        $this->assertDatabaseHas('messages', ['direction' => 'in', 'body' => 'cara kirim naskah', 'is_answered' => null]);
    }

    public function test_no_reply_when_bot_is_disabled(): void
    {
        Setting::set('bot_enabled', '0');

        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah'))->assertOk();

        Http::assertNothingSent();
        $this->assertDatabaseCount('messages', 1);
    }

    public function test_wrong_secret_is_rejected(): void
    {
        $this->postJson($this->url('salah'), $this->waha('m1', 'cara kirim naskah'))->assertForbidden();

        Http::assertNothingSent();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_ignores_own_messages_and_groups(): void
    {
        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah', fromMe: true))->assertOk();
        $this->postJson($this->url(), $this->waha('m2', 'cara kirim naskah', from: '120363@g.us'))->assertOk();

        Http::assertNothingSent();
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_failed_send_is_recorded(): void
    {
        Setting::set('waha_url', 'http://down.test');

        $this->postJson($this->url(), $this->waha('m1', 'cara kirim naskah'))->assertOk();

        $this->assertDatabaseHas('messages', ['direction' => 'out', 'status' => 'failed']);
    }

    public function test_fonnte_payload_is_understood(): void
    {
        Setting::set('gateway', 'fonnte');
        Setting::set('fonnte_token', 'tok');

        $this->post($this->url(), ['sender' => '6281234567890', 'message' => 'mau submit artikel', 'name' => 'Budi'])->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.fonnte.com/send')
            && str_contains($r['message'], 'Silakan submit melalui website jurnal.')
            && ! str_contains($r['message'], 'http'));
    }

    public function test_greeting_returns_friendly_intro_without_menu(): void
    {
        Setting::set('gateway', 'fonnte');
        Setting::set('fonnte_token', 'tok');

        $this->post($this->url(), [
            'sender' => '6281234567890',
            'message' => 'Assalamualaikum',
            'name' => 'Budi',
        ])->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.fonnte.com/send')
            && str_contains($r['message'], 'Selamat datang di Eastasouth Institute')
            && ! str_contains($r['message'], '1. Jurnal dan portal'));

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), 'api.fonnte.com/send'))
            ->map(fn ($pair) => $pair[0]['message'])
            ->values();

        $this->assertCount(3, $replies);
        $this->assertSame('Waalaikumsalam, kak.', $replies[0]);
        $this->assertSame(ConversationFlow::timeBasedGreeting(), $replies[1]);
        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $replies[2]);
    }

    public function test_menu_keyword_gets_help_without_numbered_options(): void
    {
        Setting::set('gateway', 'fonnte');
        Setting::set('fonnte_token', 'tok');

        $this->post($this->url(), [
            'sender' => '6281234567890',
            'message' => 'menu',
        ])->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.fonnte.com/send')
            && str_contains($r['message'], 'Tidak pakai menu'));
    }

    public function test_free_text_question_is_answered_from_knowledge_base(): void
    {
        Setting::set('gateway', 'fonnte');
        Setting::set('fonnte_token', 'tok');

        $this->post($this->url(), [
            'sender' => '6281234567890',
            'message' => 'Halo kak, saya mau tanya cara submit artikel',
        ])->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.fonnte.com/send')
            && str_contains($r['message'], 'Silakan submit melalui website jurnal.'));
    }
}
