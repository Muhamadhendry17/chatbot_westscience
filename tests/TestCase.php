<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'chatbot.coalesce_window_ms' => 0,
            'chatbot.typing_delay' => false,
        ]);
    }
}
