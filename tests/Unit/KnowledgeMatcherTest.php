<?php

namespace Tests\Unit;

use App\Services\Chatbot\KnowledgeMatcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class KnowledgeMatcherTest extends TestCase
{
    private function entries(): array
    {
        $kb = fn ($id, $title, $question, $keywords = null) => (object) compact('id', 'title', 'question', 'keywords');

        return [
            $kb(1, 'Cara Submit Artikel', 'Bagaimana cara submit artikel?', 'cara kirim naskah, mau submit artikel, upload naskah'),
            $kb(2, 'Biaya Publikasi', 'Berapa biaya publikasi artikel?', 'APC, tarif, harga terbit'),
            $kb(3, 'Waktu Review', 'Berapa lama proses review?', 'lama review, kapan hasil review'),
            $kb(4, 'Format Penulisan', 'Bagaimana format penulisan naskah?', 'template, panduan penulis'),
        ];
    }

    public static function messages(): array
    {
        return [
            'pertanyaan persis' => ['Bagaimana cara submit artikel?', 1],
            'variasi dari kata kunci' => ['cara kirim naskah', 1],
            'dengan sapaan' => ['Mau submit artikel dong kak', 1],
            'singkatan chat' => ['gmn cara ngirim naskah ke jurnal?', 1],
            'topik lain' => ['Halo min, berapa biaya publikasinya?', 2],
            'singkatan brp' => ['brp tarif terbit', 2],
            'review' => ['kapan hasil review keluar', 3],
            'sapaan saja' => ['halo', null],
            'di luar knowledge base' => ['siapa presiden indonesia', null],
            'satu kata umum' => ['artikel', null],
        ];
    }

    #[DataProvider('messages')]
    public function test_finds_the_right_entry(string $message, ?int $expectedId): void
    {
        $result = (new KnowledgeMatcher)->find($message, $this->entries());

        $this->assertSame($expectedId, $result?->entry->id);
    }

    public function test_no_entries_means_no_answer(): void
    {
        $this->assertNull((new KnowledgeMatcher)->find('cara kirim naskah', []));
    }

    public function test_decide_reports_ambiguous_price_matches(): void
    {
        $entries = [
            (object) [
                'id' => 1,
                'journal_code' => 'ALL',
                'category' => 'apc',
                'title' => 'Biaya JAKWS',
                'question' => 'Berapa biaya publikasi jurnal JAKWS?',
                'keywords' => 'biaya',
            ],
            (object) [
                'id' => 2,
                'journal_code' => 'ALL',
                'category' => 'apc',
                'title' => 'Biaya JEKWS',
                'question' => 'Berapa biaya publikasi jurnal JEKWS?',
                'keywords' => 'biaya',
            ],
        ];

        $decision = (new KnowledgeMatcher)->decide(
            (new KnowledgeMatcher)->rank('berapa biaya publikasi?', $entries),
        );

        $this->assertNull($decision->entry);
        $this->assertTrue($decision->ambiguous);
        $this->assertNotNull($decision->runnerUp);
    }

    public function test_journal_code_alone_does_not_match_arbitrary_questions(): void
    {
        $entries = [
            (object) [
                'id' => 1,
                'journal_code' => 'EJINCS',
                'title' => 'Apa itu jurnal EJINCS?',
                'question' => 'Apa itu jurnal EJINCS?',
                'keywords' => 'EJINCS, pengabdian kepada masyarakat',
            ],
            (object) [
                'id' => 2,
                'journal_code' => 'EJINCS',
                'title' => 'Berapa biaya publikasi EJINCS?',
                'question' => 'Berapa biaya publikasi atau APC jurnal EJINCS?',
                'keywords' => 'EJINCS, biaya publikasi',
            ],
        ];

        $this->assertNull((new KnowledgeMatcher)->find('berapa harga seblak EJINCS', $entries));

        $this->assertSame(
            2,
            (new KnowledgeMatcher)->find('berapa biaya publikasi EJINCS', $entries)?->entry->id,
        );
    }
}
