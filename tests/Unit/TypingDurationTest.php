<?php

namespace Tests\Unit;

use App\Services\Chatbot\TypingDuration;
use PHPUnit\Framework\TestCase;

class TypingDurationTest extends TestCase
{
    public function test_short_replies_type_for_at_least_one_second(): void
    {
        $this->assertSame(1, TypingDuration::secondsFor('Halo'));
        $this->assertSame(1, TypingDuration::secondsFor(str_repeat('a', 90)));
    }

    public function test_duration_increases_for_longer_replies(): void
    {
        $this->assertSame(2, TypingDuration::secondsFor(str_repeat('a', 131)));
        $this->assertSame(3, TypingDuration::secondsFor(str_repeat('a', 241)));
    }

    public function test_duration_is_capped_at_three_seconds(): void
    {
        $this->assertSame(3, TypingDuration::secondsFor(str_repeat('a', 500)));
    }
}
