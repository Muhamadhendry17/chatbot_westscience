<?php

namespace Tests\Eval\Support;

use App\Services\WhatsApp\IncomingMessage;
use App\Services\WhatsApp\WhatsAppGateway;

/**
 * Gateway palsu: tidak ada HTTP dan tidak ada indikator mengetik.
 */
final class EvalFakeGateway implements WhatsAppGateway
{
    public function name(): string
    {
        return 'fake';
    }

    public function parseWebhook(array $payload): ?IncomingMessage
    {
        return null;
    }

    public function sendText(string $to, string $text): ?string
    {
        return 'fake-id';
    }

    public function status(): array
    {
        return [];
    }
}
