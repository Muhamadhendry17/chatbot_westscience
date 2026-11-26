<?php

namespace App\Services\WhatsApp;

interface WhatsAppGateway
{
    public function name(): string;

    public function parseWebhook(array $payload): ?IncomingMessage;

    public function sendText(string $to, string $text): ?string;

    public function status(): array;
}
