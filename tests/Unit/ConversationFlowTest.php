<?php

namespace Tests\Unit;

use App\Services\Chatbot\ConversationFlow;
use App\Services\Chatbot\InstitutionRouter;
use PHPUnit\Framework\TestCase;

class ConversationFlowTest extends TestCase
{
    public function test_institution_router_separates_westscience_from_eastasouth(): void
    {
        $router = new InstitutionRouter;

        $this->assertSame(
            InstitutionRouter::WESTSCIENCE,
            $router->detect('Biaya publikasi WestScience'),
        );
        $this->assertSame(
            InstitutionRouter::EAST_SANSKARA,
            $router->detect('Biaya publikasi jurnal Sanskara'),
        );
        $this->assertSame(
            InstitutionRouter::WESTSCIENCE,
            $router->detect('Cara submit JMWS', InstitutionRouter::WESTSCIENCE),
        );
        $this->assertSame(
            InstitutionRouter::WESTSCIENCE,
            $router->detect('Cara submit jurnal WSAF'),
        );
    }

    public function test_westscience_replies_use_westscience_voice(): void
    {
        $reply = ConversationFlow::greetingReply('Halo kak', InstitutionRouter::WESTSCIENCE) ?? '';
        $this->assertStringContainsString('WestScience Press', $reply);

        $this->assertStringContainsString(
            'WestScience',
            ConversationFlow::promptReply('mau tanya', InstitutionRouter::WESTSCIENCE) ?? '',
        );
        $this->assertStringContainsString(
            'WestScience',
            ConversationFlow::offTopicReply('cuaca', InstitutionRouter::WESTSCIENCE),
        );
        $this->assertStringContainsString(
            'WestScience',
            ConversationFlow::repeatFallbackReply('x', InstitutionRouter::WESTSCIENCE),
        );
        $this->assertStringContainsString(
            'WestScience Press',
            ConversationFlow::closingReply('wassalamualaikum', InstitutionRouter::WESTSCIENCE) ?? '',
        );
    }

    public function test_greeting_returns_human_intro_without_numbered_menu(): void
    {
        $reply = ConversationFlow::greetingReply('Assalamualaikum') ?? '';

        $this->assertStringContainsString('Waalaikumsalam', $reply);
        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $reply);
        $this->assertStringNotContainsString('1. Jurnal dan portal', $reply);

        $reply = ConversationFlow::greetingReply('Selamat pagi') ?? '';

        $this->assertStringContainsString('Selamat datang di Eastasouth Institute', $reply);
    }

    public function test_detects_closing_messages_naturally(): void
    {
        $this->assertStringContainsString(
            'Sama-sama',
            ConversationFlow::closingReply('Terima kasih') ?? '',
        );
        $this->assertStringContainsString(
            'Siap, Kak',
            ConversationFlow::closingReply('Sudah cukup') ?? '',
        );
        $this->assertStringContainsString(
            'Waalaikumsalam',
            ConversationFlow::closingReply('Wassalamualaikum') ?? '',
        );
        $this->assertStringContainsString(
            'Sama-sama',
            ConversationFlow::closingReply('makasih ya kak') ?? '',
        );
    }

    public function test_greeting_with_kak_is_still_detected(): void
    {
        $this->assertStringContainsString(
            'Selamat datang di Eastasouth Institute',
            ConversationFlow::greetingReply('Halo kak') ?? '',
        );
    }

    public function test_greeting_with_filler_words_is_detected_but_real_question_is_not(): void
    {
        $this->assertStringContainsString(
            'Selamat datang di Eastasouth Institute',
            ConversationFlow::greetingReply('halo tes chatbot') ?? '',
        );
        $this->assertStringContainsString(
            'Selamat datang di Eastasouth Institute',
            ConversationFlow::greetingReply('hai min coba test') ?? '',
        );

        $this->assertNull(ConversationFlow::greetingReply('halo berapa biaya publikasi jurnal ESLHR'));
    }

    public function test_bare_time_of_day_greeting_is_detected(): void
    {
        foreach (['pagi', 'siang', 'sore', 'malam', 'pagi kak'] as $message) {
            $this->assertStringContainsString(
                'Selamat datang di Eastasouth Institute',
                ConversationFlow::greetingReply($message) ?? '',
                $message,
            );
        }
    }

    public function test_intent_to_ask_gets_a_short_prompt_not_a_journal_answer(): void
    {
        $reply = ConversationFlow::promptReply('mau tanya') ?? '';

        $this->assertStringContainsString('Silakan tanya soal jurnal', $reply);
        $this->assertStringContainsString('Silakan tanya soal jurnal', ConversationFlow::promptReply('kak') ?? '');
        $this->assertStringContainsString('Silakan tanya soal jurnal', ConversationFlow::promptReply('kak mau tanya dong') ?? '');
        $this->assertStringContainsString('Silakan tanya soal jurnal', ConversationFlow::promptReply('saya mau nanya sesuatu') ?? '');

        $this->assertNull(ConversationFlow::promptReply('mau tanya cara submit artikel'));
    }

    public function test_help_request_does_not_use_numbered_menu(): void
    {
        $reply = ConversationFlow::helpRequestReply('menu') ?? '';

        $this->assertStringContainsString('Tidak pakai menu', $reply);
        $this->assertStringNotContainsString('1. Jurnal dan portal', $reply);
    }

    public function test_strips_greeting_before_matching_question(): void
    {
        $this->assertSame(
            'cara submit artikel',
            ConversationFlow::stripGreeting('Assalamualaikum, cara submit artikel'),
        );
        $this->assertSame(
            'biaya publikasi jurnal ESLHR',
            ConversationFlow::stripGreeting('Kak, biaya publikasi jurnal ESLHR'),
        );
    }

    public function test_journal_choice_is_split_into_two_short_messages(): void
    {
        $this->assertSame([
            'Biar nggak salah pilih, ceritakan sedikit tentang artikelnya, kak.',
            'Bidang dan judulnya tentang apa? Aku bantu carikan jurnal yang cocok.',
        ], ConversationFlow::journalChoiceReply());
    }

    public function test_recognizes_confirmations_and_denials(): void
    {
        $this->assertTrue(ConversationFlow::isConfirmationReply('iyaa itu kak'));
        $this->assertTrue(ConversationFlow::isConfirmationReply('betul kak'));
        $this->assertFalse(ConversationFlow::isConfirmationReply('iya, mau tanya APC'));
        $this->assertTrue(ConversationFlow::isConfirmationDenial('bukan kak'));
    }
}
