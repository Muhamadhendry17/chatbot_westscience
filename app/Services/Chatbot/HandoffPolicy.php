<?php

namespace App\Services\Chatbot;

use App\Models\Conversation;

final class HandoffPolicy
{
    private const CATEGORIES = [
        'biaya_pembayaran',
        'konfirmasi_bayar',
        'status_submission',
        'tawar_apc',
        'alih_ke_editor',
    ];

    public function reason(string $message): ?string
    {
        $text = TextNormalizer::normalize($message);

        if (preg_match('/\b(?:invoice|tagihan|rekening|transfer|bukti transfer|sudah bayar|sudah transfer|sudah dibayar|lunas|bayar)\b/u', $text)
            || preg_match('/\b(?:kapan|berapa|bagaimana|gimana|cara|biaya|nominal|tarif|harga|dilakukan|dibayar)\b.{0,40}\b(?:pembayaran|tagihan|invoice|rekening|transfer)\b/u', $text)
            || preg_match('/\b(?:pembayaran|tagihan|invoice|rekening|transfer)\b.{0,40}\b(?:kapan|dilakukan|dibayar|biaya|nominal|apc|lunas)\b/u', $text)) {
            return 'pembayaran';
        }

        if (preg_match('/\b(?:status naskah|cek status|status submission|progress naskah|sudah sampai mana|belum ada kabar|follow up|tindak lanjut)\b/u', $text)) {
            return 'status naskah';
        }

        if (preg_match('/\b(?:diskon|potongan|nego|promo)\b/u', $text)) {
            return 'diskon';
        }

        return null;
    }

    public function needsHandoff(?string $category): bool
    {
        return in_array((string) $category, self::CATEGORIES, true);
    }

    public function reasonForCategory(?string $category): string
    {
        return match ((string) $category) {
            'status_submission' => 'status naskah',
            'tawar_apc' => 'diskon',
            'biaya_pembayaran', 'konfirmasi_bayar' => 'pembayaran',
            default => 'permintaan ini',
        };
    }

    public function alreadyHandedOff(Conversation $conversation): bool
    {
        return $conversation->handoff_at !== null
            && $conversation->handoff_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES));
    }

    public function confirmsPayment(string $message): bool
    {
        $text = TextNormalizer::normalize($message);

        return (bool) preg_match('/\b(?:sudah|udah|telah|baru)\b.{0,25}\b(?:transfer|bayar|dibayar|setor|membayar)\b/u', $text)
            || (bool) preg_match('/\b(?:bukti transfer|bukti bayar|bukti pembayaran|kuitansi|resi transfer)\b/u', $text)
            || (bool) preg_match('/\b(?:sudah lunas|lunas)\b/u', $text);
    }

    public function reply(string $reason): string
    {
        if ($reason === 'konfirmasi pembayaran') {
            return 'Oke kak, aku catat ya kalau transfernya sudah dilakukan. Aku teruskan ke tim untuk dicek dulu. Kalau ada bukti transfer, boleh dikirim ke sini.';
        }

        return "Oke kak, untuk {$reason} saya konfirmasikan ke tim dulu ya. Mohon ditunggu.";
    }
}
