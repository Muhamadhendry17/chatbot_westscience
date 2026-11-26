<?php

namespace Tests\Unit;

use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Services\Chatbot\ConversationContext;
use PHPUnit\Framework\TestCase;

class ConversationContextTest extends TestCase
{
    private function message(int $id, string $direction, string $body, ?KnowledgeBase $entry = null): Message
    {
        $message = new Message(['direction' => $direction, 'body' => $body]);
        $message->id = $id;

        if ($entry !== null) {
            $message->setRelation('knowledgeBase', $entry);
        }

        return $message;
    }

    public function test_uses_journal_from_previous_knowledge_base_answer(): void
    {
        $entry = new KnowledgeBase([
            'journal_code' => 'ESLHR',
            'journal_name' => 'The Easta Journal Law and Human Rights',
        ]);

        $history = [
            $this->message(2, 'in', 'berapa biaya publikasi jurnal ESLHR?'),
            $this->message(3, 'out', 'Biaya publikasi ESLHR Rp 500.000.', $entry),
        ];

        $this->assertSame('ESLHR', (new ConversationContext)->recentJournalCode($history, collect([$entry])));
    }

    public function test_falls_back_to_journal_name_in_previous_user_message(): void
    {
        $journals = collect([
            new KnowledgeBase(['journal_code' => 'ESMB', 'journal_name' => 'The Eastasouth Management and Business']),
        ]);

        $history = [
            $this->message(2, 'in', 'saya mau tanya tentang The Eastasouth Management and Business'),
            $this->message(3, 'out', 'Silakan, Kak.'),
        ];

        $this->assertSame('ESMB', (new ConversationContext)->recentJournalCode($history, $journals));
    }

    public function test_returns_null_without_previous_journal(): void
    {
        $history = [$this->message(2, 'in', 'halo')];

        $this->assertNull((new ConversationContext)->recentJournalCode($history, collect()));
    }
}
