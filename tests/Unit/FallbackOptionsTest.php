<?php

namespace Tests\Unit;

use App\Services\Chatbot\FallbackOptions;
use PHPUnit\Framework\TestCase;

class FallbackOptionsTest extends TestCase
{
    public function test_detects_plain_numbers_and_informal_variants(): void
    {
        $options = new FallbackOptions;

        foreach (['1' => 1, '7' => 7, 'nomor 2' => 2, 'no. 3' => 3, 'pilihan 5 ya kak' => 5, 'opsi ke-4' => 4] as $message => $expected) {
            $this->assertSame($expected, $options->select((string) $message), $message);
        }

        $this->assertSame(2, $options->select('yang kedua'));
        $this->assertSame(6, $options->select('nomor keenam'));
        $this->assertSame(5, $options->select('nomor lima'));
        $this->assertSame(2, $options->select('dua'));
        $this->assertSame(4, $options->select('4️⃣'));
    }

    public function test_ignores_numbers_that_are_not_menu_replies(): void
    {
        $options = new FallbackOptions;

        foreach (['', 'saya punya 2 artikel', '10', 'cara submit artikel', '3 juta rupiah', '2 jurnal saya'] as $message) {
            $this->assertNull($options->select($message), $message);
        }
    }

    public function test_each_option_maps_to_a_topic_and_categories(): void
    {
        $options = new FallbackOptions;

        $this->assertSame('daftar_jurnal', $options->topic(1));
        $this->assertSame('submission', $options->topic(2));
        $this->assertSame('apc', $options->topic(3));
        $this->assertSame('lama_review', $options->topic(4));
        $this->assertSame('template', $options->topic(5));
        $this->assertSame('pilih_jurnal', $options->topic(6));
        $this->assertSame('kontak', $options->topic(7));
        $this->assertNull($options->topic(8));

        $this->assertContains('submission', $options->categories(2));
        $this->assertContains('apc', $options->categories(3));
        $this->assertContains('kontak', $options->categories(7));
        $this->assertSame([], $options->categories(1));
    }
}
