<?php

namespace App\Services\Chatbot;

use App\Models\Message;
use Illuminate\Support\Collection;

final class IncomingMessageBatcher
{
    public function shouldDefer(Message $message): bool
    {
        $windowMs = $this->windowMs();

        if ($windowMs <= 0) {
            return false;
        }

        $deadline = microtime(true) + ($windowMs / 1000);

        do {
            $newerExists = Message::query()
                ->where('conversation_id', $message->conversation_id)
                ->where('direction', 'in')
                ->where('id', '>', $message->id)
                ->whereNull('processed_at')
                ->whereNull('error')
                ->exists();

            if ($newerExists) {
                return true;
            }

            usleep(100_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    /**
     * @return Collection<int, Message>
     */
    public function burst(Message $message): Collection
    {
        if ($this->windowMs() <= 0) {
            return collect([$message]);
        }

        return Message::query()
            ->where('conversation_id', $message->conversation_id)
            ->where('direction', 'in')
            ->where('id', '<=', $message->id)
            ->whereNull('processed_at')
            ->whereNull('error')
            ->orderBy('id')
            ->get();
    }

    private function windowMs(): int
    {
        return max(0, (int) config('chatbot.coalesce_window_ms', 2000));
    }
}
