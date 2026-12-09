<?php

namespace App\Livewire;

use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Services\Chatbot\AiResolver;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\ConversationFlow;
use App\Services\Chatbot\InstitutionRouter;
use App\Services\Chatbot\KnowledgeMatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\Xls as XlsReader;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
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
        $data['knowledge_scope'] = $this->editingId
            ? (KnowledgeBase::find($this->editingId)?->knowledge_scope ?: InstitutionRouter::EAST_SANSKARA)
            : InstitutionRouter::EAST_SANSKARA;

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

        $scope = app(InstitutionRouter::class)->resolveFromKnowledgeBase($this->testText);

        $flowReply = ConversationFlow::closingReply($this->testText, $scope)
            ?? ConversationFlow::greetingReply($this->testText, $scope)
            ?? ConversationFlow::promptReply($this->testText, $scope)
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

        if ($scope === null) {
            $this->testResult = [
                'found' => false,
                'title' => 'Penerbit belum jelas',
                'score' => null,
                'method' => 'Klarifikasi scope',
                'reply' => ConversationFlow::publisherChoiceReply(),
            ];

            return;
        }

        $entries = KnowledgeBase::active()
            ->where(function ($q) use ($scope) {
                $q->where('knowledge_scope', $scope)
                    ->orWhereNull('knowledge_scope');
            })
            ->get();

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
            $path = $this->importFile->getRealPath();

            $reader = match (strtolower($this->importFile->getClientOriginalExtension())) {
                'csv' => new Csv,
                'xls' => new XlsReader,
                'xlsx' => new XlsxReader,
                default => IOFactory::createReaderForFile($path),
            };

            $spreadsheet = $reader->load($path);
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
                'bulan_terbit' => 'months',
                'penerbit' => 'publisher',
                'status_verifikasi' => 'verification_status',
                'tanggal_verifikasi' => 'verified_on',
                'catatan' => 'notes',
                'institution' => 'institution',
                'lembaga' => 'institution',
                'knowledge_scope' => 'knowledge_scope',
                'kelompok_pengetahuan' => 'knowledge_scope',
                'id' => 'source_id',
            ];
            $key = $aliases[$key] ?? $key;
            $headers[$column] = $key;
        }

        $requiredHeaders = ['question', 'answer'];
        $missingHeaders = array_values(array_diff($requiredHeaders, array_values($headers)));
        if ($missingHeaders !== []) {
            $this->addError('importFile', 'Kolom wajib belum ada: '.implode(', ', $missingHeaders).'.');

            return;
        }

        $imported = 0;
        $failed = [];

        try {
            DB::transaction(function () use ($rows, $headers, &$imported, &$failed): void {
                foreach ($rows as $rowNumber => $row) {
                    $data = [];
                    foreach ($headers as $column => $key) {
                        $data[$key] = trim((string) ($row[$column] ?? ''));
                    }

                    if (trim((string) ($data['question'] ?? '')) === ''
                        && trim((string) ($data['answer'] ?? '')) === '') {
                        continue;
                    }

                    $optional = [
                        'link', 'keywords', 'source_id', 'publisher', 'verification_status',
                        'verified_on', 'notes', 'journal_code', 'journal_name', 'portal',
                        'category', 'months', 'institution', 'knowledge_scope',
                    ];

                    foreach ($optional as $field) {
                        if (array_key_exists($field, $data)) {
                            $data[$field] = trim((string) $data[$field]) ?: null;
                        }
                    }

                    $scopeValue = mb_strtolower(
                        trim((string) ($data['knowledge_scope'] ?? '').' '.(string) ($data['institution'] ?? '')),
                        'UTF-8',
                    );
                    $data['knowledge_scope'] = str_contains($scopeValue, 'west')
                        ? InstitutionRouter::WESTSCIENCE
                        : InstitutionRouter::EAST_SANSKARA;
                    unset($data['institution']);

                    if (trim((string) ($data['title'] ?? '')) === '') {
                        $candidate = in_array(strtolower((string) ($data['category'] ?? '')), ['all', 'publisher', 'portal', ''], true)
                            ? (string) ($data['journal_name'] ?? '')
                            : (string) ($data['category'] ?? '');
                        $fallback = (string) ($data['source_id'] ?? '');
                        $data['title'] = mb_substr($candidate !== '' ? $candidate : ($fallback !== '' ? $fallback : 'Knowledge Base'), 0, 150);
                    }

                    $activeValue = strtolower(trim((string) ($data['is_active'] ?? '1')));
                    $data['is_active'] = in_array($activeValue, ['1', 'ya', 'aktif', 'true', 'yes', 'on'], true);

                    $validator = Validator::make($data, [
                        'title' => ['required', 'string', 'max:150'],
                        'question' => ['required', 'string', 'max:2000'],
                        'keywords' => ['nullable', 'string', 'max:2000'],
                        'answer' => ['required', 'string', 'max:4000'],
                        'link' => ['nullable', 'url', 'max:500'],
                        'is_active' => ['boolean'],
                        'source_id' => ['nullable', 'string', 'max:30'],
                        'publisher' => ['nullable', 'string', 'max:120'],
                        'verification_status' => ['nullable', 'string', 'max:40'],
                        'verified_on' => ['nullable', 'date'],
                        'notes' => ['nullable', 'string'],
                        'journal_code' => ['nullable', 'string', 'max:20'],
                        'journal_name' => ['nullable', 'string', 'max:200'],
                        'portal' => ['nullable', 'string', 'max:100'],
                        'category' => ['nullable', 'string', 'max:50'],
                        'months' => ['nullable', 'string', 'max:120'],
                        'knowledge_scope' => ['required', 'string', 'in:east_sanskara,westscience'],
                    ]);

                    if ($validator->fails()) {
                        $failed[] = ['row' => $rowNumber, 'errors' => $validator->errors()->all()];

                        continue;
                    }

                    $validated = $validator->validated();
                    $key = ! empty($validated['source_id'])
                        ? ['source_id' => $validated['source_id']]
                        : ['title' => $validated['title'], 'question' => $validated['question']];

                    KnowledgeBase::updateOrCreate($key, $validated);
                    $imported++;
                }
            });
        } catch (\Throwable $e) {
            report($e);
            $this->addError('importFile', 'Impor gagal diproses. Tidak ada data yang disimpan.');

            return;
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
            'knowledge_scope',
        ]], null, 'A1');
        $sheet->fromArray([[
            'Cara Submit Artikel',
            'Bagaimana cara submit artikel?',
            'cara kirim naskah, mau submit artikel',
            'Untuk mengirim artikel, lakukan submission melalui website jurnal.',
            'https://example.com/submit',
            'aktif',
            'east_sanskara',
        ]], null, 'A2');

        foreach (range('A', 'G') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
        $sheet->getStyle('A1:G1')->getFont()->setBold(true);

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
