<?php

namespace App\Services\Chatbot;

final class MatchResult
{
    public function __construct(
        public readonly object $entry,
        public readonly float $score,
        public readonly string $phrase,
    ) {}
}
