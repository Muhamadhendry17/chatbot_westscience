<?php

namespace App\Services\Chatbot;

final class KnowledgeMatcher
{
    private const AMBIGUITY_MARGIN = 0.02;

    private const MIN_PHRASE_COVERAGE = 0.6;

    private const CERTAIN = 0.9;

    public function find(string $message, iterable $entries, float $threshold = 0.6): ?MatchResult
    {
        return $this->pick($this->rank($message, $entries), $threshold);
    }

    public function pick(array $ranked, float $threshold = 0.6): ?MatchResult
    {
        return $this->decide($ranked, $threshold)->entry;
    }

    public function decide(array $ranked, float $threshold = 0.6): MatchDecision
    {
        if ($ranked === [] || $ranked[0]->score < $threshold) {
            return new MatchDecision(null, false, $ranked[1] ?? null);
        }

        $best = $ranked[0];
        $runnerUp = $ranked[1] ?? null;

        if ($best->score < self::CERTAIN && $runnerUp !== null
            && $runnerUp->score >= $threshold
            && $best->score - $runnerUp->score < self::AMBIGUITY_MARGIN) {
            if ($this->sameScope($best, $runnerUp)) {
                return new MatchDecision($best, false, $runnerUp);
            }

            return new MatchDecision(null, true, $runnerUp);
        }

        return new MatchDecision($best, false, $runnerUp);
    }

    private function sameScope(MatchResult $a, MatchResult $b): bool
    {
        $category = (string) $a->entry->category;

        if (in_array($category, [
            'apc', 'biaya_pembayaran', 'biaya_submission', 'fasttrack', 'ringkasan_apc',
        ], true)) {
            return false;
        }

        $answerA = trim((string) ($a->entry->answer ?? ''));
        $answerB = trim((string) ($b->entry->answer ?? ''));

        if ($answerA !== '' && $answerA === $answerB) {
            return true;
        }

        $codeA = (string) $a->entry->journal_code;
        $codeB = (string) $b->entry->journal_code;

        if (in_array($codeA, ['', 'ALL'], true) || in_array($codeB, ['', 'ALL'], true)) {
            return false;
        }

        return $codeA === $codeB
            && $category === (string) $b->entry->category;
    }

    public function rank(string $message, iterable $entries): array
    {
        $query = TextNormalizer::tokens($message);

        if ($query === []) {
            return [];
        }

        $results = [];

        foreach ($entries as $entry) {
            $best = null;

            foreach ($this->phrasesOf($entry) as $phrase => $weight) {
                $tokens = TextNormalizer::tokens($phrase);
                $score = round($this->phraseScore($tokens, $query) * $weight, 4);

                if ($score > 0 && ($best === null || $score > $best->score
                        || ($score === $best->score && strlen($phrase) > strlen($best->phrase)))) {
                    $best = new MatchResult($entry, $score, $phrase);
                }
            }

            if ($best !== null) {
                $results[] = $best;
            }
        }

        usort($results, fn (MatchResult $a, MatchResult $b) => $b->score <=> $a->score ?: $a->entry->id <=> $b->entry->id);

        return $results;
    }

    private function phrasesOf(object $entry): array
    {
        $phrases = [];

        foreach (TextNormalizer::phrases($entry->question ?? null) as $phrase) {
            $phrases[$phrase] = 1.0;
        }

        foreach (TextNormalizer::phrases($entry->keywords ?? null) as $phrase) {
            $phrases[$phrase] = max($phrases[$phrase] ?? 0.0, 0.95);
        }

        $title = trim((string) ($entry->title ?? ''));

        if ($title !== '') {
            $phrases[$title] = max($phrases[$title] ?? 0.0, 0.9);
        }

        $code = mb_strtolower(trim((string) ($entry->journal_code ?? '')), 'UTF-8');
        $category = trim((string) ($entry->category ?? ''));

        if ($category !== '' && $category !== 'ALL') {
            $hint = ($code !== '' && $code !== 'all' ? $code.' ' : '').str_replace('_', ' ', $category);
            $phrases[$hint] = max($phrases[$hint] ?? 0.0, 0.6);
        }

        $filtered = [];

        foreach ($phrases as $phrase => $weight) {
            $tokens = TextNormalizer::tokens($phrase);

            if (count($tokens) === 1 && $tokens[0] === $code && $code !== '' && $code !== 'all') {
                continue;
            }

            $filtered[$phrase] = $weight;
        }

        return $filtered;
    }

    private function phraseScore(array $phrase, array $query): float
    {
        if ($phrase === [] || $query === []) {
            return 0.0;
        }

        $coverPhrase = $this->coverage($phrase, $query);

        if ($coverPhrase < self::MIN_PHRASE_COVERAGE) {
            return 0.0;
        }

        return round(0.65 * $coverPhrase + 0.35 * $this->coverage($query, $phrase), 4);
    }

    private function coverage(array $from, array $in): float
    {
        $sum = 0.0;

        foreach ($from as $a) {
            $best = 0.0;

            foreach ($in as $b) {
                $best = max($best, $this->tokenSimilarity($a, $b));

                if ($best === 1.0) {
                    break;
                }
            }

            $sum += $best;
        }

        return $sum / count($from);
    }

    private function tokenSimilarity(string $a, string $b): float
    {
        if ($a === $b) {
            return 1.0;
        }

        $shortest = min(mb_strlen($a), mb_strlen($b));

        if ($shortest < 4) {
            return 0.0;
        }

        $prefix = 0;
        while ($prefix < $shortest && mb_substr($a, $prefix, 1) === mb_substr($b, $prefix, 1)) {
            $prefix++;
        }

        if ($prefix >= 5 && $prefix / $shortest >= 0.75) {
            return 0.85;
        }

        $similarity = 1 - levenshtein($a, $b) / max(strlen($a), strlen($b));

        return $similarity >= 0.8 ? round($similarity * 0.9, 4) : 0.0;
    }
}
