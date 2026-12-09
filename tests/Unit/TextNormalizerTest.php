<?php

namespace Tests\Unit;

use App\Services\Chatbot\TextNormalizer;
use PHPUnit\Framework\TestCase;

class TextNormalizerTest extends TestCase
{
    public function test_possessive_suffix_is_removed_before_matching(): void
    {
        $this->assertSame(['apc', 'berapa'], TextNormalizer::tokens('apcnya berapa kak?'));
        $this->assertSame(['biaya', 'berapa'], TextNormalizer::tokens('biayanya berapa'));
        $this->assertSame(['harga', 'jurnal'], TextNormalizer::tokens('harga jurnalnya'));
    }

    public function test_domain_words_are_not_over_stemmed(): void
    {
        $this->assertSame(['lapor', 'keuangan', 'perusahaan'], TextNormalizer::tokens('laporan keuangan perusahaan'));
    }

    public function test_uppercase_journal_codes_keep_repeated_letters(): void
    {
        $this->assertSame('wsiss', TextNormalizer::normalize('WSISS'));
        $this->assertSame('esssh', TextNormalizer::normalize('ESSSH'));
        $this->assertSame(['wsiss'], TextNormalizer::tokens('WSISS'));
        $this->assertSame('kak', TextNormalizer::normalize('kkaa'));
    }

    public function test_intent_typos_are_repaired(): void
    {
        $this->assertSame(
            'spp jadwal terbitnya gmn',
            TextNormalizer::repairIntentTypos('spp jadwal terbityna gmn'),
        );
        $this->assertSame(
            'spp nerima review artikel ga',
            TextNormalizer::repairIntentTypos('spp nerima review atricle ga'),
        );
        $this->assertSame(
            'sak cara kirim naskahnya gmn',
            TextNormalizer::repairIntentTypos('sak cara kirim nsakahnya gmn'),
        );
        $this->assertSame(
            'esmb pedoman penulis link nya mana',
            TextNormalizer::repairIntentTypos('esmb pedoamn penulis link nya mana'),
        );
        $this->assertSame(
            'esee terima artikel jenis apa',
            TextNormalizer::repairIntentTypos('esee terima artkiel jenis apa'),
        );
    }

    public function test_intent_repair_leaves_other_words_and_journal_codes_alone(): void
    {
        $this->assertSame(
            'biasanya biaya sama',
            TextNormalizer::repairIntentTypos('biasanya biaya sama'),
        );
        $this->assertSame('WSISS ESPC', TextNormalizer::repairIntentTypos('WSISS ESPC'));
        $this->assertSame(
            'spp jadwal terbitnya gmn',
            TextNormalizer::repairIntentTypos('spp jadwal terbitnya gmn'),
        );
        $this->assertSame(
            'apakah bahaya kalau kontan',
            TextNormalizer::repairIntentTypos('apakah bahaya kalau kontan'),
        );
    }
}
