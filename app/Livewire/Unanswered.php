<?php

namespace App\Livewire;

use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Services\Chatbot\AiResolver;
use App\Services\Chatbot\ConversationFlow;
use App\Services\Chatbot\InstitutionRouter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Pertanyaan Tidak Terjawab')]
class Unanswered extends Component
{
    public bool $showResolved = false;

    public array $suggestions = [];

    public array $suggestionErrors = [];

    public function resolve(int $id): void
    {
        $message = Message::with('conversation')
            ->where('direction', 'in')
            ->whereKey($id)
            ->first();
        $body = $message?->body;

        if ($body !== null) {
            Message::where('direction', 'in')->where('is_answered', false)->whereNull('resolved_at')
                ->where('body', $body)->update(['resolved_at' => now()]);
        }
    }

    public function addToKnowledgeBase(int $id)
    {
        $body = Message::where('direction', 'in')->whereKey($id)->value('body');

        return $body === null ? null : $this->redirect(route('knowledge-bases', ['new' => $body]));
    }

    public function suggestAnswer(int $id, AiResolver $ai): void
    {
        $message = Message::with('conversation')
            ->where('direction', 'in')
            ->whereKey($id)
            ->first();
        $body = $message?->body;
        unset($this->suggestions[$id], $this->suggestionErrors[$id]);

        if ($body === null) {
            return;
        }

        if (! $ai->enabled()) {
            $this->suggestionErrors[$id] = 'AI belum aktif atau API key belum diisi.';

            return;
        }

        $scope = app(InstitutionRouter::class)->resolveFromKnowledgeBase(
            (string) $body,
            $message->conversation->knowledge_scope_confirmed
                ? $message->conversation->knowledge_scope
                : null,
        );

        if ($scope === null) {
            $this->suggestionErrors[$id] = ConversationFlow::publisherChoiceReply();

            return;
        }

        $entries = KnowledgeBase::active()
            ->where(function ($q) use ($scope) {
                $q->where('knowledge_scope', $scope)->orWhereNull('knowledge_scope');
            })
            ->get();

        $answer = $ai->suggestAnswer((string) $body, $entries);
        if (! $answer) {
            $this->suggestionErrors[$id] = 'Tidak ada jawaban yang cukup didukung oleh Knowledge Base.';

            return;
        }

        $this->suggestions[$id] = $answer;
    }

    public function render()
    {
        $items = Message::query()
            ->selectRaw('MIN(id) as first_id, body, COUNT(*) as total, MAX(created_at) as last_at')
            ->where('direction', 'in')
            ->where('is_answered', false)
            ->when(! $this->showResolved, fn ($q) => $q->whereNull('resolved_at'))
            ->groupBy('body')
            ->orderByDesc('last_at')
            ->limit(100)
            ->get();

        return view('livewire.unanswered', ['items' => $items]);
    }
}
