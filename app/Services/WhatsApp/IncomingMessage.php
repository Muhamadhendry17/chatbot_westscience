<?php

namespace App\Services\WhatsApp;

final class IncomingMessage
{
    public function __construct(
        public readonly string $phone,
        public readonly string $text,
        public readonly ?string $chatId = null,
        public readonly ?string $externalId = null,
        public readonly ?string $name = null,
        public readonly ?string $mediaType = null,
    ) {}
}
