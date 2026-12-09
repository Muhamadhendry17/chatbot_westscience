<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\Setting;
use App\Services\Chatbot\InstitutionRouter;
use App\Services\Chatbot\JournalDirectory;
use App\Services\Chatbot\KnowledgeBaseImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WestscienceConversationTest extends TestCase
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

        $count = app(KnowledgeBaseImporter::class)->import('exports/westscience_press_knowledge_base_v1.csv');

        $this->assertGreaterThan(100, $count);
    }

    private function url(): string
    {
        return '/api/webhook/whatsapp/'.Setting::webhookSecret();
    }

    private function send(string $text, string $from = '6281234567890@c.us'): void
    {
        $this->counter++;

        $this->postJson($this->url(), [
            'event' => 'message',
            'session' => 'default',
            'payload' => [
                'id' => 'w-'.$this->counter,
                'from' => $from,
                'fromMe' => false,
                'body' => $text,
            ],
        ])->assertOk();
    }

    private function lastReply(): string
    {
        return (string) Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->last();
    }

    private function replies(): Collection
    {
        return Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();
    }

    private function entry(array $attributes): void
    {
        KnowledgeBase::create($attributes + [
            'is_active' => true,
            'journal_code' => 'ALL',
            'journal_name' => 'Westscience Press',
            'knowledge_scope' => 'westscience',
        ]);
    }

    private function offerJournalComparison(): void
    {
        $this->send('WestScience');

        Conversation::firstOrFail()->messages()->create([
            'direction' => 'out',
            'sender' => 'bot',
            'body' => 'JBMWS cocok untuk bisnis dan manajemen. Kalau mau, aku bisa bandingkan dengan JBMWS dan JEKWS juga.',
            'status' => 'sent',
        ]);
    }

    public function test_all_only_kb_answers_the_journal_list_without_eastasouth_text(): void
    {
        $this->send('WestScience');
        $this->send('daftar jurnal');
        $this->assertStringContainsString('Pilih penerbit dulu', $this->lastReply());
        $replyCount = $this->replies()->count();
        $this->send('WestScience Press');

        $reply = $this->replies()->skip($replyCount)->implode("\n");

        $this->assertStringContainsString('Jurnal yang bisa kakak pilih', $reply);
        $this->assertStringContainsString('JAKWS', $reply);
        $this->assertStringContainsString('Jurnal Akuntansi dan Keuangan West Science', $reply);
        $this->assertStringContainsString('WSBM', $reply);
        $this->assertStringNotContainsString('Eastasouth', $reply);
    }

    public function test_westscience_fallback_still_mentions_all_publishers(): void
    {
        $this->send('WestScience');
        $this->send('oit');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Eastasouth Institute', $reply);
        $this->assertStringContainsString('Sanskara Journals', $reply);
        $this->assertStringContainsString('WestScience Press', $reply);
    }

    public function test_westscience_list_source_includes_full_names_for_all_journals(): void
    {
        $entry = KnowledgeBase::where('source_id', 'WS-DAFTAR-JURNAL')->firstOrFail();

        $this->assertStringContainsString('JAKWS — Jurnal Akuntansi dan Keuangan West Science', $entry->answer);
        $this->assertStringContainsString('WSLHR — West Science Law and Human Rights', $entry->answer);
        $this->assertStringContainsString('JPWS — Jurnal Pengabdian West Science', $entry->answer);
    }

    public function test_journal_status_questions_use_excel_level_and_sinta_facts(): void
    {
        $journals = [
            ['WSLHR', 'Internasional', 'Non Sinta'],
            ['WSBM', 'Internasional', 'Sinta 3'],
            ['WSAF', 'Internasional', 'Non Sinta'],
            ['WSJEE', 'Internasional', 'Sinta 4'],
            ['JPDWS', 'Nasional', 'Sinta 6'],
            ['JHHWS', 'Nasional', 'Non Sinta'],
            ['JBMWS', 'Nasional', 'Non Sinta'],
            ['JAKWS', 'Nasional', 'Sinta 5'],
            ['JEKWS', 'Nasional', 'Sinta 5'],
            ['JPKWS', 'Nasional', 'Sinta 5'],
            ['JGWS', 'Nasional', 'Sinta 4'],
            ['WSIST', 'Internasional', 'Non Sinta'],
            ['WSNT', 'Internasional', 'Non Sinta'],
            ['WSA', 'Internasional', 'Non Sinta'],
            ['WSISS', 'Internasional', 'Non Sinta'],
            ['SDI', 'Internasional', 'Non Sinta'],
            ['JMWS', 'Nasional', 'Sinta 5'],
            ['JPWS', 'Nasional', 'Sinta 5'],
            ['WSIS', 'Internasional', 'Sinta 4'],
            ['WSSHS', 'Internasional', 'Sinta 4'],
        ];

        foreach ($journals as [$code, $level, $index]) {
            $this->send("Jurnal {$code} levelnya apa dan indeks Sinta berapa?");

            $reply = $this->lastReply();

            $this->assertStringContainsString($level, $reply, $code);
            $this->assertStringContainsString($index, $reply, $code);
        }
    }

    public function test_non_sinta_list_request_lists_journals_without_asking_for_field(): void
    {
        $this->send('WestScience');

        $replyCount = $this->replies()->count();
        $this->send('sebutkan aja non sinta apa aja');

        $reply = $this->replies()->slice($replyCount)->implode("\n");

        $this->assertStringContainsString('Jurnal Non Sinta', $reply);
        $this->assertStringContainsString('JBMWS', $reply);
        $this->assertStringContainsString('WSLHR', $reply);
        $this->assertStringNotContainsString('Bidang artikelnya apa?', $reply);
    }

    public function test_publish_where_question_asks_for_topic_before_recommending(): void
    {
        $this->send('WestScience');
        $this->assertStringContainsString('Bidang keilmuan', $this->lastReply());
        $this->send('aku bingung mau publish di mana');

        $clarification = $this->replies()->implode(' ');

        $this->assertStringContainsString('Bidang dan judulnya tentang apa', $clarification);
        $this->assertStringNotContainsString('link jurnal', mb_strtolower($clarification));

        $this->send('Pengaruh pemasaran digital terhadap keputusan pembelian dan loyalitas pelanggan di marketplace Indonesia');

        $reply = $this->replies()->implode(' ');

        $this->assertStringContainsString('WSBM', $reply);
        $this->assertStringContainsString('paling pas', $reply);
        $this->assertStringNotContainsString('knowledge base', mb_strtolower($reply));
    }

    public function test_all_publisher_selection_keeps_both_scopes_for_recommendations_and_price_follow_up(): void
    {
        $this->entry([
            'title' => 'Fokus ESMB',
            'question' => 'Apa fokus jurnal ESMB?',
            'answer' => 'ESMB berfokus pada manajemen bisnis, pemasaran, sumber daya manusia, dan kewirausahaan.',
            'category' => 'fokus_scope',
            'journal_code' => 'ESMB',
            'journal_name' => 'The Eastasouth Management and Business',
            'portal' => 'Eastasouth Scientific Journals',
            'knowledge_scope' => 'east_sanskara',
        ]);
        $this->entry([
            'title' => 'APC ESMB',
            'question' => 'Berapa biaya publikasi atau APC jurnal ESMB?',
            'answer' => 'Biaya publikasi (APC) ESMB: Rp 1.250.000.',
            'category' => 'apc',
            'journal_code' => 'ESMB',
            'journal_name' => 'The Eastasouth Management and Business',
            'portal' => 'Eastasouth Scientific Journals',
            'knowledge_scope' => 'east_sanskara',
        ]);

        $this->send('ketiganya');

        $this->assertStringContainsString('Bidang keilmuan', $this->lastReply());
        $this->assertSame(
            [InstitutionRouter::EAST_SANSKARA, InstitutionRouter::WESTSCIENCE],
            Conversation::firstOrFail()->selected_knowledge_scopes,
        );

        $this->send('manajemen bisnis');
        $this->assertStringContainsString('Ada judul atau topik khusus?', $this->lastReply());

        $this->send('Pengaruh strategi manajemen terhadap kinerja bisnis dan inovasi perusahaan di Indonesia');
        $this->assertStringContainsString('ESMB', $this->lastReply());

        $this->send('berapa APC ESMB?');

        $this->assertStringContainsString('1.250.000', $this->lastReply());
    }

    public function test_recent_research_topics_are_recommended_instead_of_falling_back(): void
    {
        $this->send('WestScience');

        foreach ([
            'inflation targeting and exchange rate volatility in emerging markets',
            'analisis wacana kritis pada pemberitaan pemilu di media daring',
        ] as $topic) {
            $this->send($topic);

            $reply = $this->replies()->implode(' ');

            $this->assertStringContainsString('paling pas', $reply);
            $this->assertStringNotContainsString('knowledge base', mb_strtolower($reply));
        }
    }

    public function test_short_comparison_follow_up_uses_the_pair_offered_by_the_bot(): void
    {
        $this->offerJournalComparison();
        $replyCount = $this->replies()->count();

        $this->send('coba bandingkan kak');

        $newReplies = $this->replies()->skip($replyCount);
        $reply = $newReplies->implode("\n");

        $this->assertGreaterThanOrEqual(2, $newReplies->count());
        $this->assertLessThanOrEqual(3, $newReplies->count());
        $this->assertStringContainsString('perbandingan umum', mb_strtolower($reply));
        $this->assertStringContainsString('JBMWS', $reply);
        $this->assertStringContainsString('JEKWS', $reply);
        $this->assertStringContainsString('berfokus pada bisnis dan manajemen', $reply);
        $this->assertStringContainsString('Sudah ada judulnya', $reply);
        $this->assertStringNotContainsString('Rp ', $reply);
    }

    public function test_indonesian_title_after_comparison_is_scored_only_against_the_offered_pair(): void
    {
        $this->offerJournalComparison();
        $this->send('coba bandingkan kak');
        $replyCount = $this->replies()->count();

        $this->send('Pengaruh literasi keuangan terhadap keputusan kewirausahaan mahasiswa');

        $reply = $this->replies()->skip($replyCount)->implode(' ');

        $this->assertStringContainsString('Dari judul itu, JEKWS lebih sesuai', $reply);
        $this->assertStringContainsString('JBMWS lebih fokus pada bisnis dan manajemen', $reply);
        $this->assertStringContainsString('Naskah bisa berbahasa Indonesia atau Inggris', $reply);
        $this->assertStringNotContainsString('WSBM', $reply);
        $this->assertStringNotContainsString('WSJEE', $reply);
    }

    public function test_english_title_after_comparison_is_scored_only_against_the_offered_pair(): void
    {
        $this->offerJournalComparison();
        $this->send('coba bandingkan kak');
        $replyCount = $this->replies()->count();

        $this->send('The influence of financial literacy on entrepreneurship decisions among university students');

        $reply = $this->replies()->skip($replyCount)->implode(' ');

        $this->assertStringContainsString('Dari judul itu, JEKWS lebih sesuai', $reply);
        $this->assertStringContainsString('JBMWS lebih fokus pada bisnis dan manajemen', $reply);
        $this->assertStringContainsString('Naskah bisa berbahasa Indonesia atau Inggris', $reply);
        $this->assertStringNotContainsString('WSBM', $reply);
        $this->assertStringNotContainsString('WSJEE', $reply);
    }

    public function test_article_about_political_speech_asks_for_wssh_scope_and_issue_month(): void
    {
        $this->send('WestScience');
        $this->send('Selamat siang kak, izin bertanya terkait judul berikut "analisis isi kuantitatif pidato kenegaraan presiden republik indonesia tahun 2023-2024 yang berfokus pada ekonomi hijau" apakah sesuai scope West Science Social and Humanities Studies? Dan sekiranya bisa ikut edisi bulan apa kak?');

        $reply = $this->replies()->implode("\n");

        $this->assertStringNotContainsString('di luar topik jurnal', mb_strtolower($reply));
        $this->assertStringContainsString('WSSHS', $reply);
        $this->assertStringContainsString('sosial dan humaniora', mb_strtolower($reply));
        $this->assertStringContainsString('wajib bahasa inggris', mb_strtolower($reply));
        $this->assertStringContainsString('tersedia setiap bulan', mb_strtolower($reply));
        $this->assertStringContainsString('perlu dikonfirmasi ke tim', mb_strtolower($reply));
    }

    public function test_recommended_interdisciplinary_journal_answers_its_english_requirement_in_context(): void
    {
        $this->send('WestScience');
        $this->assertStringContainsString('Bidang keilmuan', $this->lastReply());

        $replyCount = $this->replies()->count();
        $this->send('Saya memiliki naskah artikel ilmiah berjenis Literature Review (Data Sekunder) dengan judul: "PENYIMPANGAN ETIKA LINGKUNGAN DALAM AKTIVITAS PERTAMBANGAN EMAS TANPA IZIN (PETI): KAJIAN LITERATUR STUDI KASUS DI KABUPATEN POHUWATO". Kira-kira bisa masuk di bidang keilmuan yang mana?');

        $initialReply = $this->replies()->skip($replyCount)->implode(' ');

        $this->assertStringContainsString('WSIS', $initialReply);
        $this->assertStringContainsString('wajib berbahasa Inggris', $initialReply);
        $this->assertStringNotContainsString('Bahasa naskahnya Indonesia atau Inggris?', $initialReply);
        $this->assertStringNotContainsString('Kalau sudah ada judul lengkap, kirim', $initialReply);

        $replyCount = $this->replies()->count();
        $this->send('harus bahasa apa emang kak?');

        $followUpReply = $this->replies()->skip($replyCount)->implode(' ');

        $this->assertStringContainsString('WSIS', $followUpReply);
        $this->assertStringContainsString('wajib bahasa inggris', mb_strtolower($followUpReply));
        $this->assertStringNotContainsString('JMWS', $followUpReply);

        $replyCount = $this->replies()->count();
        $this->send('tapi itu interdisipliner kak');

        $clarificationReply = $this->replies()->skip($replyCount)->implode(' ');

        $this->assertStringContainsString('WSIS', $clarificationReply);
        $this->assertStringContainsString('wajib berbahasa Inggris', $clarificationReply);
        $this->assertStringNotContainsString('Bahasa naskahnya Indonesia atau Inggris?', $clarificationReply);
    }

    public function test_general_language_policy_is_used_for_a_journal_listed_in_the_kb(): void
    {
        $this->send('WestScience');
        $this->send('JAKWS harus bahasa apa kak?');

        $reply = $this->replies()->last();

        $this->assertStringContainsString('JAKWS', $reply);
        $this->assertStringContainsString('bahasa Indonesia atau Inggris', $reply);
        $this->assertStringContainsString('template jurnal', $reply);
    }

    public function test_language_policy_without_a_kb_fact_is_not_guessed(): void
    {
        $this->send('WestScience');
        $this->send('WSAF harus bahasa apa kak?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('WSAF', $reply);
        $this->assertStringContainsString('belum tercatat', $reply);
        $this->assertStringContainsString('konfirmasi dulu ke tim', $reply);
    }

    public function test_follow_up_asking_for_another_option_uses_the_previous_topic(): void
    {
        $this->send('WestScience');
        $this->send('ekonomi kewirausahaan dan bisnis');
        $this->assertStringContainsString('Ada judul atau topik khusus?', $this->lastReply());

        $this->send('The influence of financial literacy on entrepreneurship decisions among university students');

        $firstReply = $this->replies()->implode(' ');
        preg_match('/\b(JEKWS|WSJEE|WSBM|JBMWS)\b/u', $firstReply, $firstMatch);
        $this->assertNotEmpty($firstMatch);
        $replyCount = $this->replies()->count();

        $this->send('yang lain');

        $alternativeReply = $this->replies()->skip($replyCount)->implode(' ');
        preg_match('/\b(JEKWS|WSJEE|WSBM|JBMWS)\b/u', $alternativeReply, $alternativeMatch);

        $this->assertNotEmpty($alternativeMatch);
        $this->assertNotSame($firstMatch[1], $alternativeMatch[1]);
        $this->assertStringContainsString('paling pas', $alternativeReply);
    }

    public function test_switching_to_westscience_asks_for_a_topic_instead_of_listing_journals(): void
    {
        $this->send('kalo WestScience?');

        $reply = $this->replies()->implode("\n");

        $this->assertSame('westscience', Conversation::firstOrFail()->knowledge_scope);
        $this->assertStringContainsString('Bidang keilmuan', $reply);
        $this->assertStringNotContainsString('JAKWS', $reply);
    }

    public function test_ambiguous_publisher_comparison_does_not_keep_the_previous_scope(): void
    {
        $this->send('Sanskara');
        $this->send('Sanskara atau WestScience?');

        $reply = $this->replies()->implode(' ');

        $this->assertNull(Conversation::firstOrFail()->knowledge_scope);
        $this->assertSame(
            [InstitutionRouter::EAST_SANSKARA, InstitutionRouter::WESTSCIENCE],
            Conversation::firstOrFail()->selected_knowledge_scopes,
        );
        $this->assertStringContainsString('Bidang keilmuan', $reply);
        $this->assertStringNotContainsString('daftar jurnal', mb_strtolower($reply));
    }

    public function test_unknown_journal_fasttrack_price_is_not_guessed_from_another_journal(): void
    {
        $this->send('JMWS fasttrack berapa?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('fasttrack', mb_strtolower($reply));
        $this->assertStringContainsString('pastikan dulu', $reply);
        $this->assertStringNotContainsString('1juta', $reply);
        $this->assertStringNotContainsString('knowledge base', mb_strtolower($reply));
    }

    public function test_numeric_menu_one_lists_westscience_journals(): void
    {
        $this->send('1');

        $reply = $this->replies()->implode(' ');

        $this->assertStringContainsString('JAKWS', $reply);
        $this->assertStringContainsString('WSBM', $reply);
        $this->assertStringNotContainsString('Eastasouth', $reply);
    }

    public function test_full_westscience_journal_name_routes_schedule_question_to_its_knowledge_base_entry(): void
    {
        $sdi = KnowledgeBase::where('source_id', 'WS-0153')->firstOrFail();
        KnowledgeBase::create([
            'title' => 'Jadwal Eastasouth',
            'question' => 'Kapan jadwal terbit jurnal Eastasouth?',
            'answer' => 'Eastasouth terbit Januari, Mei, September.',
            'category' => 'profil',
            'journal_code' => 'EJECS',
            'journal_name' => 'Eastasouth Journal of Effective Community Services',
            'months' => 'Januari, Mei, September',
            'portal' => 'Eastasouth Journals of Community Service',
            'knowledge_scope' => 'east_sanskara',
            'is_active' => true,
        ]);

        $this->send('hii');
        $this->send('Berapa jadwal terbit Sustainable Development Insights?');

        $reply = $this->lastReply();

        $this->assertSame('westscience', Conversation::firstOrFail()->knowledge_scope);
        $this->assertStringContainsString('Sustainable Development Insights', $reply);
        $this->assertStringContainsString((string) $sdi->months, $reply);
        $this->assertStringNotContainsString('EJECS', $reply);
        $this->assertStringNotContainsString('Eastasouth', $reply);
    }

    public function test_price_question_with_a_journal_name_uses_the_westscience_answer(): void
    {
        $this->send('berapa biaya publikasi JAKWS?');

        $reply = $this->replies()->implode(' ');

        $this->assertStringContainsString('JAKWS', $reply);
        $this->assertStringContainsString('350.000', $reply);
        $this->assertStringContainsString('Nominal bisa berubah, jadi kalau mau bayar, Aku konfirmasi dulu ke tim ya kak.', $reply);
        $this->assertStringNotContainsString('Eastasouth', $reply);
    }

    public function test_schedule_and_price_question_about_jpkws_answers_both_intents(): void
    {
        $entries = KnowledgeBase::active()->get();
        $directory = app(JournalDirectory::class);
        $journals = $directory->journals($entries);

        $this->assertSame(
            'JPKWS',
            $directory->findJournal($journals, 'jadwal publish Jurnal Psikologi dan Konseling West Science beserta harganya')?->journal_code,
        );

        $replyCount = $this->replies()->count();
        $this->send('jadwal publish Jurnal Psikologi dan Konseling West Science beserta harganya');

        $newReplies = $this->replies()->skip($replyCount);
        $reply = $newReplies->implode("\n");

        $this->assertCount(2, $newReplies);
        $this->assertStringContainsString('Jadwal terbit jurnal JPKWS', $reply);
        $this->assertStringContainsString('tersedia setiap bulan', $reply);
        $this->assertStringContainsString('kuota terbitan terdekat perlu dikonfirmasi ke tim', $reply);
        $this->assertStringContainsString('350.000', $reply);
    }

    public function test_usd_price_question_is_converted_to_idr(): void
    {
        Setting::set('usd_to_idr_rate', '18000');

        $this->send('usd 30 itu berapa kak?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('USD 30', $reply);
        $this->assertStringContainsString('Rp 540.000', $reply);
        $this->assertStringContainsString('Kurs bisa berubah', $reply);
    }

    public function test_link_request_with_a_journal_name_returns_the_actual_link(): void
    {
        $this->send('minta link submit JAKWS');

        $reply = $this->lastReply();

        $this->assertStringContainsString('jakws/about/submissions', $reply);
        $this->assertStringNotContainsString('Link jurnal yang mana', $reply);
    }

    public function test_full_journal_name_submission_questions_use_the_matching_active_kb_links(): void
    {
        $links = [
            [
                'JPKWS',
                'Jurnal Psikologi dan Konseling West Science',
                'https://wnj.westsciences.com/index.php/jpkws/about/submissions',
            ],
            [
                'JEKWS',
                'Jurnal Ekonomi dan Kewirausahaan West Science',
                'https://wnj.westsciences.com/index.php/jekws/about/submissions',
            ],
        ];

        foreach ($links as [$code, $name, $url]) {
            $this->entry([
                'title' => 'Link submission '.$code,
                'question' => 'Di mana link submit atau submission '.$name.'?',
                'keywords' => $code.', '.$name.', link submit, submission',
                'answer' => 'Link submission '.$name.' ('.$code.'): '.$url,
                'link' => $url,
                'category' => 'submission',
                'journal_code' => $code,
                'journal_name' => $name,
            ]);
        }

        foreach ($links as [, $name, $url]) {
            $this->send('Di mana link submit atau submission '.$name.'?');

            $this->assertStringContainsString($url, $this->lastReply());
        }
    }

    public function test_apc_suffix_question_is_understood(): void
    {
        $this->send('apcnya berapa kak?');

        $reply = $this->replies()->implode(' ');

        $this->assertStringContainsString('Sinta 5', $reply);
        $this->assertStringContainsString('Sinta 4', $reply);
        $this->assertStringNotContainsString('Eastasouth', $reply);
    }

    public function test_ambiguous_price_question_asks_for_the_journal_name(): void
    {
        KnowledgeBase::query()->delete();

        foreach (['JAKWS', 'JEKWS'] as $code) {
            $this->entry([
                'title' => 'Biaya '.$code,
                'question' => 'Berapa biaya publikasi jurnal '.$code.'?',
                'keywords' => 'biaya, tarif',
                'answer' => 'APC '.$code.' Rp 350.000.',
                'category' => 'apc',
            ]);
        }

        $this->send('berapa biaya publikasi?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Jurnal mana yang dimaksud', $reply);
        $this->assertStringContainsString('Biaya bisa beda tiap jurnal', $reply);
        $this->assertStringNotContainsString('Boleh sebut nama jurnalnya', $reply);
    }

    public function test_ambiguous_schedule_question_asks_for_the_journal_name(): void
    {
        KnowledgeBase::query()->delete();

        foreach (['JAKWS', 'JEKWS'] as $code) {
            $this->entry([
                'title' => 'Jadwal '.$code,
                'question' => 'Kapan jadwal terbit jurnal '.$code.'?',
                'keywords' => 'jadwal terbit, kapan terbit',
                'answer' => 'Jadwal '.$code.' dicek ke tim.',
                'category' => 'waktu_terbit',
            ]);
        }

        $this->send('kapan jadwal terbit?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Jurnal mana yang dimaksud', $reply);
        $this->assertStringContainsString('Jadwal terbit bisa beda tiap jurnal', $reply);
    }

    public function test_payment_question_triggers_handoff_and_pauses_the_bot(): void
    {
        $this->send('kapan pembayaran dilakukan?');

        $this->assertStringContainsString('konfirmasikan ke tim', $this->lastReply());

        $conversation = Conversation::firstOrFail();

        $this->assertNotNull($conversation->handoff_at);
        $this->assertSame('pembayaran', $conversation->handoff_reason);
        $this->assertTrue($conversation->isBotPaused());
    }

    public function test_manuscript_status_question_triggers_handoff(): void
    {
        $this->send('status naskah saya bagaimana?');

        $this->assertStringContainsString('status naskah', $this->lastReply());

        $conversation = Conversation::firstOrFail();

        $this->assertSame('status naskah', $conversation->handoff_reason);
        $this->assertNotNull($conversation->handoff_at);
    }

    public function test_discount_question_triggers_handoff(): void
    {
        $this->send('bisa diskon?');

        $this->assertStringContainsString('diskon', $this->lastReply());

        $conversation = Conversation::firstOrFail();

        $this->assertSame('diskon', $conversation->handoff_reason);
        $this->assertNotNull($conversation->handoff_at);
    }

    public function test_field_question_uses_the_westscience_selection_entry(): void
    {
        $this->send('Jurnal untuk bidang akuntansi?');

        $reply = $this->replies()->implode(' ');

        $this->assertStringContainsString('Ada judul atau topik khusus?', $reply);
        $this->assertStringNotContainsString('JAKWS', $reply);
    }

    public function test_broad_law_field_requests_a_title_before_recommending_wslhr(): void
    {
        $this->send('WestScience');
        $this->send('kalo hukum yang mana ya kak?');

        $fieldReply = $this->lastReply();
        $this->assertStringContainsString('Ada judul atau topik khusus?', $fieldReply);
        $this->assertStringNotContainsString('WSLHR', $fieldReply);

        $replyCount = $this->replies()->count();
        $this->send('Perlindungan hukum terhadap hak asasi manusia bagi pekerja migran Indonesia');

        $titleReply = $this->replies()->skip($replyCount)->implode(' ');
        $this->assertStringContainsString('WSLHR', $titleReply);
        $this->assertStringContainsString('paling pas', $titleReply);
    }

    public function test_publisher_profile_question_is_not_hijacked_by_field_selection(): void
    {
        $this->send('Apa itu Westscience Press?');

        $reply = $this->replies()->implode(' ');

        $this->assertStringContainsString('penerbit jurnal ilmiah', $reply);
        $this->assertStringNotContainsString('naskahnya tentang bidang keilmuan apa', $reply);
    }

    public function test_fasttrack_question_for_westscience_journal_wins_over_eastasouth_directory(): void
    {
        app(KnowledgeBaseImporter::class)->import(base_path('eastasouth_institute_chatbot_knowledge_base_v5.csv'));

        $this->send('berapa biaya fasttrack WSIS');

        $reply = $this->replies()->implode(' ');

        $this->assertStringContainsString('Fasttrack WSIS 1juta', $reply);
        $this->assertStringNotContainsString('daftar APC tiap jurnal Eastasouth', $reply);
    }
}
