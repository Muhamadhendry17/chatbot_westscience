<?php

namespace Tests\Unit;

use App\Services\Chatbot\LinkPolicy;
use PHPUnit\Framework\TestCase;

class LinkPolicyTest extends TestCase
{
    public function test_detects_direct_link_requests(): void
    {
        foreach (['link esaf', 'mau linknya', 'kirim tautan jurnal', 'website smb', 'portal eastasouth', 'template esmb di mana', 'pedoman esaf', 'arsip smb', 'minta alamatnya'] as $message) {
            $this->assertTrue(LinkPolicy::isRequest($message), $message);
        }
    }

    public function test_does_not_treat_normal_questions_as_link_requests(): void
    {
        foreach ([
            'cara submit artikel ke SMB',
            'berapa APC SMB?',
            'apa itu jurnal ESMB?',
            'gimana pastikannya',
            'implementasi K-means clistering untuk pengelompokan data pelanggan berbasis web',
            'jurnal mana yang cocok untuk artikel manajemen',
            'model discovery learning untuk hasil belajar siswa kelas 5, masuk jurnal mana?',
            'jurnal apa yang paling pas untuk topik ini',
            'aku bingung mau publish di mana',
            'jurnal mana yang cocok untuk topik penelitian saya',
            'harga seblak',
            'apakah ada template dan berapa jumlah halamannya',
        ] as $message) {
            $this->assertFalse(LinkPolicy::isRequest($message), $message);
        }
    }

    public function test_detects_short_affirmations_only(): void
    {
        foreach (['iya', 'iya kak', 'boleh', 'mau', 'kirim', 'ok', 'yes'] as $message) {
            $this->assertTrue(LinkPolicy::isAffirmation($message), $message);
        }

        $this->assertFalse(LinkPolicy::isAffirmation('iya tapi saya mau tanya lain'));
        $this->assertFalse(LinkPolicy::isAffirmation('tidak'));
    }

    public function test_recognises_its_own_link_offer(): void
    {
        $this->assertTrue(LinkPolicy::offersLink('Buka halaman jurnal. Mau saya kirim linknya, Kak?'));
        $this->assertTrue(LinkPolicy::offersLink('Kalau perlu linknya, bilang aja ya.'));
        $this->assertFalse(LinkPolicy::offersLink('Mau saya bantu cek APC jurnalnya?'));
    }

    public function test_strips_urls_and_keeps_the_sentence_natural(): void
    {
        $text = 'Buka https://example.com/smb, pelajari Author Guidelines dan checklist, daftar/masuk sebagai author, lalu submit lewat https://example.com/smb/about/submissions. Unggah naskah sesuai template.';

        $clean = LinkPolicy::stripUrls($text, 'SMB');

        $this->assertStringNotContainsString('http', $clean);
        $this->assertStringContainsString('Buka halaman jurnal SMB', $clean);
        $this->assertStringContainsString('submit lewat formulir OJS', $clean);
        $this->assertStringNotContainsString(' ,', $clean);
        $this->assertStringNotContainsString('  ', $clean);
    }

    public function test_strips_portal_and_profile_link_sentences(): void
    {
        $text = 'Jurnal Uji adalah jurnal ilmiah. Situs resmi: https://example.com/uji. Portal penerbitnya adalah https://example.com.';

        $clean = LinkPolicy::stripUrls($text, 'UJI');

        $this->assertSame('Jurnal Uji adalah jurnal ilmiah.', $clean);
    }

    public function test_strips_full_domains_without_leaving_broken_fragments(): void
    {
        $text = 'Boleh cek halaman ini ya: https://sj.eastasouth-institute.com/index.php/sak/about/submissions. Saya cek dulu juga.';

        $clean = LinkPolicy::stripUrls($text, 'SAK');

        $this->assertStringNotContainsString('http', $clean);
        $this->assertStringNotContainsString('eastasouth-institute.com', $clean);
        $this->assertStringNotContainsString('Bahasa.eastasouth', $clean);
        $this->assertStringNotContainsString('  ', $clean);
    }
}
