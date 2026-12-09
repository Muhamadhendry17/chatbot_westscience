<?php

namespace Tests\Feature;

use App\Models\KnowledgeBase;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CategoryIntentTest extends TestCase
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

        $this->seedJournal('SPP', 'Sanskara Pendidikan dan Pengajaran', 'Sanskara Journals', [
            'open_access' => 'SPP menyajikan artikel lewat situs jurnal yang bersifat open access bagi pembaca.',
            'bulan_terbit' => 'Jadwal bulan terbit SPP: Januari, Mei, September.',
            'arsip' => 'Arsip terbitan SPP dapat dilihat di halaman arsip jurnal.',
            'similarity' => 'Batas Turnitin SPP belum tercatat; aku cek dulu ke tim ya.',
            'lisensi' => 'Lisensi artikel SPP memakai Creative Commons CC BY-SA 4.0.',
            'jenis_artikel' => 'SPP menerima artikel penelitian, review article, dan studi kasus.',
            'nama_jurnal' => 'SPP adalah singkatan dari Sanskara Pendidikan dan Pengajaran.',
            'biaya_internasional' => 'Untuk penulis luar negeri, SPP belum menetapkan biaya khusus; aku cek dulu ke tim ya.',
            'template' => 'Template dan Author Guidelines SPP ada di halaman jurnal; aku cek tautannya dulu ya.',
            'frekuensi' => 'Jadwal SPP ada dua versi: halaman utama Januari, Mei, September; halaman About Februari-Mei, Juni-September, Oktober-Januari. Aku pastikan dulu ya.',
        ]);

        $this->seedJournal('ESLE', 'The Eastasouth Journal of Learning and Educations', 'Eastasouth Scientific Journals', [
            'open_access' => 'ESLE menyajikan artikel lewat situs jurnal yang bersifat open access bagi pembaca.',
            'similarity' => 'Batas Turnitin ESLE belum tercatat; aku cek dulu ke tim ya.',
            'lisensi' => 'Lisensi artikel ESLE memakai Creative Commons CC BY-SA 4.0.',
        ]);
    }

    /**
     * @param  array<string, string>  $answers
     */
    private function seedJournal(string $code, string $name, string $portal, array $answers): void
    {
        KnowledgeBase::create([
            'title' => 'Profil '.$code,
            'question' => 'Apa itu jurnal '.$code.'?',
            'keywords' => $code.', profil jurnal',
            'answer' => $name.' ('.$code.') adalah jurnal ilmiah di bawah '.$portal.'.',
            'journal_code' => $code,
            'journal_name' => $name,
            'portal' => $portal,
            'category' => 'profil',
            'knowledge_scope' => 'east_sanskara',
            'is_active' => true,
        ]);

        foreach ($answers as $category => $answer) {
            $questions = [
                'open_access' => $code.' bisa dibaca gratis ga?',
                'bulan_terbit' => $code.' edisi bulan apa?',
                'arsip' => 'Di mana melihat volume dan nomor terbit '.$code.'?',
                'similarity' => 'Batas turnitin '.$code.' berapa persen?',
                'lisensi' => 'Lisensi artikel '.$code.' apa?',
                'jenis_artikel' => $code.' terima review article ga?',
                'nama_jurnal' => $code.' kepanjangannya apa?',
                'biaya_internasional' => 'Apakah ada biaya khusus penulis luar negeri di '.$code.'?',
                'template' => $code.' ada template ga?',
            ];

            KnowledgeBase::create([
                'title' => ucfirst($category).' '.$code,
                'question' => $questions[$category] ?? 'Pertanyaan '.$category.' '.$code,
                'keywords' => $code.', '.$category,
                'answer' => $answer,
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => $category,
                'months' => 'Januari, Mei, September',
                'verification_status' => match ($category) {
                    'similarity' => 'belum_tersedia',
                    'template', 'biaya_internasional', 'frekuensi' => 'perlu_konfirmasi',
                    default => 'terverifikasi',
                },
                'knowledge_scope' => 'east_sanskara',
                'is_active' => true,
            ]);
        }
    }

    private function url(): string
    {
        return '/api/webhook/whatsapp/'.Setting::webhookSecret();
    }

    private function send(string $text): void
    {
        $this->counter++;

        $this->postJson($this->url(), [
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

    public function test_open_access_question_is_answered_instead_of_price_listing(): void
    {
        $reply = $this->replyTo('spp bisa dibaca gratis ga');

        $this->assertStringContainsString('open access', $reply);
        $this->assertStringNotContainsString('silakan sebutkan jurnal', $reply);
    }

    public function test_edition_month_question_returns_the_schedule(): void
    {
        $reply = $this->replyTo('spp edisi bulan apa');

        $this->assertStringContainsString('januari', $reply);
        $this->assertStringNotContainsString('adalah jurnal ilmiah di bawah', $reply);
    }

    public function test_schedule_answer_flags_conflicting_kb_information(): void
    {
        $reply = $this->replyTo('spp edisi bulan apa');

        $this->assertStringContainsString('januari', $reply);
        $this->assertStringContainsString('berbeda', $reply);
    }

    public function test_volume_and_issue_question_returns_the_archive_answer(): void
    {
        $reply = $this->replyTo('di mana melihat volume dan nomor terbit spp');

        $this->assertStringContainsString('arsip', $reply);
        $this->assertStringNotContainsString('jadwal bulan terbit', $reply);
    }

    public function test_similarity_limit_question_uses_the_hedged_answer(): void
    {
        $reply = $this->replyTo('batas turniitn spp berapa persen');

        $this->assertStringContainsString('turnitin', $reply);
        $this->assertStringContainsString('belum tercatat', $reply);
    }

    public function test_license_question_with_typos_still_finds_the_license_answer(): void
    {
        $reply = $this->replyTo('lisnesi atrikel esle apa');

        $this->assertStringContainsString('cc by-sa', $reply);
        $this->assertStringNotContainsString('silakan sebutkan jurnal', $reply);
    }

    public function test_review_article_question_returns_article_types(): void
    {
        $reply = $this->replyTo('spp nerima review article ga');

        $this->assertStringContainsString('studi kasus', $reply);
        $this->assertStringNotContainsString('double-blind', $reply);
    }

    public function test_journal_acronym_question_returns_the_full_name(): void
    {
        $reply = $this->replyTo('spp kepanjangannya apa');

        $this->assertStringContainsString('sanskara pendidikan dan pengajaran', $reply);
    }

    public function test_international_author_fee_question_is_hedged(): void
    {
        $reply = $this->replyTo('apakah ada biaya khusus penulis luar negeri di spp');

        $this->assertStringContainsString('belum menetapkan', $reply);
        $this->assertStringNotContainsString('apc spp', $reply);
    }

    public function test_template_typo_with_journal_code_does_not_ask_for_the_journal_again(): void
    {
        $reply = $this->replyTo('spp ada tmeplate ga kak');

        $this->assertStringContainsString('template', $reply);
        $this->assertStringNotContainsString('sebut nama atau kode jurnalnya', $reply);
    }

    public function test_acronym_question_with_typo_returns_the_full_name(): void
    {
        $reply = $this->replyTo('spp kpeanjangannya apa');

        $this->assertStringContainsString('sanskara pendidikan dan pengajaran', $reply);
    }

    public function test_similarity_typo_variant_is_still_recognised(): void
    {
        $reply = $this->replyTo('spp batas turintin berapa persen');

        $this->assertStringContainsString('belum tercatat', $reply);
    }

    public function test_schedule_keyword_typo_is_still_recognised(): void
    {
        $reply = $this->replyTo('spp jadwal terbityna gmn');

        $this->assertStringContainsString('januari', $reply);
        $this->assertStringNotContainsString('silakan sebutkan jurnal', $reply);
    }

    public function test_review_article_typo_returns_article_types(): void
    {
        $reply = $this->replyTo('spp nerima review atricle ga');

        $this->assertStringContainsString('studi kasus', $reply);
        $this->assertStringNotContainsString('double-blind', $reply);
    }

    public function test_unclear_intent_with_named_journal_does_not_ask_for_the_journal_again(): void
    {
        $reply = $this->replyTo('spp xyz abc');

        $this->assertStringContainsString('untuk jurnal spp', $reply);
        $this->assertStringContainsString('jadwal terbit', $reply);
        $this->assertStringNotContainsString('silakan sebutkan jurnal', $reply);
    }

    public function test_discount_request_is_handed_off_instead_of_quoting_the_apc(): void
    {
        KnowledgeBase::create([
            'title' => 'APC SPP',
            'question' => 'Berapa APC SPP?',
            'keywords' => 'SPP, apc',
            'answer' => 'Biaya publikasi (APC) SPP: Rp 1.000.000.',
            'journal_code' => 'SPP',
            'journal_name' => 'Sanskara Pendidikan dan Pengajaran',
            'portal' => 'Sanskara Journals',
            'category' => 'apc',
            'months' => 'Januari, Mei, September',
            'verification_status' => 'terverifikasi',
            'knowledge_scope' => 'east_sanskara',
            'is_active' => true,
        ]);

        $reply = $this->replyTo('bisa diskon apc ga kak');

        $this->assertStringContainsString('tim', $reply);
        $this->assertStringNotContainsString('1.000.000', $reply);
    }
}
