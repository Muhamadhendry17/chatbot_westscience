<?php

namespace App\Services\Chatbot;

use App\Models\KnowledgeBase;
use App\Models\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

final class ConversationContext
{
    public const TTL_MINUTES = 30;

    public function recentJournalCode(iterable $history, Collection $journals): ?string
    {
        $messages = $this->withinTtl($history)->sortByDesc('id');

        foreach ($messages as $message) {
            $entry = $message->relationLoaded('knowledgeBase') ? $message->getRelation('knowledgeBase') : null;

            if ($entry && $entry->journal_code && $entry->journal_code !== 'ALL') {
                return $entry->journal_code;
            }
        }

        foreach ($messages as $message) {
            $text = TextNormalizer::normalize((string) $message->body);
            $tokens = TextNormalizer::tokens((string) $message->body);
            $matches = [];

            foreach ($journals as $journal) {
                $code = TextNormalizer::normalize((string) $journal->journal_code);
                $name = TextNormalizer::normalize((string) $journal->journal_name);

                if (in_array($code, $tokens, true) || ($name !== '' && str_contains($text, $name))) {
                    $matches[] = $journal->journal_code;
                }
            }

            if ($message->direction === 'in' && $matches !== []) {
                return $matches[0];
            }

            // A bot message that mentions exactly one journal is a safe context
            // for short replies such as "indo kak" after a recommendation.
            if ($message->direction !== 'in' && count($matches) === 1) {
                return $matches[0];
            }
        }

        return null;
    }

    public function lastEntry(iterable $history): ?KnowledgeBase
    {
        foreach ($this->withinTtl($history)->sortByDesc('id') as $message) {
            $entry = $message->relationLoaded('knowledgeBase') ? $message->getRelation('knowledgeBase') : null;

            if ($entry) {
                return $entry;
            }
        }

        return null;
    }

    public function lastIntent(iterable $history): ?string
    {
        $entry = $this->lastEntry($history);

        return $entry?->category;
    }

    /**
     * Detect whether the latest bot reply offered, or just summarised, the
     * complete journal directory. A short "coba sebutkan" afterwards should
     * expand that answer instead of falling back to a generic reply.
     */
    public function lastBotOfferedJournalList(iterable $history): bool
    {
        $lastOutbound = $this->withinTtl($history)
            ->sortByDesc('id')
            ->first(fn (Message $message): bool => $message->direction !== 'in');

        if ($lastOutbound === null) {
            return false;
        }

        $entry = $lastOutbound->relationLoaded('knowledgeBase')
            ? $lastOutbound->getRelation('knowledgeBase')
            : null;

        $text = TextNormalizer::normalize((string) $lastOutbound->body);

        if ($entry !== null && $entry->category === 'perbedaan_portal') {
            return true;
        }

        if ($text === '') {
            return false;
        }

        if ($entry !== null && $entry->category === 'daftar_jurnal'
            && preg_match('/\b(?:17|tujuh\s+belas)\s+jurnal\b/u', $text)) {
            return true;
        }

        return (bool) preg_match('/\b(?:mau|boleh|ingin|perlu)\b[^.]{0,60}\b(?:sebutkan|kirimkan|tampilkan)\b/u', $text)
            || (bool) preg_match('/\b(?:sebutkan|kirimkan|tampilkan)\b[^.]{0,60}\b(?:daftar|list|nama)\b/u', $text)
            || (bool) preg_match('/\b(?:daftar|list)\s+jurnal\w*\b/u', $text)
            || (bool) preg_match('/\b(?:17|tujuh\s+belas)\s+jurnal\b/u', $text);
    }

    public function isFresh(mixed $message): bool
    {
        if (! $message->created_at) {
            return true;
        }

        return Carbon::parse($message->created_at)->gte(Carbon::now()->subMinutes(self::TTL_MINUTES));
    }

    private function withinTtl(iterable $history): Collection
    {
        return collect($history)->filter(fn ($message): bool => $this->isFresh($message))->values();
    }
}
