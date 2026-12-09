<?php

namespace App\Services\Chatbot;

final class TypingDuration
{
    private const CHARACTERS_PER_SECOND = 120;

    private const MIN_SECONDS = 3;

    private const MAX_SECONDS = 10;

    public static function secondsFor(string $text): int
    {
        return min(
            self::MAX_SECONDS,
            max(self::MIN_SECONDS, (int) ceil(mb_strlen($text, 'UTF-8') / self::CHARACTERS_PER_SECOND)),
        );
    }
}
