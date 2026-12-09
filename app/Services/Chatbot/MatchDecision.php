<?php

namespace App\Services\Chatbot;

final class MatchDecision
{
    public function __construct(
        public readonly ?MatchResult $entry,
        public readonly bool $ambiguous,
        public readonly ?MatchResult $runnerUp = null,
    ) {}
}
