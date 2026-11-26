<?php

namespace App\Jobs;

use App\Services\Chatbot\ChatbotService;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessIncomingMessage
{
    use Dispatchable;

    public function __construct(public readonly int $messageId) {}

    public function handle(ChatbotService $chatbot): void
    {
        try {
            $chatbot->handle($this->messageId);
        } catch (Throwable $e) {
            Log::error('Gagal memproses pesan masuk', ['message_id' => $this->messageId, 'error' => $e->getMessage()]);
        }
    }
}
