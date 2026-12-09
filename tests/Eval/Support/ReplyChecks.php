<?php

namespace Tests\Eval\Support;

/**
 * Cek deterministik untuk balasan chatbot.
 *
 * Format aturan:
 * - must: array teks yang semuanya harus ada (case-insensitive)
 * - any: array grup; tiap grup butuh minimal satu teks
 * - not: array teks yang tidak boleh ada
 * - regex: array pola yang harus cocok
 * - not_regex: array pola yang tidak boleh cocok
 */
final class ReplyChecks
{
    /**
     * @param  array<string, mixed>  $checks
     * @return array{verdict: string, score: int, reason: string}
     */
    public static function evaluate(string $reply, array $checks): array
    {
        $haystack = mb_strtolower($reply);
        $failures = [];

        foreach ($checks['must'] ?? [] as $needle) {
            if (! str_contains($haystack, mb_strtolower((string) $needle))) {
                $failures[] = 'tidak memuat "'.$needle.'"';
            }
        }

        foreach ($checks['any'] ?? [] as $group) {
            $found = false;

            foreach ((array) $group as $needle) {
                if (str_contains($haystack, mb_strtolower((string) $needle))) {
                    $found = true;
                    break;
                }
            }

            if (! $found) {
                $failures[] = 'tidak memuat salah satu dari "'.implode('", "', (array) $group).'"';
            }
        }

        foreach ($checks['not'] ?? [] as $needle) {
            if (str_contains($haystack, mb_strtolower((string) $needle))) {
                $failures[] = 'memuat larangan "'.$needle.'"';
            }
        }

        foreach ($checks['not_regex'] ?? [] as $pattern) {
            if (preg_match($pattern, $reply) === 1) {
                $failures[] = 'cocok dengan pola larangan '.$pattern;
            }
        }

        foreach ($checks['regex'] ?? [] as $pattern) {
            if (preg_match($pattern, $reply) !== 1) {
                $failures[] = 'tidak cocok dengan pola '.$pattern;
            }
        }

        if ($failures !== []) {
            return ['verdict' => 'fail', 'score' => 1, 'reason' => implode('; ', $failures)];
        }

        return ['verdict' => 'pass', 'score' => 5, 'reason' => 'Semua cek deterministik terpenuhi.'];
    }
}
