<?php

namespace Tests\Feature;

use App\Models\KnowledgeBase;
use App\Services\Chatbot\JournalDirectory;
use App\Services\Chatbot\KnowledgeBaseImporter;
use App\Services\Chatbot\KnowledgeMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeBaseImportTest extends TestCase
{
    use RefreshDatabase;

    private function entries()
    {
        $path = base_path('eastasouth_institute_chatbot_knowledge_base_v2.csv');

        $count = app(KnowledgeBaseImporter::class)->import($path);

        $this->assertSame(724, $count);
        $this->assertDatabaseCount('knowledge_bases', 724);

        return KnowledgeBase::active()->get();
    }

    public function test_human_questions_find_the_right_csv_answer(): void
    {
        $entries = $this->entries();
        $matcher = new KnowledgeMatcher;

        $cases = [
            'berapa biaya publikasi jurnal ESLHR?' => 'Rp 500.000',
            'cara submit artikel ke ESMB' => 'esmb/about/submissions',
            'apakah ESMB sudah terakreditasi SINTA?' => 'SINTA 3',
            'berapa lama proses review di ESLHR' => 'satu bulan',
            'jurnal apa saja di portal Sanskara' => 'SHH',
            'apa itu Eastasouth Institute' => 'penerbit jurnal ilmiah',
            'format file naskah ESLHR apa' => '.docx',
            'berapa e issn ESMB' => '2963-3591',
            'apakah ESLHR menerima artikel hukum pidana' => 'hukum pidana',
        ];

        foreach ($cases as $question => $expected) {
            $match = $matcher->find($question, $entries);

            $this->assertNotNull($match, "Tidak ada jawaban untuk: {$question}");
            $this->assertStringContainsString($expected, $match->entry->answer, "Jawaban kurang tepat untuk: {$question}");
        }
    }

    public function test_general_fee_question_uses_general_entry_not_guessed_journal(): void
    {
        $entries = $this->entries();

        $match = (new KnowledgeMatcher)->find('berapa biaya publikasi?', $entries);

        $this->assertNotNull($match);
        $this->assertStringContainsString('Tiap jurnal memiliki', $match->entry->answer);
        $this->assertStringNotContainsString('Rp 500.000', $match->entry->answer);
    }

    public function test_v5_csv_answers_the_general_journal_definition_question(): void
    {
        app(KnowledgeBaseImporter::class)->import(base_path('eastasouth_institute_chatbot_knowledge_base_v5.csv'));

        $entry = KnowledgeBase::active()->firstWhere('category', 'pengertian_jurnal');

        $this->assertNotNull($entry);
        $this->assertSame('Jurnal itu apa?', $entry->question);
        $this->assertStringContainsString('terbitan berkala', $entry->answer);
    }

    public function test_imports_journal_metadata_and_builds_month_directory(): void
    {
        $entries = $this->entries();

        $eslhr = KnowledgeBase::where('journal_code', 'ESLHR')->where('category', 'apc')->first();

        $this->assertNotNull($eslhr);
        $this->assertSame('Februari, Juni, Oktober', $eslhr->months);
        $this->assertSame('Eastasouth Scientific Journals', $eslhr->portal);

        $directory = new JournalDirectory;
        $journals = $directory->journals($entries);

        $this->assertCount(17, $journals);

        $reply = $directory->monthReply($journals, 'Februari');

        $this->assertStringContainsString('Februari', $reply);
        $this->assertStringContainsString('ESLHR', $reply);
        $this->assertStringNotContainsString('ESMB', $reply);
    }
}
