<?php

namespace App\Services\Chatbot;

final class FallbackOptions
{
    private const OPTIONS = [
        1 => 'daftar_jurnal',
        2 => 'submission',
        3 => 'apc',
        4 => 'lama_review',
        5 => 'template',
        6 => 'pilih_jurnal',
        7 => 'kontak',
    ];

    private const CATEGORIES = [
        2 => ['submission'],
        3 => ['apc', 'biaya_submission', 'biaya_pembayaran', 'biaya_internasional'],
        4 => ['lama_review'],
        5 => ['template', 'pedoman', 'format_naskah'],
        7 => ['kontak', 'editorial'],
    ];

    private const QUERIES = [
        1 => 'daftar jurnal',
        2 => 'cara submit artikel',
        3 => 'biaya publikasi apc',
        4 => 'lama review proses terbit',
        5 => 'link template pedoman penulis',
        6 => 'bingung milih jurnal yang cocok',
        7 => 'kontak redaksi',
    ];

    private const ORDINALS = [
        'pertama' => 1,
        'kedua' => 2,
        'ketiga' => 3,
        'keempat' => 4,
        'kelima' => 5,
        'keenam' => 6,
        'ketujuh' => 7,
        'satu' => 1,
        'dua' => 2,
        'tiga' => 3,
        'empat' => 4,
        'lima' => 5,
        'enam' => 6,
        'tujuh' => 7,
    ];

    private const FILLERS = '(?:aja|saja|ya|kak|min|nih|dong|deh|itu|sih)';

    public function select(string $message): ?int
    {
        $text = $this->normalize($message);

        if ($text === '') {
            return null;
        }

        $prefix = '(?:(?:pilih(?:an)?|opsi|menu|nomor|nomer|no|angka)\s*)?';
        $order = '(?:yang\s*)?(?:ke\s*)?';
        $suffix = '(?:\s*'.self::FILLERS.')*';

        if (preg_match('/^'.$prefix.$order.'0?([1-7])'.$suffix.'$/u', $text, $match)) {
            return (int) $match[1];
        }

        $words = implode('|', array_keys(self::ORDINALS));

        if (preg_match('/^'.$prefix.$order.'('.$words.')'.$suffix.'$/u', $text, $match)) {
            return self::ORDINALS[$match[1]];
        }

        return null;
    }

    public function topic(int $option): ?string
    {
        return self::OPTIONS[$option] ?? null;
    }

    public function categories(int $option): array
    {
        return self::CATEGORIES[$option] ?? [];
    }

    public function query(int $option): string
    {
        return self::QUERIES[$option] ?? '';
    }

    private function normalize(string $message): string
    {
        $text = mb_strtolower(trim($message), 'UTF-8');

        $text = str_replace(
            ['0️⃣', '1️⃣', '2️⃣', '3️⃣', '4️⃣', '5️⃣', '6️⃣', '7️⃣', '0⃣', '1⃣', '2⃣', '3⃣', '4⃣', '5⃣', '6⃣', '7⃣'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '0', '1', '2', '3', '4', '5', '6', '7'],
            $text,
        );

        $text = preg_replace('/[^\pL\pN\s]/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }
}
