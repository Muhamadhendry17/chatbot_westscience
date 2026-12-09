<?php

namespace Tests\Unit;

use App\Services\Chatbot\TypingDuration;
use PHPUnit\Framework\TestCase;

class TypingDurationTest extends TestCase
{
    public function test_short_replies_type_for_at_least_three_seconds(): void
    {
        $this->assertSame(3, TypingDuration::secondsFor('Halo'));
        $this->assertSame(3, TypingDuration::secondsFor(str_repeat('a', 90)));
    }

    public function test_duration_increases_for_longer_replies(): void
    {
        $this->assertSame(4, TypingDuration::secondsFor(str_repeat('a', 361)));
        $this->assertSame(7, TypingDuration::secondsFor(str_repeat('a', 721)));
    }

    public function test_duration_is_capped_at_ten_seconds(): void
    {
        $this->assertSame(10, TypingDuration::secondsFor(str_repeat('a', 2000)));
    }
}
