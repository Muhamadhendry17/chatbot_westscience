<?php

namespace App\Livewire;

use App\Models\Conversation;
use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Services\Chatbot\AiResolver;
use App\Services\Chatbot\ChatbotService;
use App\Services\Chatbot\ConversationFlow;
use App\Services\Chatbot\InstitutionRouter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Percakapan')]
class Conversations extends Component
{
    #[Url(as: 'c')]
    public ?int $selectedId = null;

    #[Url(as: 'q')]
    public string $search = '';

    public string $reply = '';

    public ?string $suggestion = null;

    public function select(int $id): void
    {
        $this->selectedId = $id;
        $this->reply = '';
        $this->suggestion = null;
        $this->resetValidation();
    }

    public function suggestReply(AiResolver $ai): void
    {
        $this->resetValidation();
        $this->suggestion = null;

        if (! $ai->enabled()) {
            $this->addError('reply', 'Aktifkan AI dan isi API key terlebih dahulu di Pengaturan.');

            return;
        }

        $conversation = Conversation::findOrFail($this->selectedId);
        $latestIncoming = $conversation->messages()
            ->where('direction', 'in')
            ->latest('id')
            ->first();

        if (! $latestIncoming) {
            $this->addError('reply', 'Belum ada pertanyaan pelanggan untuk dibuatkan saran.');

            return;
        }

        $scope = app(InstitutionRouter::class)->resolveFromKnowledgeBase(
            (string) $latestIncoming->body,
            $conversation->knowledge_scope_confirmed ? $conversation->knowledge_scope : null,
        );

        if ($scope === null) {
            $this->addError('reply', ConversationFlow::publisherChoiceReply());

            return;
        }

        $entries = KnowledgeBase::active()
            ->where(function ($q) use ($scope) {
                $q->where('knowledge_scope', $scope)->orWhereNull('knowledge_scope');
            })
            ->get();

        $answer = $ai->suggestAnswer((string) $latestIncoming->body, $entries);

        if (! $answer) {
            $this->addError('reply', 'AI tidak menemukan saran yang cukup didukung oleh Knowledge Base.');

            return;
        }

        $this->suggestion = $answer;
    }

    public function useSuggestion(): void
    {
        if ($this->suggestion !== null) {
            $this->reply = $this->suggestion;
        }
    }

    public function sendSuggestion(ChatbotService $chatbot): void
    {
        if ($this->suggestion === null) {
            return;
        }

        $conversation = Conversation::findOrFail($this->selectedId);
        $message = $chatbot->deliver($conversation, $this->suggestion, 'admin');

        if ((int) Setting::get('takeover_minutes', 60) > 0) {
            $conversation->pauseBot();
        }

        $this->suggestion = null;
        $this->reply = '';

        if ($message->status === 'failed') {
            $this->addError('reply', 'Saran gagal dikirim: '.$message->error);
        }
    }

    public function retryFailedMessage(int $id, ChatbotService $chatbot): void
    {
        $conversation = Conversation::findOrFail($this->selectedId);
        $message = $conversation->messages()
            ->whereKey($id)
            ->where('direction', 'out')
            ->where('sender', 'bot')
            ->where('status', 'failed')
            ->firstOrFail();

        $message = $chatbot->retryFailedMessage($message);

        if ($message->status === 'failed') {
            $this->addError('reply', 'Pesan gagal dikirim ulang: '.$message->error);

            return;
        }

        session()->flash('retry-status', 'Pesan berhasil dikirim ulang.');
    }

    public function back(): void
    {
        $this->selectedId = null;
    }

    public function send(ChatbotService $chatbot): void
    {
        $this->validate(['reply' => ['required', 'string', 'max:4000']], [], ['reply' => 'balasan']);

        $conversation = Conversation::findOrFail($this->selectedId);
        $message = $chatbot->deliver($conversation, trim($this->reply), 'admin');

        if ((int) Setting::get('takeover_minutes', 60) > 0) {
            $conversation->pauseBot();
        }

        $this->reply = '';

        if ($message->status === 'failed') {
            $this->addError('reply', 'Pesan gagal terkirim: '.$message->error);
        }
    }

    public function togglePause(): void
    {
        $conversation = Conversation::findOrFail($this->selectedId);
        $conversation->isBotPaused() ? $conversation->resumeBot() : $conversation->pauseBot();
    }

    public function render()
    {
        $conversations = Conversation::query()
            ->with('latestMessage')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('phone', 'like', '%'.$this->search.'%')
                ->orWhere('name', 'like', '%'.$this->search.'%')))
            ->orderByDesc('last_message_at')
            ->limit(100)
            ->get();

        $selected = $this->selectedId ? Conversation::find($this->selectedId) : null;

        $messages = $selected
            ? $selected->messages()->with('knowledgeBase:id,title')->latest('id')->limit(200)->get()->reverse()->values()
            : collect();

        return view('livewire.conversations', compact('conversations', 'selected', 'messages'));
    }
}
