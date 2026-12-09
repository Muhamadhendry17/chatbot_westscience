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
        $journals = collect([
            (object) [
                'journal_code' => 'WSAF',
                'journal_name' => 'West Science Accounting and Finance',
                'knowledge_scope' => InstitutionRouter::WESTSCIENCE,
            ],
        ]);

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
            $router->detect('Cara submit jurnal WSAF', null, $journals),
        );
    }

    public function test_router_uses_active_journal_metadata_and_refuses_ambiguous_publishers(): void
    {
        $router = new InstitutionRouter;
        $journals = collect([
            (object) [
                'journal_code' => 'SDI',
                'journal_name' => 'Sustainable Development Insights',
                'knowledge_scope' => InstitutionRouter::WESTSCIENCE,
            ],
            (object) [
                'journal_code' => 'ESAF',
                'journal_name' => 'The Eastasouth Accounting and Finance',
                'knowledge_scope' => InstitutionRouter::EAST_SANSKARA,
            ],
        ]);

        $this->assertNull($router->resolve('daftar jurnal', null, $journals));
        $this->assertSame(
            InstitutionRouter::WESTSCIENCE,
            $router->resolve('jadwal Sustainable Development Insights', null, $journals),
        );
        $this->assertSame(
            InstitutionRouter::EAST_SANSKARA,
            $router->resolve('berapa jadwal ESAF', null, $journals),
        );
        $this->assertSame(
            InstitutionRouter::WESTSCIENCE,
            $router->resolve('daftar jurnal', null, $journals->take(1)),
        );
    }

    public function test_publisher_scope_selection_accepts_polite_suffixes(): void
    {
        $router = new InstitutionRouter;

        $this->assertSame(
            InstitutionRouter::WESTSCIENCE,
            $router->scopeSelection('WestScience kak'),
        );
        $this->assertSame(
            InstitutionRouter::EAST_SANSKARA,
            $router->scopeSelection('Eastasouth Institute dan Sanskara ya kak'),
        );
    }

    public function test_router_detects_ambiguous_publishers_and_scope_only_follow_ups(): void
    {
        $router = new InstitutionRouter;

        $this->assertTrue($router->mentionsMultipleScopes('Sanskara atau WestScience'));
        $this->assertFalse($router->mentionsMultipleScopes('WestScience saja'));
        $this->assertTrue($router->isScopeOnlyReference('kalo WestScience?'));
        $this->assertTrue($router->isScopeOnlyReference('Sanskara ya kak'));
        $this->assertFalse($router->isScopeOnlyReference('jurnal WestScience yang cocok untuk bisnis'));
    }

    public function test_router_resolves_single_multiple_and_all_publisher_selections(): void
    {
        $router = new InstitutionRouter;

        $this->assertSame(
            [InstitutionRouter::WESTSCIENCE],
            $router->publisherSelection('WestScience Press'),
        );
        $this->assertSame(
            [InstitutionRouter::EAST_SANSKARA],
            $router->publisherSelection('Sanskara Journals'),
        );
        $this->assertSame(
            [InstitutionRouter::EAST_SANSKARA],
            $router->publisherSelection('Eastasouth Institute dan Sanskara Journals'),
        );
        $this->assertSame(
            [InstitutionRouter::EAST_SANSKARA, InstitutionRouter::WESTSCIENCE],
            $router->publisherSelection('Eastasouth dan WestScience'),
        );
        $this->assertSame(
            [InstitutionRouter::EAST_SANSKARA, InstitutionRouter::WESTSCIENCE],
            $router->publisherSelection('ketiganya'),
        );
        $this->assertNull($router->publisherSelection('daftar semua jurnal WestScience'));
        $this->assertNull($router->publisherSelection('berapa biaya publikasi jurnal WestScience?'));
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

    public function test_fallback_replies_mention_all_publishers_in_every_scope(): void
    {
        foreach ([null, InstitutionRouter::EAST_SANSKARA, InstitutionRouter::WESTSCIENCE] as $scope) {
            $replies = [
                ConversationFlow::fallbackReply('Silakan sebutkan jurnal atau topiknya, Kak.', $scope),
                ConversationFlow::repeatFallbackReply('seed', $scope),
                ConversationFlow::offTopicReply('seed', $scope),
            ];

            foreach ($replies as $reply) {
                $this->assertStringContainsString('Eastasouth', $reply);
                $this->assertStringContainsString('Sanskara', $reply);
                $this->assertStringContainsString('WestScience', $reply);
            }
        }
    }

    public function test_complete_configured_fallback_is_not_duplicated(): void
    {
        $configured = 'Pertanyaan tentang Eastasouth Institute, Sanskara Journals, atau WestScience Press?';

        $this->assertSame(
            $configured,
            ConversationFlow::fallbackReply($configured, InstitutionRouter::WESTSCIENCE),
        );
    }

    public function test_media_and_clarify_replies_mention_all_publishers(): void
    {
        $replies = [
            ConversationFlow::mediaReply('[media:image]', null),
            ConversationFlow::clarifyReply(),
        ];

        foreach ($replies as $reply) {
            $this->assertStringContainsString('Eastasouth Institute', $reply);
            $this->assertStringContainsString('Sanskara Journals', $reply);
            $this->assertStringContainsString('WestScience Press', $reply);
        }
    }

    public function test_fallback_escalation_mentions_all_publishers(): void
    {
        $reply = ConversationFlow::fallbackEscalationReply();

        $this->assertStringContainsString('daftar jurnal', $reply);
        $this->assertStringContainsString('Eastasouth Institute', $reply);
        $this->assertStringContainsString('Sanskara Journals', $reply);
        $this->assertStringContainsString('WestScience Press', $reply);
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

    public function test_islamic_greeting_is_sent_as_three_messages(): void
    {
        $parts = ConversationFlow::greetingReplyParts('assalamualaikum kak', InstitutionRouter::WESTSCIENCE);

        $this->assertCount(3, $parts);
        $this->assertSame('Waalaikumsalam, kak.', $parts[0]);
        $this->assertSame(ConversationFlow::timeBasedGreeting(), $parts[1]);
        $this->assertSame(
            'Terima kasih telah menghubungi Admin WestScience Press. Silakan beri tahu apa yang bisa kami bantu.',
            $parts[2],
        );
    }

    public function test_greeting_and_prompt_are_neutral_when_the_publisher_is_not_known(): void
    {
        $reply = ConversationFlow::greetingReply('Halo kak', null) ?? '';

        $this->assertStringContainsString('Eastasouth Institute dan Sanskara', $reply);
        $this->assertStringContainsString('WestScience Press', $reply);
        $this->assertStringNotContainsString('Selamat datang di Eastasouth Institute', $reply);
        $this->assertStringContainsString('penerbitnya', ConversationFlow::promptReply('mau tanya', null) ?? '');
        $this->assertStringContainsString('WestScience Press', ConversationFlow::publisherChoiceReply());
    }

    public function test_repeat_greeting_always_mentions_all_three_publishers(): void
    {
        $reply = ConversationFlow::repeatGreetingReply();

        $this->assertStringContainsString('WestScience Press', $reply);
        $this->assertStringContainsString('Eastasouth Institute', $reply);
        $this->assertStringContainsString('Sanskara Journals', $reply);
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
        $this->assertStringContainsString('Eastasouth Institute', $reply);
        $this->assertStringContainsString('Sanskara Journals', $reply);
        $this->assertStringContainsString('WestScience Press', $reply);
        $this->assertNull(ConversationFlow::promptReply('kak'));
        $this->assertStringContainsString('Silakan tanya soal jurnal', ConversationFlow::promptReply('kak mau tanya dong') ?? '');
        $this->assertStringContainsString('Silakan tanya soal jurnal', ConversationFlow::promptReply('saya mau nanya sesuatu') ?? '');

        $this->assertNull(ConversationFlow::promptReply('mau tanya cara submit artikel'));
    }

    public function test_bare_kak_gets_the_standard_greeting_before_a_prompt(): void
    {
        $this->assertTrue(ConversationFlow::isGreeting('kak'));
        $parts = ConversationFlow::greetingReplyParts('kak', null);

        $this->assertCount(2, $parts);
        $this->assertStringContainsString('Hi Researcher!', $parts[0]);
        $this->assertStringContainsString('Eastasouth Institute', $parts[1]);
        $this->assertStringContainsString('WestScience Press', $parts[1]);
        $this->assertNull(ConversationFlow::promptReply('kak', null));
    }

    public function test_intent_prompt_mentions_all_publishers_when_scope_is_known(): void
    {
        foreach ([InstitutionRouter::EAST_SANSKARA, InstitutionRouter::WESTSCIENCE] as $scope) {
            $reply = ConversationFlow::promptReply('mau tanya', $scope) ?? '';

            $this->assertStringContainsString('Eastasouth Institute', $reply);
            $this->assertStringContainsString('Sanskara Journals', $reply);
            $this->assertStringContainsString('WestScience Press', $reply);
        }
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
