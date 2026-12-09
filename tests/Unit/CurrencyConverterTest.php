<?php

namespace Tests\Unit;

use App\Models\Setting;
use App\Services\Chatbot\CurrencyConverter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CurrencyConverterTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_converts_usd_questions_to_idr(): void
    {
        Setting::set('usd_to_idr_rate', '18000');

        $reply = app(CurrencyConverter::class)->reply('usd 30 itu berapa kak?');

        $this->assertNotNull($reply);
        $this->assertStringContainsString('USD 30', $reply);
        $this->assertStringContainsString('Rp 540.000', $reply);
        $this->assertStringContainsString('kurs', $reply);
    }

    public function test_it_handles_dollar_wording_and_a_custom_rate(): void
    {
        Setting::set('usd_to_idr_rate', '17500');

        $reply = app(CurrencyConverter::class)->reply('30 dollar berapa rupiah?');

        $this->assertNotNull($reply);
        $this->assertStringContainsString('Rp 525.000', $reply);
    }

    public function test_it_ignores_normal_price_questions(): void
    {
        $this->assertNull(app(CurrencyConverter::class)->reply('berapa biaya publikasi JAKWS?'));
    }
}
