<?php

namespace App\Services\WhatsApp;

interface TypingIndicator
{
    public function setTyping(string $to, bool $typing): void;
}
