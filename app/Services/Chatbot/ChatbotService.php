<?php

namespace App\Services\Chatbot;

use App\Models\Conversation;
use App\Models\FallbackQuestion;
use App\Models\KnowledgeBase;
use App\Models\Message;
use App\Models\Setting;
use App\Services\WhatsApp\GatewayException;
use App\Services\WhatsApp\GatewayManager;
use App\Services\WhatsApp\TypingIndicator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class ChatbotService
{
    public function __construct(
        private readonly KnowledgeMatcher $matcher,
        private readonly AiResolver $ai,
        private readonly GatewayManager $gateways,
        private readonly JournalDirectory $directory,
        private readonly ConversationContext $context,
        private readonly FallbackOptions $options,
        private readonly InstitutionRouter $institutions,
    ) {}

    public function handle(int $messageId): void
    {
        $claimed = Message::whereKey($messageId)
            ->where('direction', 'in')
            ->whereNull('processed_at')
            ->update(['processed_at' => now()]);

        if ($claimed === 0) {
            return;
        }

        $message = Message::with('conversation')->find($messageId);

        if (! $message || ! Setting::bool('bot_enabled') || $message->conversation->isBotPaused()) {
            return;
        }

        $conversation = $message->conversation;
        $raw = (string) $message->body;
        $scope = $this->institutions->detect($raw, $conversation->knowledge_scope);

        if ($conversation->knowledge_scope !== $scope) {
            $conversation->update(['knowledge_scope' => $scope]);
        }

        if ($mediaReply = ConversationFlow::mediaReply($raw, $scope)) {
            $this->respond($message, $mediaReply);

            return;
        }

        if ($closing = ConversationFlow::closingReply($raw, $scope)) {
            $this->respond($message, $closing);

            return;
        }

        if (ConversationFlow::isGreeting($raw)) {
            if ($conversation->greeted_at !== null && $conversation->greeted_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES))) {
                $this->respond($message, ConversationFlow::repeatGreetingReply($scope));

                return;
            }

            $conversation->update(['greeted_at' => now()]);
            $this->respondInParts($message, ConversationFlow::greetingReplyParts($raw, $scope));

            return;
        }

        if ($prompt = ConversationFlow::promptReply($raw, $scope)) {
            $this->respond($message, $prompt);

            return;
        }

        if ($help = ConversationFlow::helpRequestReply($raw)) {
            if ($conversation->menu_sent_at !== null && $conversation->menu_sent_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES))) {
                $this->respond($message, ConversationFlow::repeatMenuReply());

                return;
            }

            $conversation->update(['menu_sent_at' => now()]);
            $this->respond($message, $help);

            return;
        }

        $body = ConversationFlow::stripGreeting($raw);
        $entries = KnowledgeBase::active()
            ->where(function ($query) use ($scope): void {
                $query->where('knowledge_scope', $scope)
                    ->orWhereNull('knowledge_scope');
            })
            ->get();
        $journals = $this->directory->journals($entries);
        $history = $message->conversation->messages()
            ->with('knowledgeBase')
            ->where('id', '<', $message->id)
            ->where('created_at', '>=', now()->subMinutes(ConversationContext::TTL_MINUTES))
            ->latest('id')
            ->limit(20)
            ->get();

        $pendingCode = $conversation->pending_journal_code;

        if ($pendingCode !== null) {
            $pendingIsFresh = $conversation->pending_journal_at !== null
                && $conversation->pending_journal_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES));

            if ($pendingIsFresh && ConversationFlow::isConfirmationReply($raw)) {
                $originalQuestion = $history->first(fn (Message $item): bool => $item->direction === 'in');
                $pendingTypo = (string) $conversation->pending_journal_typo;

                if ($originalQuestion === null || $pendingTypo === '') {
                    $this->clearPendingJournalConfirmation($conversation);
                    $this->respond($message, 'Maaf, Kak, konteks jurnalnya terlewat. Boleh kirim ulang pertanyaannya?');

                    return;
                }

                $raw = $this->directory->replaceJournalTypo(
                    (string) $originalQuestion->body,
                    $pendingTypo,
                    (string) $pendingCode,
                );
                $body = ConversationFlow::stripGreeting($raw);
                $this->clearPendingJournalConfirmation($conversation);
            } elseif ($pendingIsFresh && ConversationFlow::isConfirmationDenial($raw)) {
                $this->clearPendingJournalConfirmation($conversation);
                $this->respond($message, "Oke, bukan jurnal {$pendingCode}. Jurnal yang dimaksud apa ya, Kak?");

                return;
            } else {
                $this->clearPendingJournalConfirmation($conversation);
            }
        }

        $currentJournal = $this->directory->findJournal($journals, $body);
        $month = $this->directory->detectMonth($body);
        $fieldJournals = $this->directory->byField($entries, $journals, $body);
        $isDiscovery = $this->directory->isDiscoveryQuestion($body)
            || $month !== null
            || ($fieldJournals->isNotEmpty() && preg_match('/\bjurnal\b/u', mb_strtolower($body)));

        $contextEntry = $this->context->lastEntry($history);
        $contextCode = $currentJournal?->journal_code;

        if ($contextCode === null && ! $isDiscovery) {
            $contextCode = $this->context->recentJournalCode($history, $journals);
        }

        if ($this->directory->isOffTopic($body)) {
            $this->recordFallback($message, null);
            $this->respond($message, ConversationFlow::offTopicReply((string) $message->id, $scope));
            $message->update(['is_answered' => false, 'knowledge_base_id' => null]);

            return;
        }

        if ($currentJournal === null && ($journalTypo = $this->directory->findJournalTypo($journals, $body)) !== null) {
            $conversation->update([
                'pending_journal_code' => $journalTypo['journal']->journal_code,
                'pending_journal_typo' => $journalTypo['typo'],
                'pending_journal_at' => now(),
            ]);
            $this->respond($message, 'Maksud Kakak, jurnal '.$journalTypo['journal']->journal_code.'?');

            return;
        }

        $option = $this->options->select($raw);

        if ($option !== null) {
            $this->answerOption($message, $option, $entries, $journals, $history);

            return;
        }

        if ($this->isJournalDefinitionQuestion($body)) {
            $definition = $entries->firstWhere('category', 'pengertian_jurnal');

            if ($definition !== null) {
                $this->answer($message, $definition, $body);

                return;
            }
        }

        $lastOutbound = $history->first(fn (Message $item): bool => $item->direction === 'out');
        $linkRequested = LinkPolicy::isRequest($body)
            || ($lastOutbound !== null
                && LinkPolicy::offersLink((string) $lastOutbound->body)
                && LinkPolicy::isAffirmation($body));

        if ($linkRequested) {
            $linkReply = $this->linkRequestReply($entries, $journals, $body, $contextCode, $contextEntry);

            $this->respond(
                $message,
                $linkReply ?? 'Link jurnal yang mana, Kak? Sebutkan nama atau kode jurnalnya ya.',
                $linkReply !== null,
            );

            return;
        }

        if ($this->directory->isComparisonQuestion($body)) {
            $codes = $this->directory->findJournals($journals, $body)->pluck('journal_code')->all();

            if (count($codes) >= 2) {
                $this->respond($message, $this->directory->comparisonReply($entries, $journals, $codes));

                return;
            }
        }

        if ($this->directory->isPublisherQuestion($body)) {
            $publisher = $entries->first(fn (KnowledgeBase $entry): bool => $entry->category === 'publisher')
                ?? $entries->first(fn (KnowledgeBase $entry): bool => $entry->journal_code === 'ALL' && $entry->category === 'profil');

            if ($publisher !== null) {
                $this->answer($message, $publisher, $body);

                return;
            }
        }

        if ($currentJournal === null) {
            $followUp = $this->followUpReply($body, $entries, $contextEntry, $contextCode);

            if ($followUp !== null) {
                $this->respond($message, $followUp);

                return;
            }
        }

        if ($currentJournal === null && ($extreme = $this->directory->priceExtreme($body)) !== null) {
            $this->respondInParts($message, $this->directory->apcRankingReplyParts($entries, $extreme));

            return;
        }

        if ($this->directory->isPriceQuestion($body)) {
            $priceCode = $currentJournal?->journal_code;
            if ($priceCode === null && ! str_contains(TextNormalizer::normalize($body), 'jurnal')) {
                $priceCode = $contextCode;
            }

            if ($priceCode !== null) {
                $categories = preg_match('/\b(?:submit|submission|kirim|unggah)\b/u', TextNormalizer::normalize($body))
                    ? ['biaya_submission', 'apc', 'biaya_pembayaran']
                    : ['apc', 'biaya_pembayaran', 'biaya_submission'];

                $priceEntry = $this->directory->journalEntry($entries, $priceCode, $categories);

                if ($priceEntry !== null) {
                    $this->answer($message, $priceEntry, $body);

                    return;
                }
            }

            if (! $this->directory->isScheduleQuestion($body)) {
                $codes = $fieldJournals->pluck('journal_code')->all();
                $this->respondInParts($message, $this->directory->apcListReplyParts($entries, $codes));

                return;
            }
        }

        if ($this->directory->isContactQuestion($body)) {
            $contact = $currentJournal !== null
                ? $this->directory->journalEntry($entries, $currentJournal->journal_code, ['kontak', 'editorial'])
                : ($entries->first(fn (KnowledgeBase $entry): bool => $entry->category === 'kontak' && $entry->journal_code === 'ALL')
                    ?? $entries->first(fn (KnowledgeBase $entry): bool => $entry->category === 'kontak'));

            if ($contact !== null) {
                $this->answer($message, $contact, $body);

                return;
            }
        }

        $contextCode = $currentJournal?->journal_code;

        if ($contextCode === null && ! $isDiscovery) {
            $contextCode = $this->context->recentJournalCode($history, $journals);
        }

        if (($languageChoice = $this->directory->languageChoice($body)) !== null) {
            $languageCode = $currentJournal?->journal_code ?? $contextCode;

            if ($languageCode !== null && $languageCode !== 'ALL') {
                $languageEntry = $this->directory->journalEntry($entries, $languageCode, ['bahasa']);

                if ($languageEntry !== null) {
                    $this->answer($message, $languageEntry, $body);

                    return;
                }
            }

            $summary = $entries->first(fn (KnowledgeBase $entry): bool => $entry->category === 'ringkasan_bahasa'
                && trim((string) $entry->answer) !== '');

            if ($summary !== null) {
                $this->answer($message, $summary, $body);

                return;
            }
        }

        if ($this->directory->isScheduleQuestion($body)) {
            if ($currentJournal !== null) {
                $this->respond($message, $this->directory->journalScheduleReply($currentJournal));

                return;
            }

            if ($month === null) {
                if ($fieldJournals->isNotEmpty()) {
                    $this->respond($message, $this->directory->fieldReply($fieldJournals));

                    return;
                }

                $contextJournal = $contextCode !== null
                    ? $journals->firstWhere('journal_code', $contextCode)
                    : null;

                $this->respond($message, $contextJournal !== null
                    ? $this->directory->journalScheduleReply($contextJournal)
                    : $this->directory->scheduleReply($journals));

                return;
            }
        }

        if (($issnCode = $currentJournal?->journal_code ?? $contextCode) !== null
            && $issnCode !== 'ALL') {
            $issnCategories = $this->directory->issnCategories($body);

            if ($issnCategories !== []) {
                $issn = $entries
                    ->where('journal_code', $issnCode)
                    ->whereIn('category', $issnCategories)
                    ->filter(fn (KnowledgeBase $entry): bool => trim((string) $entry->answer) !== '')
                    ->unique('category')
                    ->sortBy(fn (KnowledgeBase $entry): int => (int) array_search($entry->category, $issnCategories, true));

                if ($issn->isNotEmpty()) {
                    $this->respond($message, $issn
                        ->map(fn (KnowledgeBase $entry): string => Humanizer::cleanAnswer((string) $entry->answer))
                        ->implode("\n"));

                    return;
                }
            }
        }

        if ($currentJournal !== null && $this->directory->isJournalOnly($body, $currentJournal)) {
            $profile = $entries->first(fn (KnowledgeBase $entry): bool => $entry->journal_code === $currentJournal->journal_code
                && $entry->category === 'profil');

            if ($profile !== null) {
                $this->answer($message, $profile, $body);

                return;
            }
        }

        if ($month !== null && $currentJournal === null) {
            $this->respond($message, $fieldJournals->isNotEmpty()
                ? $this->directory->fieldMonthReply($fieldJournals, $month)
                : $this->directory->monthReply($journals, $month));

            return;
        }

        if ($currentJournal === null && $fieldJournals->isNotEmpty()
            && preg_match('/\b(?:scope|fokus|bidang)\b/u', mb_strtolower($body))) {
            $this->respond($message, $this->directory->fieldReply($fieldJournals));

            return;
        }

        if ($currentJournal === null && $month === null
            && ! $this->directory->mentionsPortal($body)
            && ($this->directory->isAllJournalsQuestion($body)
                || ($this->context->lastBotOfferedJournalList($history)
                    && $this->directory->isJournalListFollowUp($body)))) {
            $this->respond($message, $this->directory->journalsReply($journals));

            return;
        }

        if ($currentJournal === null && $this->directory->isConfusionQuestion($body)) {
            if ($fieldJournals->isNotEmpty()) {
                $this->respond($message, $this->directory->fieldReply($fieldJournals));
            } else {
                $this->respondInParts($message, ConversationFlow::journalChoiceReply());
            }

            return;
        }

        if ($currentJournal === null && $fieldJournals->isNotEmpty()
            && ($isDiscovery || $this->directory->isFieldOnly($body))) {
            $this->respond($message, $this->directory->fieldReply($fieldJournals));

            return;
        }

        if ($currentJournal === null && $this->directory->isArticleTitle($body)) {
            $titleMatches = $this->directory->byField($entries, $journals, $body);

            if ($titleMatches->isNotEmpty()) {
                $this->respond($message, $this->directory->titleRecommendationReply($entries, $journals, $titleMatches));

                return;
            }
        }

        $searchBody = $body;
        $contentTokens = TextNormalizer::tokens($body);

        if ($contextCode !== null && $contentTokens !== []
            && ! str_contains(TextNormalizer::normalize($body), TextNormalizer::normalize((string) $contextCode))) {
            $searchBody .= ' '.$contextCode;
        }

        $threshold = (float) Setting::get('match_threshold', 0.6);
        $ranked = $this->matcher->rank($searchBody, $entries);
        $entry = $this->matcher->pick($ranked, $threshold)?->entry;

        $ambiguous = $entry === null && $ranked !== [] && $ranked[0]->score >= $threshold;

        if ($entry === null && $this->ai->enabled() && $ranked !== []) {
            $candidates = collect($ranked)->take(60)->map(fn (MatchResult $result) => $result->entry);

            $entry = $this->ai->resolve($searchBody, $candidates);

            if ($entry !== null) {
                $ambiguous = false;
            }
        }

        if ($entry !== null) {
            $this->answer($message, $entry, $body);

            return;
        }

        if ($isDiscovery && $currentJournal === null && $fieldJournals->isNotEmpty()) {
            $this->respond($message, $this->directory->fieldReply($fieldJournals));

            return;
        }

        if ($ambiguous) {
            $this->respond($message, ConversationFlow::clarifyReply());

            return;
        }

        if ($fieldJournals->isNotEmpty()) {
            $this->respond($message, $this->directory->fieldReply($fieldJournals));

            return;
        }

        $message->update(['is_answered' => false, 'knowledge_base_id' => null]);
        $this->recordFallback($message, $ranked[0]->score ?? null);
        $this->respond($message, $this->fallbackReply($conversation, (string) $message->id));
        $message->update(['is_answered' => false, 'knowledge_base_id' => null]);
    }

    private function followUpReply(string $body, Collection $entries, ?KnowledgeBase $contextEntry, ?string $contextCode): ?string
    {
        $text = TextNormalizer::normalize($body);

        $isProfile = (bool) preg_match('/^(?:apa itu|itu apa|apaan|maksudnya(?: apa)?|yang mana|maksudnya bagaimana)(?:\s+(?:kak|min|ya|sih|dong))?$/u', $text);
        $isCertainty = (bool) preg_match('/^(?:(?:bagaimana|gimana)\s+(?:pastik\w*|pastiny\w*)|apa benar|apakah benar|yakin|bisa dipastikan)(?:\s+(?:kak|min|ya|sih|dong))?$/u', $text);
        $isConfirmation = ConversationFlow::isConfirmationReply($body);

        if (! $isProfile && ! $isCertainty && ! $isConfirmation) {
            return null;
        }

        $code = $contextEntry?->journal_code;

        if ($code === null || $code === 'ALL' || $code === '') {
            $code = $contextCode;
        }

        if ($isCertainty) {
            return ConversationFlow::certaintyReply($code !== null && $code !== '' && $code !== 'ALL' ? $code : 'jurnal ini');
        }

        if ($isConfirmation && $code !== null && $code !== '' && $code !== 'ALL') {
            return "Iya, Kak, betul. Itu jurnal {$code}. Mau tanya apa tentang {$code}?";
        }

        if ($code === null || $code === '' || $code === 'ALL') {
            return ConversationFlow::vagueFollowUpReply();
        }

        $profile = $entries->first(fn (KnowledgeBase $entry): bool => $entry->journal_code === $code
            && $entry->category === 'profil');

        return $profile !== null
            ? Humanizer::cleanAnswer((string) $profile->answer)
            : ConversationFlow::vagueFollowUpReply();
    }

    private function clearPendingJournalConfirmation(Conversation $conversation): void
    {
        $conversation->update([
            'pending_journal_code' => null,
            'pending_journal_typo' => null,
            'pending_journal_at' => null,
        ]);
    }

    private function linkRequestReply(
        Collection $entries,
        Collection $journals,
        string $body,
        ?string $contextCode,
        ?KnowledgeBase $contextEntry,
    ): ?string {
        $named = $this->directory->findJournals($journals, $body)->pluck('journal_code')->values();

        if ($named->count() > 1) {
            return null;
        }

        if ($named->count() === 1) {
            $code = (string) $named->first();
        } elseif (LinkPolicy::isPortalRequest($body)) {
            return $this->directory->portalLinksReply($entries);
        } else {
            $code = (string) $contextCode;
        }

        if ($code === '' || $code === 'ALL') {
            return null;
        }

        $preferred = $contextEntry !== null && $contextEntry->journal_code === $code
            ? $contextEntry
            : null;

        return $this->directory->linkReply($entries, $code, $body, $preferred);
    }

    private function recordFallback(Message $message, ?float $score): void
    {
        FallbackQuestion::create([
            'conversation_id' => $message->conversation_id,
            'phone' => (string) $message->conversation?->phone,
            'message' => (string) $message->body,
            'normalized' => TextNormalizer::normalize((string) $message->body),
            'score' => $score,
        ]);
    }

    private function fallbackReply(Conversation $conversation, string $seed): string
    {
        if ($conversation->fallback_sent_at !== null
            && $conversation->fallback_sent_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES))) {
            return ConversationFlow::repeatFallbackReply($seed, $conversation->knowledge_scope);
        }

        $conversation->update(['fallback_sent_at' => now()]);

        if ($conversation->knowledge_scope === InstitutionRouter::WESTSCIENCE) {
            return 'Belum ada jawaban yang pas untuk pertanyaan itu di knowledge base WestScience, kak. Boleh sebut nama atau kode jurnalnya, misalnya WSBM, JMWS, atau JAKWS?';
        }
        $default = trim(Humanizer::soften((string) Setting::get('default_message')));

        return $default !== '' ? $default : ConversationFlow::clarifyReply();
    }

    private function answerOption(Message $message, int $option, Collection $entries, Collection $journals, Collection $history): void
    {
        $topic = $this->options->topic($option);

        if ($topic === 'daftar_jurnal') {
            $this->respond($message, $this->directory->journalsReply($journals));

            return;
        }

        if ($topic === 'pilih_jurnal') {
            $this->respondInParts($message, ConversationFlow::journalChoiceReply());

            return;
        }

        $contextCode = $this->context->recentJournalCode($history, $journals);

        if ($topic === 'apc') {
            $codes = $contextCode === null ? [] : [$contextCode];
            $this->respondInParts($message, $this->directory->apcListReplyParts($entries, $codes));

            return;
        }

        $entry = $this->optionEntry($entries, $this->options->categories($option), $contextCode);

        if ($entry !== null) {
            $query = $this->options->query($option);

            $includeLink = LinkPolicy::isRequest($query)
                && ! in_array($entry->journal_code, [null, '', 'ALL'], true);

            $this->answer($message, $entry, $query, $includeLink);

            return;
        }

        $generic = $this->genericOptionReply($entries, $topic, $message->conversation->knowledge_scope);

        $this->respond($message, $generic ?? ConversationFlow::clarifyReply());
    }

    private function optionEntry(Collection $entries, array $categories, ?string $contextCode): ?KnowledgeBase
    {
        foreach ($categories as $category) {
            $matches = $entries->where('category', $category)
                ->filter(fn (KnowledgeBase $entry): bool => trim((string) $entry->answer) !== '');

            if ($contextCode !== null) {
                $specific = $matches->firstWhere('journal_code', $contextCode);

                if ($specific !== null) {
                    return $specific;
                }
            }

            $general = $matches->firstWhere('journal_code', 'ALL');

            if ($general !== null) {
                return $general;
            }
        }

        return null;
    }

    private function isJournalDefinitionQuestion(string $message): bool
    {
        return (bool) preg_match(
            '/^(?:(?:apa itu|apa pengertian|pengertian|arti)\s+jurnal(?: ilmiah)?|jurnal(?: ilmiah)? itu apa)(?: ya| dong| kak)?$/u',
            TextNormalizer::normalize($message),
        );
    }

    private function genericOptionReply(Collection $entries, ?string $topic, ?string $scope = null): ?string
    {
        if ($topic === 'lama_review') {
            $sample = $entries->firstWhere('category', 'lama_review');

            if ($sample === null) {
                return null;
            }

            $institution = $scope === InstitutionRouter::WESTSCIENCE ? 'WestScience' : 'Eastasouth';
            $text = preg_replace('/di portal [A-Z0-9]+/u', "di jurnal-jurnal {$institution}", trim((string) $sample->answer)) ?? trim((string) $sample->answer);

            return $text."\n\nKalau mau angka untuk jurnal tertentu, sebut nama jurnalnya, nanti aku cek yang lebih spesifik.";
        }

        if ($topic === 'template') {
            $examples = $scope === InstitutionRouter::WESTSCIENCE
                ? 'misalnya WSBM, JMWS, atau JAKWS'
                : 'misalnya ESLHR, SMB, atau EJECS';

            return "Template dan pedoman tiap jurnal beda, kak. Sebut nama jurnalnya ({$examples}), nanti aku kirim link template dan Author Guidelines yang benar. Kalau belum tahu jurnalnya, ceritakan aja bidang artikelnya.";
        }

        return null;
    }

    private function answer(Message $message, KnowledgeBase $entry, string $userMessage, ?bool $includeLink = null): void
    {
        $message->update(['is_answered' => true, 'knowledge_base_id' => $entry->id]);

        if ($entry->category === 'ringkasan_apc') {
            $direction = $this->directory->priceExtreme($userMessage);
            $parts = $direction !== null
                ? $this->directory->apcRankingReplyParts(KnowledgeBase::active()->get(), $direction)
                : $this->directory->apcListReplyParts(KnowledgeBase::active()->get());

            $this->respondInParts(
                $message,
                $parts,
                $entry->id,
            );

            return;
        }

        $includeLink ??= LinkPolicy::isRequest($userMessage);
        $conversation = $message->conversation;
        $offerLink = ! $includeLink
            && trim((string) $entry->link) !== ''
            && LinkPolicy::needsLinkOffer($entry->category)
            && ! $this->linkOfferIsRecent($conversation);

        $reply = $this->formatAnswer(
            $entry,
            $includeLink,
            $entry->id.'|'.$userMessage,
            $offerLink,
        );

        if ($offerLink) {
            $conversation->update(['link_offered_at' => now()]);
        }

        $this->deliver($conversation, $reply, 'bot', $entry->id, $includeLink);
    }

    private function respond(Message $message, string $text, bool $allowLinks = false): void
    {
        $message->update(['is_answered' => true, 'knowledge_base_id' => null]);
        $this->deliver($message->conversation, Humanizer::soften($text), 'bot', null, $allowLinks);
    }

    private function respondInParts(Message $message, array $parts, ?int $knowledgeBaseId = null): void
    {
        $message->update(['is_answered' => true, 'knowledge_base_id' => $knowledgeBaseId]);

        foreach ($parts as $part) {
            $this->deliver($message->conversation, Humanizer::soften($part), 'bot', $knowledgeBaseId);
        }
    }

    private function linkOfferIsRecent(Conversation $conversation): bool
    {
        return $conversation->link_offered_at !== null
            && $conversation->link_offered_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES));
    }

    public function formatAnswer(KnowledgeBase $entry, bool $includeLink = false, string $seed = '', bool $offerLink = false): string
    {
        $code = trim((string) $entry->journal_code);
        $link = trim((string) $entry->link);

        $text = Humanizer::cleanAnswer(trim((string) $entry->answer));
        $text = LinkPolicy::stripUrls($text, $code, (string) $entry->journal_name);

        if ($text === '') {
            $text = $code !== '' && $code !== 'ALL'
                ? 'Detail '.$code.' bisa dilihat di halaman jurnalnya, Kak.'
                : 'Boleh saya bantu jelaskan bagian mana yang Kakak butuhkan?';
        }

        if ($includeLink && $link !== '') {
            return LinkPolicy::intro($entry->category, $code).' '.$link;
        }

        if ($offerLink && $link !== '') {
            $text .= ' '.LinkPolicy::offer($seed !== '' ? $seed : $code);
        }

        return Humanizer::soften($text);
    }

    public function deliver(Conversation $conversation, string $text, string $sender, ?int $knowledgeBaseId = null, bool $allowLinks = false): Message
    {
        $status = 'sent';
        $error = null;

        if ($sender === 'bot' && ! $allowLinks) {
            $text = LinkPolicy::stripUrls($text);
        }

        $gateway = $this->gateways->driver();
        $recipient = $conversation->recipient();
        $typingStarted = false;

        try {
            if ($sender === 'bot' && $gateway instanceof TypingIndicator) {
                try {
                    $gateway->setTyping($recipient, true);
                    $typingStarted = true;
                    usleep(TypingDuration::secondsFor($text) * 1_000_000);
                } catch (GatewayException $e) {
                    Log::warning('Gagal menampilkan indikator mengetik WhatsApp', ['to' => $conversation->phone, 'error' => $e->getMessage()]);
                }
            }

            $gateway->sendText($recipient, $text);
        } catch (GatewayException $e) {
            $status = 'failed';
            $error = $e->getMessage();
            Log::warning('Gagal mengirim pesan WhatsApp', ['to' => $conversation->phone, 'error' => $error]);
        } finally {
            if ($typingStarted) {
                try {
                    $gateway->setTyping($recipient, false);
                } catch (GatewayException $e) {
                    Log::warning('Gagal menghentikan indikator mengetik WhatsApp', ['to' => $conversation->phone, 'error' => $e->getMessage()]);
                }
            }
        }

        $message = $conversation->messages()->create([
            'direction' => 'out',
            'sender' => $sender,
            'body' => $text,
            'knowledge_base_id' => $knowledgeBaseId,
            'processed_at' => now(),
            'status' => $status,
            'error' => $error,
        ]);

        $conversation->update(['last_message_at' => now()]);

        return $message;
    }
}
