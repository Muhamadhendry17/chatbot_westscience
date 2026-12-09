<?php

namespace App\Services\Chatbot;

use App\Models\Setting;

final class CurrencyConverter
{
    public function reply(string $message): ?string
    {
        $usd = $this->usdAmount($message);

        if ($usd === null || ! $this->wantsIdr($message)) {
            return null;
        }

        $rate = $this->rate();
        $idr = $usd * $rate;

        return sprintf(
            'USD %s kira-kira Rp %s pakai kurs Rp %s/USD, kak. Kurs bisa berubah, nominalnya bisa ikut beda ya.',
            $this->formatUsd($usd),
            number_format(round($idr), 0, ',', '.'),
            number_format($rate, 0, ',', '.'),
        );
    }

    public function usdAmount(string $message): ?float
    {
        $patterns = [
            '/(?:usd|dolar|dollar|\$)\s*([0-9][0-9.,]*)/iu',
            '/([0-9][0-9.,]*)\s*(?:usd|dolar|dollar)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message, $match)) {
                return $this->parseNumber($match[1]);
            }
        }

        return null;
    }

    public function rate(): float
    {
        $rate = (float) Setting::get('usd_to_idr_rate', 18000);

        return $rate > 0 ? $rate : 18000.0;
    }

    private function wantsIdr(string $message): bool
    {
        $text = TextNormalizer::normalize($message);
        $hasUsdMarker = (bool) preg_match('/\b(?:usd|dolar|dollar)\b/u', $text) || str_contains($message, '$');

        return $hasUsdMarker
            && (bool) preg_match('/\b(?:berapa|idr|rupiah|kurs|konversi|convert|setara|jadi)\b/u', $text);
    }

    private function parseNumber(string $value): float
    {
        $value = str_replace(' ', '', $value);

        $lastComma = strrpos($value, ',');
        $lastDot = strrpos($value, '.');

        if ($lastComma !== false && $lastDot !== false) {
            if ($lastComma > $lastDot) {
                $value = str_replace('.', '', $value);
                $value = str_replace(',', '.', $value);
            } else {
                $value = str_replace(',', '', $value);
            }
        } elseif ($lastComma !== false) {
            $value = preg_match('/^\d{1,3}(,\d{3})+$/', $value)
                ? str_replace(',', '', $value)
                : str_replace(',', '.', $value);
        } elseif ($lastDot !== false && preg_match('/^\d{1,3}(\.\d{3})+$/', $value)) {
            $value = str_replace('.', '', $value);
        }

        return (float) $value;
    }

    private function formatUsd(float $usd): string
    {
        return fmod($usd, 1.0) === 0.0
            ? number_format($usd, 0, ',', '.')
            : number_format($usd, 2, ',', '.');
    }
}
