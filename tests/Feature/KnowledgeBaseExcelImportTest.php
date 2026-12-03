<?php

namespace Tests\Feature;

use App\Livewire\KnowledgeBases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

class KnowledgeBaseExcelImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(array $rows): UploadedFile
    {
        $handle = fopen('php://temp', 'r+');

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return UploadedFile::fake()->createWithContent('knowledge-base.csv', $content);
    }

    public function test_imports_rows_without_optional_columns(): void
    {
        $file = $this->csv([
            ['question', 'answer'],
            ['Apa itu jurnal?', 'Jurnal adalah terbitan berkala.'],
        ]);

        Livewire::test(KnowledgeBases::class)
            ->set('importFile', $file)
            ->call('importExcel')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('knowledge_bases', [
            'question' => 'Apa itu jurnal?',
            'keywords' => null,
            'link' => null,
        ]);
    }

    public function test_imports_journal_metadata_columns(): void
    {
        $file = $this->csv([
            ['kode_jurnal', 'nama_jurnal', 'kategori', 'bulan_terbit', 'question', 'answer'],
            ['SMB', 'Sanskara Manajemen dan Bisnis', 'apc', 'Februari, Juni, Oktober', 'Berapa APC SMB?', 'Rp 750.000.'],
        ]);

        Livewire::test(KnowledgeBases::class)
            ->set('importFile', $file)
            ->call('importExcel')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('knowledge_bases', [
            'journal_code' => 'SMB',
            'journal_name' => 'Sanskara Manajemen dan Bisnis',
            'category' => 'apc',
            'months' => 'Februari, Juni, Oktober',
        ]);
    }
}
