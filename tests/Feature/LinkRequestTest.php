<?php

namespace Tests\Feature;

use App\Models\KnowledgeBase;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LinkRequestTest extends TestCase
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

    private function lastReply(): string
    {
        return (string) Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->last();
    }

    private function replies(): array
    {
        return Http::recorded()
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sendText'))
            ->map(fn ($pair) => (string) $pair[0]['text'])
            ->values()
            ->all();
    }

    private function entry(array $attributes): void
    {
        KnowledgeBase::create($attributes + [
            'is_active' => true,
            'knowledge_scope' => 'east_sanskara',
        ]);
    }

    private function seedKnowledgeBase(): void
    {
        $journals = [
            ['SMB', 'Sanskara Manajemen dan Bisnis', 'Sanskara Journals', 'https://sj.eastasouth-institute.com/index.php/smb'],
            ['ESMB', 'The Eastasouth Management and Business', 'Eastasouth Scientific Journals', 'https://esj.eastasouth-institute.com/index.php/esmb'],
            ['ESAF', 'The Es Accounting and Finance', 'Eastasouth Scientific Journals', 'https://esj.eastasouth-institute.com/index.php/esaf'],
        ];

        foreach ($journals as [$code, $name, $portal, $base]) {
            $slug = strtolower($code);

            $this->entry([
                'title' => 'Profil '.$code,
                'question' => 'Apa itu jurnal '.$code.'?',
                'keywords' => $code.', profil jurnal '.$code.', '.$name,
                'answer' => $name.' ('.$code.') adalah jurnal di bawah '.$portal.'. Situs resmi: '.$base.'.',
                'link' => $base,
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'profil',
            ]);

            $this->entry([
                'title' => 'Submission '.$code,
                'question' => 'Bagaimana cara submit artikel ke jurnal '.$code.'?',
                'keywords' => $code.', cara submit, kirim naskah '.$code,
                'answer' => 'Buka '.$base.', pelajari Author Guidelines dan checklist, daftar/masuk sebagai author, lalu submit lewat '.$base.'/about/submissions. Unggah naskah sesuai template.',
                'link' => $base.'/about/submissions',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'submission',
            ]);

            $this->entry([
                'title' => 'Template '.$code,
                'question' => 'Di mana template jurnal '.$code.'?',
                'keywords' => $code.', template, author guidelines',
                'answer' => 'Template terbaru '.$code.' ada di halaman jurnal ('.$base.') dan halaman Author Guidelines ('.$base.'/author-guidelines).',
                'link' => $base.'/author-guidelines',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'template',
            ]);

            $this->entry([
                'title' => 'Pedoman '.$code,
                'question' => 'Apa pedoman penulis jurnal '.$code.'?',
                'keywords' => $code.', pedoman penulis, author guidelines',
                'answer' => 'Halaman Author Guidelines '.$code.': '.$base.'/author-guidelines. Pedoman ini memuat syarat naskah dan referensi.',
                'link' => $base.'/author-guidelines',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'pedoman',
            ]);

            $this->entry([
                'title' => 'APC '.$code,
                'question' => 'Berapa APC jurnal '.$code.'?',
                'keywords' => $code.', apc, biaya publikasi',
                'answer' => 'Biaya publikasi (APC) '.$code.': Rp 750.000.',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'apc',
            ]);

            $this->entry([
                'title' => 'Link '.$code,
                'question' => 'Apa link jurnal '.$code.'?',
                'keywords' => $code.', link jurnal, situs resmi',
                'answer' => 'Situs resmi '.$code.': '.$base.'. Portal penerbitnya adalah https://esj.eastasouth-institute.com.',
                'link' => $base,
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'link',
            ]);

            $this->entry([
                'title' => 'Arsip '.$code,
                'question' => 'Di mana arsip jurnal '.$code.'?',
                'keywords' => $code.', arsip, archive',
                'answer' => 'Arsip terbitan '.$code.' dapat dilihat di '.$base.'/issue/archive.',
                'link' => $base.'/issue/archive',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'arsip',
            ]);

            $this->entry([
                'title' => 'Editorial '.$code,
                'question' => 'Bagaimana proses editorial jurnal '.$code.'?',
                'keywords' => $code.', editorial, proses review',
                'answer' => 'Kebijakan proses editorial dan/atau review '.$code.' tersedia pada '.$base.'/peer-review-process.',
                'link' => $base.'/peer-review-process',
                'journal_code' => $code,
                'journal_name' => $name,
                'portal' => $portal,
                'category' => 'editorial',
            ]);
        }

        $this->entry([
            'title' => 'Kontak Pengelola',
            'question' => 'Bagaimana cara menghubungi editor jurnal?',
            'keywords' => 'kontak, hubungi editor, email jurnal',
            'answer' => 'Email pengelola: journalsanskara@gmail.com dan eastasouth.jcs@gmail.com.',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'kontak',
        ]);

        $this->entry([
            'title' => 'Portal Eastasouth',
            'question' => 'Apa saja portal jurnal Eastasouth?',
            'keywords' => 'portal, tiga portal, daftar portal',
            'answer' => 'Tiga portal: Eastasouth Scientific Journals (https://esj.eastasouth-institute.com/), Sanskara Journals (https://sj.eastasouth-institute.com/), dan Eastasouth Journals of Community Service (https://ejcs.eastasouth-institute.com/).',
            'journal_code' => 'ALL',
            'journal_name' => 'Eastasouth Institute',
            'category' => 'portal',
        ]);
    }

    public function test_submission_question_has_no_url_and_offers_the_link(): void
    {
        $this->send('cara submit artikel ke SMB');

        $reply = implode(' ', $this->replies());

        $this->assertStringNotContainsString('http', $reply);
        $this->assertStringContainsString('SMB', $reply);
        $this->assertMatchesRegularExpression('/mau (?:saya|aku) kirim linknya|kalau perlu linknya|mau (?:saya|aku) bagikan link/iu', $reply);
    }

    public function test_follow_up_link_request_sends_exactly_one_smb_link(): void
    {
        $this->send('cara submit artikel ke SMB');
        $this->send('mau linknya');

        $reply = $this->lastReply();

        $this->assertSame(1, substr_count($reply, 'http'));
        $this->assertStringContainsString('index.php/smb', $reply);
        $this->assertStringNotContainsString('esmb', $reply);
        $this->assertStringNotContainsString('esaf', $reply);
    }

    public function test_link_esaf_sends_only_the_esaf_link(): void
    {
        $this->send('link esaf');

        $reply = $this->lastReply();

        $this->assertSame(1, substr_count($reply, 'http'));
        $this->assertStringContainsString('index.php/esaf', $reply);
        $this->assertStringNotContainsString('index.php/esmb', $reply);
        $this->assertStringNotContainsString('index.php/smb', $reply);
    }

    public function test_template_where_question_sends_the_template_link(): void
    {
        $this->send('template esmb di mana');

        $reply = $this->lastReply();

        $this->assertSame(1, substr_count($reply, 'http'));
        $this->assertStringContainsString('index.php/esmb', $reply);
        $this->assertStringContainsString('author-guidelines', $reply);
    }

    public function test_affirmative_reply_after_a_link_offer_sends_the_link(): void
    {
        $this->send('cara submit artikel ke SMB');
        $this->send('iya');

        $reply = $this->lastReply();

        $this->assertSame(1, substr_count($reply, 'http'));
        $this->assertStringContainsString('index.php/smb', $reply);
    }

    public function test_link_offer_is_not_repeated_when_the_user_ignores_it(): void
    {
        $this->send('cara submit artikel ke SMB');
        $this->assertMatchesRegularExpression('/mau (?:saya|aku) kirim linknya|kalau perlu linknya|mau (?:saya|aku) bagikan link/iu', $this->lastReply());

        $this->send('cara submit artikel ke ESMB');

        $this->assertDoesNotMatchRegularExpression('/mau (?:saya|aku) kirim linknya|kalau perlu linknya|mau (?:saya|aku) bagikan link/iu', $this->lastReply());
        $this->assertStringNotContainsString('http', $this->lastReply());
    }

    public function test_non_link_replies_never_contain_urls(): void
    {
        foreach ([
            'apa itu jurnal SMB?',
            'berapa APC SMB?',
            'cara submit artikel ke ESMB',
            'apa fokus jurnal ESMB?',
            'bingung',
            'menu',
            'qwerty zxcvbn',
            'kontak',
            'jadwal terbit SMB',
        ] as $message) {
            $this->send($message);

            $reply = $this->lastReply();

            $this->assertStringNotContainsString('http', $reply, 'Balasan untuk: '.$message);
        }
    }
}
