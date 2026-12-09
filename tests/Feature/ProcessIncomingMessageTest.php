<?php

namespace Tests\Feature;

use App\Jobs\ProcessIncomingMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\IncomingMessageBatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class ProcessIncomingMessageTest extends TestCase
{
    use RefreshDatabase;

    public function test_processing_errors_are_retried_and_leave_message_available_for_reprocessing(): void
    {
        $message = Conversation::create(['phone' => '6281234567890'])
            ->messages()
            ->create(['direction' => 'in', 'sender' => 'customer', 'body' => 'pertanyaan']);

        $chatbot = $this->createMock(ChatbotService::class);
        $chatbot->expects($this->exactly(3))
            ->method('handle')
            ->with($message->id)
            ->willThrowException(new RuntimeException('Transient processing failure'));

        (new ProcessIncomingMessage($message->id))->handle($chatbot, app(IncomingMessageBatcher::class));

        $message->refresh();
        $this->assertNull($message->processed_at);
        $this->assertSame('Transient processing failure', $message->error);
        $this->assertFalse($message->is_answered);
    }
}
