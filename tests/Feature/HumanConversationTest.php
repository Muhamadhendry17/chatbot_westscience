<?php

namespace Tests\Feature;

use App\Models\KnowledgeBase;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HumanConversationTest extends TestCase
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

        $this->seedKnowledgeBase();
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
                'id' => 'm-'.$this->counter,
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
        KnowledgeBase::create($attributes + ['is_active' => true]);
    }

    private function seedKnowledgeBase(): void
    {
        $this->entry([
            'title' => 'Profil Penerbit',
            'question' => 'Apa itu Eastasouth Institute?',
            'keywords' => 'Eastasouth Institute, publisher, penerbit',
            'answer' => 'Eastasouth Institute merupakan penerbit jurnal ilmiah dengan tiga portal OJS: Eastasouth Scientific Journals, Sanskara Journals, dan Eastasouth Journals of Community Service.',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'publisher',
        ]);

        $this->entry([
            'title' => 'Pengertian Jurnal',
            'question' => 'Jurnal itu apa?',
            'keywords' => 'jurnal itu apa, pengertian jurnal ilmiah, arti jurnal',
            'answer' => 'Jurnal ilmiah itu terbitan berkala yang memuat artikel hasil penelitian atau kajian ilmiah. Naskah biasanya dinilai editor dan reviewer sesuai kebijakan jurnal. Tiap jurnal punya bidang, jadwal, panduan, dan biaya yang berbeda. Kalau Kakak ceritakan topik tulisan, saya bisa bantu cari jurnal yang sesuai.',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'pengertian_jurnal',
        ]);

        $this->entry([
            'title' => 'Biaya Publikasi Eastasouth',
            'question' => 'Apakah semua jurnal Eastasouth Institute gratis publikasi?',
            'keywords' => 'Eastasouth Institute, apc, gratis publikasi',
            'answer' => 'Tidak. Tiap jurnal punya APC sendiri, mengikuti halaman Publication Fees atau Editorial Policies masing-masing.',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'apc',
        ]);

        $journals = [
            ['SMB', 'Sanskara Manajemen dan Bisnis', 'Sanskara Journals', 'Maret, Juli, November', 'Rp 750.000', 'SINTA 4', 'manajemen dan bisnis: strategi, pemasaran, sumber daya manusia, dan kewirausahaan'],
            ['ESMB', 'The Eastasouth Management and Business', 'Eastasouth Scientific Journals', 'Januari, Mei, September', 'Rp 1.250.000', 'SINTA 3', 'manajemen dan bisnis: kewirausahaan, keuangan, dan pemasaran digital'],
            ['ESAF', 'The Eastasouth Accounting and Finance', 'Eastasouth Scientific Journals', 'Februari, Juni, Oktober', 'Rp 900.000', 'SINTA 4', 'akuntansi dan manajemen keuangan'],
            ['ESSSH', 'The Eastasouth Journal of Social Science and Humanities', 'Eastasouth Scientific Journals', 'Maret, Juli, November', 'Rp 800.000', 'SINTA 5', 'ilmu sosial dan humaniora, termasuk manajemen sosial'],
        ];

        foreach ($journals as [$code, $name, $portal, $months, $price, $sinta, $focus]) {
            $this->entry([
                'title' => 'Profil '.$code,
                'question' => 'Apa itu jurnal '.$code.'?',
                'keywords' => $code.', profil jurnal '.$code.', '.$name,
                'answer' => $name.' ('.$code.') adalah jurnal ilmiah di bawah '.$portal.' yang membahas '.$focus.'.',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'profil',
                'months' => $months,
            ]);

            $this->entry([
                'title' => 'Fokus '.$code,
                'question' => 'Apa fokus dan scope jurnal '.$code.'?',
                'keywords' => $code.', fokus, scope, '.$focus,
                'answer' => 'Fokus '.$code.' adalah '.$focus.'.',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'fokus_scope',
                'months' => $months,
            ]);

            $this->entry([
                'title' => 'APC '.$code,
                'question' => 'Berapa biaya publikasi atau APC jurnal '.$code.'?',
                'keywords' => $code.', APC, biaya publikasi, harga',
                'answer' => 'Biaya publikasi (APC) '.$code.' menurut halaman resmi biaya/kebijakan: '.$price.'. Besaran dapat berubah; verifikasi nominal, syarat, dan cara bayar langsung melalui halaman jurnal sebelum melakukan transaksi.',
                'journal_code' => $code,
                'journal_name' => $name,
                'category' => 'apc',
                'months' => $months,
            ]);

            $this->entry([
                'title' => 'SINTA '.$code,
                'question' => 'Apakah '.$code.' sudah terakreditasi SINTA?',
                'keywords' => $code.', SINTA, akreditasi',
                'answer' => 'Pengumuman di situs resmi '.$code.' menyebut akreditasi '.$sinta.'. Ini merujuk pengumuman jurnal, bukan pengecekan status peringkat real-time.',
                'journal_code' => $code,
                'journal_name' => $name,
                'category' => 'sinta',
                'months' => $months,
            ]);

            $this->entry([
                'title' => 'Bahasa '.$code,
                'question' => 'Apa bahasa naskah jurnal '.$code.'?',
                'keywords' => $code.', bahasa naskah, bahasa artikel',
                'answer' => 'Bahasa naskah yang disebutkan untuk '.$code.': Indonesia dan Inggris. Ikuti instruksi template jurnalnya.',
                'journal_code' => $code,
                'journal_name' => $name,
                'category' => 'bahasa',
                'months' => $months,
            ]);

            $this->entry([
                'title' => 'Lama Review '.$code,
                'question' => 'Berapa lama review jurnal '.$code.'?',
                'keywords' => $code.', lama review, proses review',
                'answer' => 'Keterangan proses review di portal '.$code.' mencantumkan perkiraan peninjauan rata-rata sekitar satu bulan dan publikasi sekitar tiga bulan. Angka ini perkiraan, bukan janji LoA.',
                'journal_code' => $code,
                'journal_name' => $name,
                'category' => 'lama_review',
                'months' => $months,
            ]);
        }

        $this->entry([
            'title' => 'Fokus ESISCS',
            'question' => 'Apa fokus dan scope jurnal ESISCS?',
            'keywords' => 'ESISCS, fokus, scope, sistem informasi, komputer, basis data, data mining, machine learning, aplikasi web',
            'answer' => 'Fokus ESISCS adalah sistem informasi dan ilmu komputer: basis data, data mining, machine learning, dan aplikasi web.',
            'journal_code' => 'ESISCS',
            'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'fokus_scope',
            'months' => 'April, Agustus, Desember',
        ]);

        $this->entry([
            'title' => 'Profil ESISCS',
            'question' => 'Apa itu jurnal ESISCS?',
            'keywords' => 'ESISCS, profil jurnal ESISCS, sistem informasi, komputer',
            'answer' => 'The Eastasouth Journal of Information System and Computer Science (ESISCS) adalah jurnal bidang sistem informasi dan ilmu komputer.',
            'journal_code' => 'ESISCS',
            'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
            'portal' => 'Eastasouth Scientific Journals',
            'category' => 'profil',
            'months' => 'April, Agustus, Desember',
        ]);

        $this->entry([
            'title' => 'Kontak Pengelola',
            'question' => 'Bagaimana cara menghubungi editor jurnal?',
            'keywords' => 'kontak, hubungi editor, email jurnal, alamat email',
            'answer' => 'Gunakan halaman Contact pada situs jurnal. Jangan mengasumsikan satu alamat untuk semuanya. Email pengelola Sanskara: journalsanskara@gmail.com.',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'kontak',
        ]);
    }

    public function test_typo_and_repeated_letter_greetings_are_answered_as_greetings(): void
    {
        $this->send('halloo', '6281111111111@c.us');
        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $this->lastReply());

        $this->send('malamm', '6282222222222@c.us');
        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $this->lastReply());

        $this->send('p', '6283333333333@c.us');
        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $this->lastReply());
    }

    public function test_bingung_moves_to_journal_selection_flow(): void
    {
        $this->send('bingung');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Bidang dan judulnya tentang apa', $reply);
        $this->assertStringNotContainsString('Silakan sebutkan jurnal atau topiknya', $reply);
    }

    public function test_vague_journal_recommendation_is_sent_as_two_short_messages(): void
    {
        $this->send('saran dong');

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertCount(2, $replies);
        $this->assertSame('Biar nggak salah pilih, ceritakan sedikit tentang artikel Kakak.', $replies[0]);
        $this->assertSame('Bidang dan judulnya tentang apa? Saya bantu carikan jurnal yang sesuai.', $replies[1]);
        $this->assertDatabaseCount('messages', 3);
    }

    public function test_apa_itu_eastasouth_answers_the_publisher_profile(): void
    {
        $this->send('apa itu eastasouth?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('penerbit jurnal ilmiah', $reply);
        $this->assertStringNotContainsString('Total ada', $reply);
    }

    public function test_general_journal_question_gets_a_plain_language_definition(): void
    {
        $this->send('jurnal itu apa');

        $reply = $this->lastReply();

        $this->assertStringContainsString('terbitan berkala', $reply);
        $this->assertStringContainsString('artikel hasil penelitian', $reply);
        $this->assertStringNotContainsString('Mau tanya soal jurnal yang mana', $reply);
    }

    public function test_menu_option_three_lists_apc_instead_of_answering_if_publication_is_free(): void
    {
        $this->send('3');

        $reply = $this->replies()->implode("\n");

        $this->assertStringContainsString('Ini daftar APC tiap jurnal Eastasouth', $reply);
        $this->assertStringContainsString('SMB — Sanskara Manajemen dan Bisnis: Rp 750.000', $reply);
        $this->assertStringNotContainsString('Tidak. Tiap jurnal punya APC sendiri', $reply);
    }

    public function test_menu_option_three_uses_the_recent_journal_context(): void
    {
        $this->send('jurnal SMB apa');
        $this->send('3');

        $reply = $this->replies()->last();

        $this->assertStringContainsString('SMB — Sanskara Manajemen dan Bisnis: Rp 750.000', $reply);
        $this->assertStringNotContainsString('ESMB', $reply);
    }

    public function test_harga_jurnal_without_a_journal_lists_apc_for_all_journals(): void
    {
        $this->send('harga jurnal');

        $reply = $this->lastReply();

        $this->assertStringContainsString('APC', $reply);
        $this->assertStringContainsString('SMB', $reply);
        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringContainsString('Rp 750.000', $reply);
        $this->assertStringNotContainsString('Profil', $reply);
    }

    public function test_all_journal_apc_summary_is_sent_separately_per_portal(): void
    {
        foreach ([
            'SMB' => 'Sanskara Journals',
            'ESMB' => 'Eastasouth Scientific Journals',
            'ESAF' => 'Eastasouth Scientific Journals',
            'ESSSH' => 'Eastasouth Scientific Journals',
        ] as $code => $portal) {
            KnowledgeBase::where('journal_code', $code)
                ->where('category', 'apc')
                ->firstOrFail()
                ->update(['portal' => $portal]);
        }

        foreach ([
            ['ESLHR', 'The Easta Journal Law and Human Rights', 'Eastasouth Scientific Journals', 'Rp 500.000'],
            ['EJECS', 'Eastasouth Journal of Effective Community Services', 'Eastasouth Journals of Community Service', 'Rp 250.000'],
        ] as [$code, $name, $portal, $price]) {
            $this->entry([
                'title' => 'APC '.$code,
                'question' => 'Berapa APC '.$code.'?',
                'keywords' => $code.', apc, biaya publikasi',
                'answer' => 'Biaya publikasi (APC) '.$code.': '.$price.'.',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'apc',
            ]);
        }

        $this->entry([
            'title' => 'Ringkasan APC',
            'question' => 'Daftar apc semua jurnal dong',
            'keywords' => 'apc, biaya publikasi, daftar semua jurnal, daftar publish',
            'answer' => 'ESLHR Rp 500.000; SMB Rp 750.000; EJECS Rp 250.000.',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'ringkasan_apc',
        ]);

        $this->send('daftar publish');

        $replies = Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values();

        $this->assertCount(3, $replies);
        foreach ([
            'Eastasouth Scientific Journals' => 'ESLHR',
            'Sanskara Journals' => 'SMB',
            'Eastasouth Journals of Community Service' => 'EJECS',
        ] as $portal => $journalCode) {
            $reply = $replies->first(fn (string $text): bool => str_contains($text, $portal));

            $this->assertNotNull($reply, 'Missing '.$portal.' in: '.$replies->implode(' || '));
            $this->assertStringContainsString($journalCode, $reply);
            $this->assertSame(1, $replies->filter(fn (string $text): bool => str_contains($text, $portal))->count());
        }

        $this->assertDatabaseHas('messages', [
            'direction' => 'in',
            'body' => 'daftar publish',
            'is_answered' => true,
        ]);
    }

    public function test_management_recommendation_only_returns_smb_and_esmb_and_asks_language(): void
    {
        $this->send('saran jurnal manajemen');

        $reply = $this->lastReply();

        $this->assertStringContainsString('SMB', $reply);
        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringNotContainsString('ESAF', $reply);
        $this->assertStringNotContainsString('ESSSH', $reply);
        $this->assertStringContainsString('Bahasa naskahnya', $reply);
    }

    public function test_bare_journal_follow_up_answers_the_named_journal_profile(): void
    {
        $this->send('jurnal smb apa');
        $this->assertStringContainsString('Sanskara Manajemen dan Bisnis', $this->lastReply());

        $this->send('klo esmb?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringContainsString('The Eastasouth Management and Business', $reply);
        $this->assertStringNotContainsString('paling relevan', $reply);
    }

    public function test_confirms_a_typo_in_a_journal_code_then_answers_the_original_question(): void
    {
        $this->send('berapa biaya publikasi smv?');

        $reply = $this->lastReply();
        $this->assertSame('Maksud Kakak, jurnal SMB?', $reply);
        $this->assertStringNotContainsString('Rp 750.000', $reply);
        $this->assertDatabaseHas('conversations', [
            'phone' => '6281234567890',
            'pending_journal_code' => 'SMB',
            'pending_journal_typo' => 'smv',
        ]);

        $this->send('iyaa itu kak');

        $this->assertStringContainsString('Rp 750.000', $this->lastReply());
        $this->assertDatabaseHas('conversations', [
            'phone' => '6281234567890',
            'pending_journal_code' => null,
            'pending_journal_typo' => null,
        ]);
    }

    public function test_rejected_journal_typo_clears_the_pending_confirmation(): void
    {
        $this->send('berapa biaya publikasi smv?');
        $this->send('bukan kak');

        $this->assertStringContainsString('Jurnal yang dimaksud apa ya', $this->lastReply());
        $this->assertDatabaseHas('conversations', [
            'phone' => '6281234567890',
            'pending_journal_code' => null,
            'pending_journal_typo' => null,
        ]);
    }

    public function test_confirms_a_journal_after_the_user_affirms_its_profile(): void
    {
        $this->send('smb kak');
        $this->assertStringContainsString('Sanskara Manajemen dan Bisnis', $this->lastReply());

        $this->send('iyaa itu kak');

        $reply = $this->lastReply();
        $this->assertStringContainsString('Iya, Kak, betul.', $reply);
        $this->assertStringContainsString('jurnal SMB', $reply);
    }

    public function test_two_named_journals_are_compared_instead_of_asking_for_a_name(): void
    {
        $this->send('perbedaan jurnal smb sama esmb apa');

        $reply = $this->lastReply();

        $this->assertStringContainsString('perbandingan', $reply);
        $this->assertStringContainsString('SMB', $reply);
        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringContainsString('Bahasa:', $reply);
        $this->assertStringContainsString('APC:', $reply);
        $this->assertStringContainsString('SINTA:', $reply);
        $this->assertStringContainsString('Jadwal:', $reply);
        $this->assertStringContainsString('Review:', $reply);
        $this->assertStringNotContainsString('Boleh sebutkan nama jurnalnya', $reply);
    }

    public function test_vague_follow_ups_use_the_previous_journal_context(): void
    {
        $this->send('jurnal smb apa');

        $this->send('apa itu kak');
        $this->assertStringContainsString('Sanskara Manajemen dan Bisnis', $this->lastReply());

        $this->send('gimana pastikannya');
        $reply = $this->lastReply();

        $this->assertStringContainsString('SMB', $reply);
        $this->assertStringContainsString('memastikan', $reply);
    }

    public function test_off_topic_question_is_declined_and_logged(): void
    {
        $this->send('harga seblak');

        $reply = $this->lastReply();

        $this->assertMatchesRegularExpression('/di luar topik|belum bisa bantu|bukan ranah saya/u', $reply);
        $this->assertDatabaseHas('fallback_questions', ['message' => 'harga seblak']);
        $this->assertDatabaseHas('messages', ['body' => 'harga seblak', 'is_answered' => false]);
    }

    public function test_repeated_greeting_gets_a_short_reply_in_the_same_session(): void
    {
        $this->send('halo');
        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $this->lastReply());

        $this->send('halo lagi');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Iya, Kak', $reply);
        $this->assertStringNotContainsString('Selamat datang di Eastasouth Institute', $reply);
    }

    public function test_menu_and_fallback_are_not_sent_identically_twice(): void
    {
        Setting::set('default_message', 'MENU 1 daftar jurnal, 2 cara submit');

        $this->send('menu');
        $firstMenu = $this->lastReply();
        $this->assertStringContainsString('Tidak pakai menu', $firstMenu);

        $this->send('menu');
        $secondMenu = $this->lastReply();
        $this->assertStringNotContainsString('Tidak pakai menu', $secondMenu);
        $this->assertStringContainsString('sudah saya kirim', $secondMenu);

        $this->send('qwerty');
        $firstFallback = $this->lastReply();
        $this->assertStringContainsString('MENU 1', $firstFallback);

        $this->send('zxcvbn');
        $secondFallback = $this->lastReply();
        $this->assertNotSame($firstFallback, $secondFallback);
        $this->assertStringNotContainsString('MENU 1', $secondFallback);
    }

    public function test_contact_answer_has_no_internal_instructions(): void
    {
        $this->send('kontak');

        $reply = $this->lastReply();

        $this->assertStringContainsString('journalsanskara@gmail.com', $reply);
        $this->assertStringNotContainsString('Jangan mengasumsikan', $reply);
        $this->assertStringNotContainsString('Gunakan halaman', $reply);
    }

    public function test_full_article_title_gets_a_recommendation_reason_and_language_question(): void
    {
        $this->send('implementasi K-means clistering untuk pengelompokan data pelanggan berbasis web');

        $reply = $this->lastReply();

        $this->assertStringContainsString('ESISCS', $reply);
        $this->assertStringContainsString('paling pas', $reply);
        $this->assertStringContainsString('Bahasa naskahnya', $reply);
        $this->assertStringNotContainsString('Bidang basis data masuk ke fokus', $reply);
    }

    public function test_non_text_message_gets_a_friendly_text_only_reply(): void
    {
        $this->postJson($this->url(), [
            'event' => 'message',
            'session' => 'default',
            'payload' => [
                'id' => 'media-1',
                'from' => '6281234567890@c.us',
                'fromMe' => false,
                'type' => 'sticker',
            ],
        ])->assertOk();

        $reply = $this->lastReply();

        $this->assertStringContainsString('belum bisa membaca stiker', $reply);
        $this->assertStringContainsString('ketik pertanyaannya', $reply);
    }

    public function test_p_issn_question_only_answers_p_issn(): void
    {
        $this->seedIssnEntries();

        $this->send('berapa p-issn SMB?');

        $replies = $this->replies();

        $this->assertCount(1, $replies);
        $this->assertStringContainsString('p-ISSN SMB', $replies->first());
        $this->assertStringContainsString('1234-5678', $replies->first());
        $this->assertStringNotContainsString('e-ISSN', $replies->first());
        $this->assertStringNotContainsString('8765-4321', $replies->first());
    }

    public function test_e_issn_question_only_answers_e_issn(): void
    {
        $this->seedIssnEntries();

        $this->send('e-ISSN SMB berapa?');

        $replies = $this->replies();

        $this->assertCount(1, $replies);
        $this->assertStringContainsString('e-ISSN SMB', $replies->first());
        $this->assertStringContainsString('8765-4321', $replies->first());
        $this->assertStringNotContainsString('p-ISSN', $replies->first());
        $this->assertStringNotContainsString('1234-5678', $replies->first());
    }

    public function test_generic_issn_question_answers_both_in_one_message(): void
    {
        $this->seedIssnEntries();

        $this->send('berapa ISSN SMB?');

        $replies = $this->replies();

        $this->assertCount(1, $replies);
        $this->assertStringContainsString('p-ISSN SMB', $replies->first());
        $this->assertStringContainsString('e-ISSN SMB', $replies->first());
    }

    public function test_p_issn_follow_up_uses_the_journal_context(): void
    {
        $this->seedIssnEntries();

        $this->send('apa itu jurnal SMB?');
        $this->send('kalau p-issn nya berapa?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('p-ISSN SMB', $reply);
        $this->assertStringContainsString('1234-5678', $reply);
        $this->assertStringNotContainsString('e-ISSN', $reply);
    }

    public function test_short_language_reply_uses_the_recommended_journal(): void
    {
        KnowledgeBase::where('journal_code', 'ESAF')
            ->where('category', 'bahasa')
            ->update(['answer' => 'Bahasa naskah yang disebutkan untuk ESAF: Bahasa Indonesia. Ikuti instruksi template jurnalnya.']);

        $this->send('saran jurnal akuntansi');

        $this->assertStringContainsString('ESAF', $this->lastReply());
        $this->assertStringContainsString('Bahasa naskahnya', $this->lastReply());

        $this->send('indo kak');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Bahasa naskah ESAF', $reply);
        $this->assertStringContainsString('Indonesia', $reply);
        $this->assertStringNotContainsString('belum punya jawaban', $reply);
    }

    public function test_cheapest_apc_question_lists_journals_from_lowest_price(): void
    {
        $this->send('jurnal apa yang apc nya paling murah?');

        $text = $this->replies()->implode("\n");

        $this->assertStringContainsString('paling murah SMB (Rp 750.000)', $text);
        $this->assertLessThan(strpos($text, 'The Eastasouth Journal of Social Science and Humanities'), strpos($text, 'Sanskara Manajemen dan Bisnis'));
        $this->assertLessThan(strpos($text, 'The Eastasouth Accounting and Finance'), strpos($text, 'The Eastasouth Journal of Social Science and Humanities'));
        $this->assertLessThan(strpos($text, 'The Eastasouth Management and Business'), strpos($text, 'The Eastasouth Accounting and Finance'));
    }

    public function test_most_expensive_apc_question_lists_journals_from_highest_price(): void
    {
        $this->send('jurnal paling mahal?');

        $text = $this->replies()->implode("\n");

        $this->assertStringContainsString('paling mahal ESMB (Rp 1.250.000)', $text);
        $this->assertLessThan(strpos($text, 'The Eastasouth Accounting and Finance'), strpos($text, 'The Eastasouth Management and Business'));
        $this->assertLessThan(strpos($text, 'The Eastasouth Journal of Social Science and Humanities'), strpos($text, 'The Eastasouth Accounting and Finance'));
        $this->assertLessThan(strpos($text, 'Sanskara Manajemen dan Bisnis'), strpos($text, 'The Eastasouth Journal of Social Science and Humanities'));
    }

    public function test_daftar_jurnalnya_apa_aja_lists_journals_grouped_by_portal(): void
    {
        $this->send('daftar jurnalnya apa aja');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Ini daftarnya', $reply);
        $this->assertStringContainsString('Total ada 5 jurnal Eastasouth di tiga portal OJS', $reply);
        $this->assertStringContainsString('Eastasouth Scientific Journals (4 jurnal)', $reply);
        $this->assertStringContainsString('Sanskara Journals (1 jurnal)', $reply);
        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringContainsString('SMB', $reply);
    }

    public function test_coba_sebutkan_after_a_count_answer_expands_the_journal_list(): void
    {
        $this->seedJournalCountEntry();

        $this->send('berapa jumlah jurnal semuanya?');

        $this->assertStringContainsString('Ada 17 jurnal di tiga portal', $this->lastReply());

        $this->send('coba sebutkan');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Ini daftarnya', $reply);
        $this->assertStringContainsString('Total ada 5 jurnal Eastasouth di tiga portal OJS', $reply);
        $this->assertStringContainsString('Eastasouth Scientific Journals (4 jurnal)', $reply);
        $this->assertStringContainsString('Sanskara Journals (1 jurnal)', $reply);
        $this->assertStringContainsString('ESAF', $reply);
        $this->assertStringNotContainsString('belum menangkap maksudnya', $reply);
    }

    public function test_list_follow_up_after_a_count_answer_is_answered(): void
    {
        $this->seedJournalCountEntry();

        $this->send('berapa jumlah jurnal semuanya?');
        $this->send('yang 17 jurnal itu ada listnya?');

        $reply = $this->lastReply();

        $this->assertStringContainsString('Ini daftarnya', $reply);
        $this->assertStringContainsString('ESMB', $reply);
        $this->assertStringContainsString('SMB', $reply);
        $this->assertStringNotContainsString('Boleh sebutkan nama jurnalnya', $reply);
    }

    private function seedJournalCountEntry(): void
    {
        $this->entry([
            'title' => 'Jumlah Jurnal',
            'question' => 'Berapa jumlah jurnal semuanya?',
            'keywords' => 'jumlah jurnal, berapa jurnal, total jurnal, 17 jurnal',
            'answer' => 'Ada 17 jurnal di tiga portal: tujuh di Eastasouth Scientific Journals, enam di Sanskara Journals, dan empat di Eastasouth Journals of Community Service (per pemeriksaan 23 November 2026). Mau saya sebutkan daftarnya?',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'perbedaan_portal',
        ]);
    }

    private function seedIssnEntries(): void
    {
        foreach (['1234-5678', '1234-5678', '1234-5678'] as $index => $number) {
            $this->entry([
                'title' => 'p-ISSN SMB '.$index,
                'question' => $index === 0 ? 'Berapa p-ISSN jurnal SMB?' : 'p-issn SMB berapa? '.$index,
                'keywords' => 'SMB, p-ISSN, pissn, issn cetak',
                'answer' => 'p-ISSN SMB menurut halaman resmi jurnal: '.$number.'.',
                'journal_code' => 'SMB',
                'journal_name' => 'Sanskara Manajemen dan Bisnis',
                'portal' => 'Sanskara Journals',
                'category' => 'pissn',
            ]);
        }

        foreach (['8765-4321', '8765-4321', '8765-4321'] as $index => $number) {
            $this->entry([
                'title' => 'e-ISSN SMB '.$index,
                'question' => $index === 0 ? 'Berapa e-ISSN jurnal SMB?' : 'e-issn SMB berapa? '.$index,
                'keywords' => 'SMB, e-ISSN, eissn, issn online',
                'answer' => 'e-ISSN SMB yang tercantum dalam sumber resmi: '.$number.'.',
                'journal_code' => 'SMB',
                'journal_name' => 'Sanskara Manajemen dan Bisnis',
                'portal' => 'Sanskara Journals',
                'category' => 'eissn',
            ]);
        }
    }
}
