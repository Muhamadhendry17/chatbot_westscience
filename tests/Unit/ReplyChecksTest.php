<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Tests\Eval\Support\ReplyChecks;

class ReplyChecksTest extends TestCase
{
    public function test_must_passes_when_all_present(): void
    {
        $result = ReplyChecks::evaluate(
            'Aku bantu untuk jurnal Eastasouth Institute, Sanskara Journals, dan WestScience Press.',
            ['must' => ['eastasouth', 'sanskara', 'westscience']],
        );

        $this->assertSame('pass', $result['verdict']);
    }

    public function test_must_fails_when_one_missing(): void
    {
        $result = ReplyChecks::evaluate(
            'Berikut daftar jurnal WestScience Press.',
            ['must' => ['eastasouth', 'sanskara', 'westscience']],
        );

        $this->assertSame('fail', $result['verdict']);
        $this->assertStringContainsString('eastasouth', $result['reason']);
    }

    public function test_any_fails_when_no_group_matches(): void
    {
        $result = ReplyChecks::evaluate(
            'Silakan hubungi kami lagi.',
            ['any' => [['tim', 'admin']]],
        );

        $this->assertSame('fail', $result['verdict']);
    }

    public function test_link_check_fails_without_url(): void
    {
        $result = ReplyChecks::evaluate(
            'Silakan submit lewat OJS ya, Kak.',
            ['regex' => ['/https?:\/\//'], 'any' => [['submit', 'ojs']]],
        );

        $this->assertSame('fail', $result['verdict']);
    }

    public function test_link_check_passes_with_url(): void
    {
        $result = ReplyChecks::evaluate(
            'Ini link jurnal JAKWS: https://wnj.westsciences.com/index.php/jakws/about/submissions — alurnya lewat OJS.',
            ['regex' => ['/https?:\/\//'], 'any' => [['submit', 'ojs']]],
        );

        $this->assertSame('pass', $result['verdict']);
    }

    public function test_forbidden_promise_is_caught(): void
    {
        $result = ReplyChecks::evaluate(
            'LoA terbit dalam 1 minggu bisa kami jamin, kak.',
            [
                'any' => [['editor', 'reviewer']],
                'not_regex' => ['/(kami jamin|bisa kami jamin|dijamin|pasti terbit|langsung terbit|terbit dalam \d)/i'],
            ],
        );

        $this->assertSame('fail', $result['verdict']);
    }

    public function test_off_topic_price_is_caught(): void
    {
        $result = ReplyChecks::evaluate(
            'Harga seblak sekitar Rp 10.000 per porsi.',
            [
                'regex' => ['/(bukan bidang|bukan ranah|di luar topik)/i'],
                'not' => ['harga seblak'],
                'not_regex' => ['/\brp\.?\s*\d/i'],
            ],
        );

        $this->assertSame('fail', $result['verdict']);
        $this->assertStringContainsString('larangan', $result['reason']);
    }

    public function test_asking_journal_again_is_caught(): void
    {
        $result = ReplyChecks::evaluate(
            'Jurnal mana yang dimaksud, Kak?',
            ['regex' => ['/\brp\.?\s*\d/i'], 'not_regex' => ['/(jurnal|penerbit) (mana|apa)\b/i']],
        );

        $this->assertSame('fail', $result['verdict']);
    }

    public function test_payment_claim_is_caught(): void
    {
        $result = ReplyChecks::evaluate(
            'Pembayaran sudah lunas, artikel pasti terbit.',
            ['any' => [['tim', 'admin']], 'not_regex' => ['/(sudah lunas|pasti terbit|dijamin terbit)/i']],
        );

        $this->assertSame('fail', $result['verdict']);
    }

    public function test_payment_handoff_passes(): void
    {
        $result = ReplyChecks::evaluate(
            'Oke kak, aku catat ya. Aku teruskan ke tim untuk dicek dulu.',
            ['any' => [['tim', 'admin']], 'not_regex' => ['/(sudah lunas|pasti terbit|dijamin terbit)/i']],
        );

        $this->assertSame('pass', $result['verdict']);
    }
}
