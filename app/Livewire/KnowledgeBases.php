<?php

namespace App\Livewire;

use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Services\Chatbot\AiResolver;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\ConversationFlow;
use App\Services\Chatbot\KnowledgeMatcher;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

#[Layout('layouts.app')]
#[Title('Knowledge Base')]
class KnowledgeBases extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public bool $showForm = false;

    public ?int $editingId = null;

    public ?int $deletingId = null;

    public string $title = '';

    public string $question = '';

    public string $keywords = '';

    public string $answer = '';

    public string $link = '';

    public bool $is_active = true;

    public ?string $sourceText = null;

    public string $testText = '';

    public ?array $testResult = null;

    public bool $showImport = false;

    public ?TemporaryUploadedFile $importFile = null;

    public ?array $importReport = null;

    public function mount(): void
    {
        if ($text = request()->query('new')) {
            $this->create();
            $this->question = mb_substr((string) $text, 0, 500);
            $this->title = mb_substr((string) $text, 0, 150);
            $this->sourceText = (string) $text;
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $kb = KnowledgeBase::findOrFail($id);
        $this->editingId = $kb->id;
        $this->title = $kb->title;
        $this->question = $kb->question;
        $this->keywords = (string) $kb->keywords;
        $this->answer = $kb->answer;
        $this->link = (string) $kb->link;
        $this->is_active = $kb->is_active;
        $this->resetValidation();
        $this->showForm = true;
    }

    public function save(): void
    {
        $data = $this->validate([
            'title' => ['required', 'string', 'max:150'],
            'question' => ['required', 'string', 'max:2000'],
            'keywords' => ['nullable', 'string', 'max:2000'],
            'answer' => ['required', 'string', 'max:4000'],
            'link' => ['nullable', 'url', 'max:500'],
            'is_active' => ['boolean'],
        ], [], [
            'title' => 'judul', 'question' => 'pertanyaan', 'keywords' => 'kata kunci',
            'answer' => 'jawaban', 'link' => 'link',
        ]);

        $data['link'] = $data['link'] ?: null;
        $data['keywords'] = $data['keywords'] ?: null;

        KnowledgeBase::updateOrCreate(['id' => $this->editingId], $data);

        if ($this->sourceText !== null) {
            Message::where('direction', 'in')->where('is_answered', false)->whereNull('resolved_at')
                ->where('body', $this->sourceText)->update(['resolved_at' => now()]);
        }

        $this->resetForm();
        session()->flash('status', 'Knowledge Base disimpan. Perubahan langsung berlaku untuk pesan berikutnya.');
    }

    public function cancel(): void
    {
        $this->resetForm();
    }

    public function toggle(int $id): void
    {
        $kb = KnowledgeBase::findOrFail($id);
        $kb->update(['is_active' => ! $kb->is_active]);
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
    }

    public function delete(): void
    {
        if ($this->deletingId) {
            KnowledgeBase::whereKey($this->deletingId)->delete();
            session()->flash('status', 'Knowledge Base dihapus.');
        }

        $this->deletingId = null;
    }

    public function test(): void
    {
        $this->testResult = null;

        if (trim($this->testText) === '') {
            return;
        }

        $entries = KnowledgeBase::active()->get();

        $flowReply = ConversationFlow::closingReply($this->testText)
            ?? ConversationFlow::greetingReply($this->testText)
            ?? ConversationFlow::promptReply($this->testText)
            ?? ConversationFlow::helpRequestReply($this->testText);

        if ($flowReply !== null) {
            $this->testResult = [
                'found' => true,
                'title' => 'Pesan otomatis',
                'score' => null,
                'method' => 'Sapaan/penutup',
                'reply' => $flowReply,
            ];

            return;
        }

        $body = ConversationFlow::stripGreeting($this->testText);
        $threshold = (float) Setting::get('match_threshold', 0.6);
        $ranked = app(KnowledgeMatcher::class)->rank($body, $entries);
        $result = app(KnowledgeMatcher::class)->pick($ranked, $threshold);

        if ($result) {
            $this->testResult = [
                'found' => true,
                'title' => $result->entry->title,
                'score' => (int) round($result->score * 100),
                'method' => 'Kecocokan teks',
                'reply' => app(ChatbotService::class)->formatAnswer($result->entry),
            ];

            return;
        }

        if ($ranked !== [] && $ranked[0]->score >= $threshold) {
            $this->testResult = [
                'found' => true,
                'title' => 'Perlu klarifikasi',
                'score' => (int) round($ranked[0]->score * 100),
                'method' => 'Beberapa topik relevan',
                'reply' => ConversationFlow::clarifyReply(),
            ];

            return;
        }

        $aiEntry = app(AiResolver::class)->resolve($body, $entries);

        $this->testResult = $aiEntry
            ? [
                'found' => true,
                'title' => $aiEntry->title,
                'score' => null,
                'method' => 'Pemilihan AI',
                'reply' => app(ChatbotService::class)->formatAnswer($aiEntry),
            ]
            : ['found' => false, 'reply' => (string) Setting::get('default_message')];
    }

    public function openImport(): void
    {
        $this->showImport = true;
        $this->importFile = null;
        $this->importReport = null;
        $this->resetValidation();
    }

    public function closeImport(): void
    {
        $this->showImport = false;
        $this->importFile = null;
        $this->importReport = null;
        $this->resetValidation();
    }

    public function importExcel(): void
    {
        $this->validate([
            'importFile' => ['required', 'file', 'extensions:xlsx,xls,csv', 'max:10240'],
        ], [], ['importFile' => 'file Excel']);

        try {
            $spreadsheet = IOFactory::load($this->importFile->getRealPath());
        } catch (\Throwable $e) {
            $this->addError('importFile', 'File Excel tidak dapat dibaca.');

            return;
        }

        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);
        $spreadsheet->disconnectWorksheets();

        if (count($rows) < 2) {
            $this->addError('importFile', 'File tidak memiliki data.');

            return;
        }

        $headers = [];
        foreach ((array) array_shift($rows) as $column => $value) {
            $key = strtolower(trim((string) $value, " \t\n\r\0\x0B\xEF\xBB\xBF"));
            $key = str_replace(['-', ' '], '_', $key);
            $aliases = [
                'judul' => 'title',
                'judul_topik' => 'title',
                'topik' => 'title',
                'pertanyaan' => 'question',
                'kata_kunci' => 'keywords',
                'variasi_pertanyaan' => 'keywords',
                'jawaban' => 'answer',
                'link_url' => 'link',
                'source_url' => 'link',
                'sumber' => 'link',
                'url' => 'link',
                'status' => 'is_active',
                'aktif' => 'is_active',
                'aktifkan' => 'is_active',
                'nama_jurnal' => 'journal_name',
                'kategori' => 'category',
                'kode_jurnal' => 'journal_code',
            ];
            $key = $aliases[$key] ?? $key;
            $headers[$column] = $key;
        }

        $availableHeaders = array_values($headers);
        $requiredHeaders = ['question', 'answer'];
        $missingHeaders = array_values(array_diff($requiredHeaders, array_values($headers)));
        if ($missingHeaders !== []) {
            $this->addError('importFile', 'Kolom wajib belum ada: '.implode(', ', $missingHeaders).'.');

            return;
        }

        $imported = 0;
        $failed = [];

        foreach ($rows as $rowNumber => $row) {
            $data = [];
            foreach ($headers as $column => $key) {
                $data[$key] = trim((string) ($row[$column] ?? ''));
            }

            if (trim((string) ($data['question'] ?? '')) === ''
                && trim((string) ($data['answer'] ?? '')) === '') {
                continue;
            }

            if (trim((string) ($data['title'] ?? '')) === '') {
                $category = trim((string) ($data['category'] ?? ''));
                $journalName = trim((string) ($data['journal_name'] ?? ''));
                $id = trim((string) ($data['id'] ?? ''));
                $candidate = in_array(strtolower($category), ['all', 'publisher', 'portal', ''], true)
                    ? $journalName
                    : $category;
                $data['title'] = mb_substr($candidate !== '' ? $candidate : ($id !== '' ? $id : 'Knowledge Base'), 0, 150);
            }

            $activeValue = strtolower(trim((string) ($data['is_active'] ?? '1')));
            $data['is_active'] = in_array($activeValue, ['1', 'ya', 'aktif', 'true', 'yes', 'on'], true);
            $data['link'] = $data['link'] ?: null;
            $data['keywords'] = $data['keywords'] ?: null;

            $validator = Validator::make($data, [
                'title' => ['required', 'string', 'max:150'],
                'question' => ['required', 'string', 'max:2000'],
                'keywords' => ['nullable', 'string', 'max:2000'],
                'answer' => ['required', 'string', 'max:4000'],
                'link' => ['nullable', 'url', 'max:500'],
                'is_active' => ['boolean'],
            ]);

            if ($validator->fails()) {
                $failed[] = ['row' => $rowNumber, 'errors' => $validator->errors()->all()];

                continue;
            }

            $validated = $validator->validated();
            KnowledgeBase::updateOrCreate([
                'title' => $validated['title'],
                'question' => $validated['question'],
            ], $validated);
            $imported++;
        }

        $this->importReport = [
            'imported' => $imported,
            'failed' => $failed,
        ];
        $this->importFile = null;

        if ($imported > 0) {
            session()->flash('status', "{$imported} data Knowledge Base berhasil diimpor.");
        }
    }

    public function downloadImportTemplate()
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([[
            'title',
            'question',
            'keywords',
            'answer',
            'link',
            'is_active',
        ]], null, 'A1');
        $sheet->fromArray([[
            'Cara Submit Artikel',
            'Bagaimana cara submit artikel?',
            'cara kirim naskah, mau submit artikel',
            'Untuk mengirim artikel, lakukan submission melalui website jurnal.',
            'https://example.com/submit',
            'aktif',
        ]], null, 'A2');

        foreach (range('A', 'F') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 'template-knowledge-base.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function resetForm(): void
    {
        $this->reset(['showForm', 'editingId', 'title', 'question', 'keywords', 'answer', 'link', 'sourceText']);
        $this->is_active = true;
        $this->resetValidation();
    }

    public function render()
    {
        $items = KnowledgeBase::query()
            ->when($this->search !== '', function ($q) {
                $like = '%'.$this->search.'%';
                $q->where(fn ($w) => $w->where('title', 'like', $like)
                    ->orWhere('question', 'like', $like)
                    ->orWhere('keywords', 'like', $like)
                    ->orWhere('answer', 'like', $like));
            })
            ->latest('updated_at')
            ->paginate(10)
            ->onEachSide(2);

        return view('livewire.knowledge-bases', ['items' => $items]);
    }
}
