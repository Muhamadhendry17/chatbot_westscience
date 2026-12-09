<?php

namespace App\Services\Chatbot;

use App\Models\KnowledgeBase;
use Illuminate\Support\Collection;

final class InstitutionRouter
{
    public const EAST_SANSKARA = 'east_sanskara';

    public const WESTSCIENCE = 'westscience';

    public const PUBLISHER_EASTASOUTH = 'eastasouth';

    public const PUBLISHER_SANSKARA = 'sanskara';

    public const PUBLISHER_WESTSCIENCE = 'westscience';

    public function detect(string $message, ?string $currentScope = null, ?Collection $journals = null): string
    {
        return $this->resolve($message, $currentScope, $journals) ?? self::EAST_SANSKARA;
    }

    public function resolve(string $message, ?string $currentScope = null, ?Collection $journals = null): ?string
    {
        if ($matchedScope = $this->match($message, $journals)) {
            return $matchedScope;
        }

        if (in_array($currentScope, [self::EAST_SANSKARA, self::WESTSCIENCE], true)) {
            return $currentScope;
        }

        return $journals === null ? null : $this->soleScope($journals);
    }

    public function match(string $message, ?Collection $journals = null): ?string
    {
        $text = TextNormalizer::normalize($message);
        $mentionsWest = (bool) preg_match('/\b(?:west science|westscience|west\s*science)\b/u', $text);
        $mentionsEast = (bool) preg_match('/\b(?:eastasouth|east\s*south|sanskara)\b/u', $text);

        if ($mentionsWest && $mentionsEast) {
            return null;
        }

        if ($mentionsWest) {
            return self::WESTSCIENCE;
        }

        if ($mentionsEast) {
            return self::EAST_SANSKARA;
        }

        return $this->journalScope($text, $journals ?? collect());
    }

    public function mentionsMultipleScopes(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\b(?:west science|westscience|west\s*science)\b/u', $text)
            && (bool) preg_match('/\b(?:eastasouth|east\s*south|sanskara)\b/u', $text);
    }

    public function isScopeOnlyReference(string $message): bool
    {
        $text = TextNormalizer::normalize($message);
        $text = preg_replace('/^(?:(?:kalo|kalau|soal|tentang|untuk)\s+)+/u', '', $text) ?? $text;
        $text = preg_replace('/(?:\s+(?:kak(?:ak)?|min|ya|dong|nih|deh|sih))+$/u', '', $text) ?? $text;

        return in_array($text, [
            'west science', 'westscience', 'west science press', 'westscience press',
            'eastasouth', 'eastasouth institute', 'sanskara', 'east south',
            'eastasouth institute and sanskara', 'eastasouth institute dan sanskara',
        ], true);
    }

    public function scopeSelection(string $message): ?string
    {
        $text = TextNormalizer::normalize($message);
        $text = preg_replace('/^(?:(?:kalo|kalau|soal|tentang|untuk|yang|penerbit|jurnal)\s+)+/u', '', $text) ?? $text;
        $text = preg_replace('/(?:\s+(?:kak(?:ak)?|min|ya|dong|nih|deh|sih|saja|aja|journals?))+$/u', '', $text) ?? $text;

        return match ($text) {
            'west science', 'westscience', 'west science press', 'westscience press',
            'west science pres', 'westscience pres' => self::WESTSCIENCE,
            'eastasouth', 'eastasouth institute', 'sanskara', 'sanskara journal', 'sanskara journals', 'east south',
            'eastasouth institute and sanskara', 'eastasouth institute dan sanskara' => self::EAST_SANSKARA,
            default => null,
        };
    }

