<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\IncomingMessageBatcher;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessIncomingMessage
{
    use Dispatchable;

    public function __construct(public readonly int $messageId) {}

    public function handle(ChatbotService $chatbot, IncomingMessageBatcher $batcher): void
    {
        $message = Message::find($this->messageId);

        if ($message === null || $message->direction !== 'in' || $message->processed_at !== null) {
            return;
        }

        if ($batcher->shouldDefer($message)) {
            return;
        }

        foreach ($batcher->burst($message) as $queued) {
            $this->process($chatbot, $queued->id);
        }
    }

    private function process(ChatbotService $chatbot, int $messageId): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $chatbot->handle($messageId);
                Message::whereKey($messageId)->update(['error' => null]);

                return;
            } catch (Throwable $e) {
                Message::whereKey($messageId)->update([
                    'processed_at' => null,
                    'error' => mb_substr($e->getMessage(), 0, 65535),
                ]);

                if ($attempt < 3) {
                    usleep(250_000 * $attempt);
                }
            }
        }

        Message::whereKey($messageId)->update(['is_answered' => false]);
        Log::error('Gagal memproses pesan masuk setelah tiga percobaan', ['message_id' => $messageId]);
    }
}
