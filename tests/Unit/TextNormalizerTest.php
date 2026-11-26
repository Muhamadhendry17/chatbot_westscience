<?php

namespace Tests\Unit;

use App\Services\Chatbot\TextNormalizer;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    public function test_expands_language_abbreviations(): void
    {
        $this->assertContains('indonesia', TextNormalizer::tokens('indo kak'));
        $this->assertContains('indonesia', TextNormalizer::tokens('b.indo'));
        $this->assertContains('inggris', TextNormalizer::tokens('b.ing'));
        $this->assertContains('inggris', TextNormalizer::tokens('english'));
        $this->assertContains('bahasa', TextNormalizer::tokens('bhs indo'));
        $this->assertContains('indonesia', TextNormalizer::tokens('bhs indo'));
    }

    public function test_keeps_issn_prefixes_as_separate_tokens(): void
    {
        $this->assertSame(['p', 'issn', 'eslhr'], TextNormalizer::tokens('p-ISSN ESLHR'));
        $this->assertSame(['e', 'issn', 'eslhr'], TextNormalizer::tokens('eISSN ESLHR'));
    }
}