    /**
     * @return array<int, string>|null
     */
    public function publisherSelection(string $message): ?array
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/^(?:ketiganya|semuanya|semua(?:nya)?|semua\s+(?:penerbit|jurnal)|ketiga\s+(?:penerbit|jurnal)|keduanya|dua(?:nya)?(?:\s+(?:penerbit|jurnal))?)(?:\s+(?:kak(?:ak)?|min|ya|dong))?$/u', $text)) {
            return [self::EAST_SANSKARA, self::WESTSCIENCE];
        }

        if ($selection = $this->scopeSelection($message)) {
            return [$selection];
        }

        return $this->mentionsMultipleScopes($message)
            ? [self::EAST_SANSKARA, self::WESTSCIENCE]
            : null;
    }

    /**
     * @return array<int, string>|null
     */
    public function publisherBrands(string $message): ?array
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/^(?:ketiganya|semuanya|semua(?:nya)?|semua\s+(?:penerbit|jurnal)|ketiga\s+(?:penerbit|jurnal)|semua\s+3\s+penerbit)(?:\s+(?:kak(?:ak)?|min|ya|dong))?$/u', $text)) {
            return [
                self::PUBLISHER_WESTSCIENCE,
                self::PUBLISHER_EASTASOUTH,
                self::PUBLISHER_SANSKARA,
            ];
        }

        $publishers = [];

        if (preg_match('/\b(?:west science|westscience|west\s*science)\b/u', $text)) {
            $publishers[] = self::PUBLISHER_WESTSCIENCE;
        }

        if (preg_match('/\b(?:eastasouth|east\s*south)\b/u', $text)) {
            $publishers[] = self::PUBLISHER_EASTASOUTH;
        }

        if (preg_match('/\bsanskara\b/u', $text)) {
            $publishers[] = self::PUBLISHER_SANSKARA;
        }

        return $publishers === [] ? null : array_values(array_unique($publishers));
    }

    /**
     * @param  array<int, string>  $publishers
     * @return array<int, string>
     */
    public function scopesForPublishers(array $publishers): array
    {
        return collect($publishers)
            ->map(fn (string $publisher): string => $publisher === self::PUBLISHER_WESTSCIENCE
                ? self::WESTSCIENCE
                : self::EAST_SANSKARA)
            ->unique()
            ->values()
            ->all();
    }

    public function soleScope(Collection $journals): ?string
    {
        $scopes = $journals
            ->pluck('knowledge_scope')
            ->filter(fn ($scope): bool => in_array($scope, [self::EAST_SANSKARA, self::WESTSCIENCE], true))
            ->unique()
            ->values();

        return $scopes->count() === 1 ? $scopes->first() : null;
    }

    public function activeJournalMetadata(): Collection
    {
        return KnowledgeBase::active()
            ->whereNotNull('journal_code')
            ->where('journal_code', '<>', '')
            ->whereNotNull('journal_name')
            ->where('journal_name', '<>', '')
            ->select(['journal_code', 'journal_name', 'knowledge_scope'])
            ->distinct()
            ->get();
    }

    public function resolveFromKnowledgeBase(string $message, ?string $currentScope = null): ?string
    {
        return $this->resolve($message, $currentScope, $this->activeJournalMetadata());
    }

    public function detectFromKnowledgeBase(string $message, ?string $currentScope = null): string
    {
        return $this->resolveFromKnowledgeBase($message, $currentScope) ?? self::EAST_SANSKARA;
    }

    private function journalScope(string $message, Collection $journals): ?string
    {
        $matches = $journals
            ->filter(function (object $journal) use ($message): bool {
                $name = TextNormalizer::normalize((string) $journal->journal_name);
                $code = TextNormalizer::normalize((string) $journal->journal_code);
                $nameMatches = $name !== '' && str_contains($message, $name);
                $codeMatches = $code !== '' && $code !== 'all'
                    && preg_match('/(?<![\pL\pN])'.preg_quote($code, '/').'(?![\pL\pN])/u', $message);

                return $nameMatches || $codeMatches;
            })
            ->sortByDesc(fn (object $journal): int => mb_strlen(TextNormalizer::normalize((string) $journal->journal_name)))
            ->values();

        $scopes = $matches
            ->pluck('knowledge_scope')
            ->filter(fn ($scope): bool => in_array($scope, [self::EAST_SANSKARA, self::WESTSCIENCE], true))
            ->unique()
            ->values();

        return $scopes->count() === 1 ? $scopes->first() : null;
    }

    public function label(string $scope): string
    {
        return self::scopeLabel($scope);
    }

    public static function publisherListLabel(string $conjunction = 'dan'): string
    {
        return "Eastasouth Institute, Sanskara Journals, {$conjunction} WestScience Press";
    }

    public static function scopeLabel(?string $scope): string
    {
        return match ($scope) {
            self::WESTSCIENCE => 'WestScience Press',
            self::EAST_SANSKARA => 'Eastasouth Institute dan Sanskara',
            default => self::publisherListLabel(),
        };
    }

    public static function journalCodeExamples(?string $scope = null): string
    {
        return match ($scope) {
            self::WESTSCIENCE => 'WSBM, JMWS, JAKWS',
            self::EAST_SANSKARA => 'ESLHR, SMB, EJECS',
            default => 'WSBM, ESLHR, SMB',
        };
    }

    public static function mentionsAllPublishers(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return str_contains($text, 'eastasouth')
            && str_contains($text, 'sanskara')
            && (bool) preg_match('/\bwest\s*science\b/u', $text);
    }
}
