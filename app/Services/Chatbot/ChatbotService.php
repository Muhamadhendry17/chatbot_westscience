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
use InvalidArgumentException;

class ChatbotService
{
    public function __construct(
        private readonly KnowledgeMatcher $matcher,
        private readonly AiResolver $ai,
        private readonly GatewayManager $gateways,
        private readonly JournalDirectory $directory,
        private readonly ConversationContext $context,
        private readonly FallbackOptions $options,
        private readonly AmbiguityPolicy $ambiguity,
        private readonly HandoffPolicy $handoff,
        private readonly CurrencyConverter $currency,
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
        $journalMetadata = $this->institutions->activeJournalMetadata();

        if ($this->isAwaitingPublisherListSelection($conversation, $message->id)) {
            $publishers = $this->institutions->publisherBrands($raw);

            if ($publishers === null) {
                $this->respond($message, ConversationFlow::publisherListChoiceReply());

                return;
            }

            $this->respondWithJournalList($message, $publishers);

            return;
        }

        $publisherSelection = $this->institutions->publisherSelection($raw);

        if ($publisherSelection !== null) {
            $selectionScope = count($publisherSelection) === 1 ? $publisherSelection[0] : null;
            $conversation->update([
                'selected_knowledge_scopes' => $publisherSelection,
                'knowledge_scope' => $selectionScope,
                'knowledge_scope_confirmed' => $selectionScope !== null,
            ]);
            $this->respond($message, ConversationFlow::publisherFieldQuestionReply());

            return;
        }

        $selectedScopes = $conversation->selected_knowledge_scopes ?? [];
        $matchedScope = $this->institutions->match($raw, $journalMetadata);
        $confirmedScope = $conversation->knowledge_scope_confirmed
            ? $conversation->knowledge_scope
            : null;
        $scope = $matchedScope
            ?? $confirmedScope
            ?? (count($selectedScopes) === 1 ? $selectedScopes[0] : null)
            ?? ($selectedScopes === [] && $journalMetadata->isEmpty() ? InstitutionRouter::EAST_SANSKARA : null)
            ?? ($selectedScopes === [] ? $this->institutions->soleScope($journalMetadata) : null);
        $scopeIsConfirmed = $matchedScope !== null || $confirmedScope !== null;

        if ($scope !== null && ($conversation->knowledge_scope !== $scope
            || $conversation->knowledge_scope_confirmed !== $scopeIsConfirmed)) {
            $conversation->update([
                'knowledge_scope' => $scope,
                'knowledge_scope_confirmed' => $scopeIsConfirmed,
                'selected_knowledge_scopes' => [$scope],
            ]);
            $selectedScopes = [$scope];
        } elseif ($scope !== null && $selectedScopes === []) {
            $selectedScopes = [$scope];
            $conversation->update(['selected_knowledge_scopes' => $selectedScopes]);
        } elseif ($scope === null && ! $conversation->knowledge_scope_confirmed && $conversation->knowledge_scope !== null) {
            $conversation->update(['knowledge_scope' => null]);
        }

        $selectedScopes = $conversation->selected_knowledge_scopes ?? $selectedScopes;
        $hasSelectedPublishers = $selectedScopes !== [];
        $isMultiScope = count($selectedScopes) > 1;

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
                $this->respond($message, ConversationFlow::repeatGreetingReply());

                return;
            }

            $conversation->update(['greeted_at' => now()]);
            $this->respondInParts($message, ConversationFlow::greetingReplyParts($raw, $scope));

            return;
        }

        if ($prompt = ConversationFlow::promptReply($raw, $scope)) {
            $this->respond($message, $isMultiScope
                ? ConversationFlow::publisherFieldQuestionReply()
                : $prompt);

            return;
        }

        if ($help = ConversationFlow::helpRequestReply($raw)) {
            if ($conversation->menu_sent_at !== null && $conversation->menu_sent_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES))) {
                $this->respond($message, $scope === null && ! $hasSelectedPublishers
                    ? ConversationFlow::publisherChoiceReply()
                    : ConversationFlow::repeatMenuReply());

                return;
            }

            $conversation->update(['menu_sent_at' => now()]);
            $this->respond($message, $scope === null && ! $hasSelectedPublishers
                ? ConversationFlow::publisherChoiceReply()
                : $help);

            return;
        }

        $body = TextNormalizer::repairIntentTypos(ConversationFlow::stripGreeting($raw));

        if (($safetyReply = $this->safetyReply($body)) !== null) {
            $this->respond($message, $safetyReply);

            return;
        }

        if ($this->directory->isOffTopic($body) && ! $this->directory->isRoutingCandidate($body)) {
            $this->recordFallback($message, null);
            $this->respond($message, ConversationFlow::offTopicReply((string) $message->id, $scope));
            $message->update(['is_answered' => false, 'knowledge_base_id' => null]);

            return;
        }

        if ($conversion = $this->currency->reply($body)) {
            $this->respond($message, $conversion);

            return;
        }

        if ($this->institutions->isScopeOnlyReference($body)) {
            $this->respond($message, ConversationFlow::publisherFieldQuestionReply());

            return;
        }

        if ($this->directory->isAllJournalsQuestion($body)
            && $this->directory->isScheduleQuestion($body)) {
            $publishers = $this->institutions->publisherBrands($body);
            $scopes = $publishers !== null
                ? $this->institutions->scopesForPublishers($publishers)
                : [InstitutionRouter::EAST_SANSKARA, InstitutionRouter::WESTSCIENCE];
            $journals = $this->directory->journals($this->activeEntriesForScopes($scopes));

            if ($journals->isNotEmpty()) {
                $this->respond($message, $this->directory->scheduleReply($journals));

                return;
            }
        }

        if ($this->directory->isAllJournalsQuestion($body)) {
            $publishers = $this->institutions->publisherBrands($body);

            if ($publishers === null) {
                $this->respond($message, ConversationFlow::publisherListChoiceReply());

                return;
            }

            $this->respondWithJournalList($message, $publishers);

            return;
        }

        if ($scope === null && ! $hasSelectedPublishers) {
            if ($this->directory->isOffTopic($body) && ! $this->directory->isRoutingCandidate($body)) {
                $this->recordFallback($message, null);
                $this->respond($message, ConversationFlow::offTopicReply((string) $message->id, null));
                $message->update(['is_answered' => false, 'knowledge_base_id' => null]);

                return;
            }

            $this->respond($message, ConversationFlow::publisherChoiceReply());

            return;
        }

        $entries = $this->activeEntriesForScopes($selectedScopes !== [] ? $selectedScopes : [$scope]);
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
                    $this->respond($message, 'Aduh maaf kak, konteks jurnalnya kelewat. Boleh kirim ulang pertanyaannya?');

                    return;
                }

                $raw = $this->directory->replaceJournalTypo(
                    (string) $originalQuestion->body,
                    $pendingTypo,
                    (string) $pendingCode,
                );
                $body = TextNormalizer::repairIntentTypos(ConversationFlow::stripGreeting($raw));
                $this->clearPendingJournalConfirmation($conversation);
            } elseif ($pendingIsFresh && ConversationFlow::isConfirmationDenial($raw)) {
                $this->clearPendingJournalConfirmation($conversation);
                $this->respond($message, "Sip kak, bukan jurnal {$pendingCode} ya. Jurnal yang dimaksud apa ya?");

                return;
            } else {
                $this->clearPendingJournalConfirmation($conversation);
            }
        }

        $handoffReason = $this->handoff->reason($body);
        $currentJournal = $this->directory->findJournal($journals, $body);

        if ($this->handoff->confirmsPayment($body)) {
            $this->handoff($message, 'konfirmasi pembayaran');

            return;
        }

        // Nego/diskon harus diteruskan ke tim, bukan dijawab dengan daftar harga.
        if ($handoffReason === 'diskon') {
            $this->handoff($message, $handoffReason);

            return;
        }

        $month = $this->directory->detectMonth($body);
        $fieldJournals = $this->directory->byField($entries, $journals, $body);
        $isRoutingCandidate = $this->directory->isRoutingCandidate($body);
        $isPriceQuestion = $this->directory->isPriceQuestion($body);
        $isScheduleQuestion = $this->directory->isScheduleQuestion($body);
        $isDiscovery = ! $isPriceQuestion && ($this->directory->isDiscoveryQuestion($body)
            || $month !== null
            || ($fieldJournals->isNotEmpty() && preg_match('/\bjurnal\b/u', mb_strtolower($body))));
        if ($currentJournal === null && $isDiscovery && $fieldJournals->isEmpty()
            && ! $this->directory->isRoutingCandidate($body)
            && preg_match('/["\x{201C}\x{201D}]/u', $body) !== 1
            && preg_match('/\b(?:mau|ingin|pengen|rencana)\s+(?:publish|publikasi|submit)\b/u', TextNormalizer::normalize($body))) {
            $this->respondInParts($message, ConversationFlow::journalChoiceReply());

            return;
        }

        $contextEntry = $this->context->lastEntry($history);
        $contextCode = $currentJournal?->journal_code;
        $generalSchedule = $entries->first(fn (KnowledgeBase $entry): bool => $entry->journal_code === 'ALL'
            && $entry->category === 'waktu_terbit'
            && preg_match('/\bjadwal\b/u', TextNormalizer::normalize((string) $entry->question)));

        $comparisonCodes = $this->comparisonCodesFromHistory($history, $journals);

        if ($comparisonCodes !== [] && $this->directory->isArticleTitle($body)) {
            $comparisonMatches = $this->directory->byField($entries, $journals, $body)
                ->filter(fn (KnowledgeBase $journal): bool => in_array($journal->journal_code, $comparisonCodes, true))
                ->values();

            $this->respond($message, $this->directory->titleComparisonReply(
                $entries,
                $journals,
                $comparisonCodes,
                $comparisonMatches,
            ));

            return;
        }

        if ($isPriceQuestion && $isScheduleQuestion && $currentJournal !== null) {
            $normalizedBody = TextNormalizer::normalize($body);
            $isFastTrackQuestion = (bool) preg_match('/\bfasttrack\b|\bfast\s+track\b/u', $normalizedBody);
            $categories = $isFastTrackQuestion
                ? ['fasttrack']
                : (preg_match('/\b(?:submit|submission|kirim|unggah)\b/u', $normalizedBody)
                    ? ['biaya_submission', 'apc', 'biaya_pembayaran']
                    : ['apc', 'biaya_pembayaran', 'biaya_submission']);
            $priceEntry = $this->directory->journalEntry($entries, $currentJournal->journal_code, $categories);

            if ($priceEntry === null) {
                $priceCandidates = $entries->filter(fn (KnowledgeBase $entry): bool => in_array($entry->category, [
                    'apc', 'fasttrack', 'biaya_pembayaran', 'biaya_submission', 'ringkasan_apc',
                ], true));
                $priceEntry = $this->matcher->find(
                    $body,
                    $priceCandidates,
                    (float) Setting::get('match_threshold', 0.6),
                )?->entry;
            }

            if ($priceEntry !== null) {
                $this->answerScheduleAndPrice($message, $currentJournal, $priceEntry, $generalSchedule);
            } else {
                $scheduleReply = $this->directory->journalScheduleReply($currentJournal, $generalSchedule);
                $this->respond($message, $scheduleReply."\n\nBiaya publikasi jurnal "
                    .$currentJournal->journal_code.' belum tercatat; aku pastikan dulu ke tim, ya.');
            }

            return;
        }

        if ($contextCode === null && ! $isDiscovery) {
            $contextCode = $this->context->recentJournalCode($history, $journals);
        }

        if ($currentJournal === null && $contextCode !== null && $this->directory->isAlternativeRequest($body)) {
            foreach ($history->where('direction', 'in') as $previousMessage) {
                $previousMatches = $this->directory->byField($entries, $journals, (string) $previousMessage->body, $contextCode);

                if (! $previousMatches->contains('journal_code', $contextCode)) {
                    continue;
                }

                $alternatives = $previousMatches
                    ->reject(fn (KnowledgeBase $journal): bool => $journal->journal_code === $contextCode)
                    ->values();

                if ($alternatives->isNotEmpty()) {
                    $this->respond($message, $this->directory->titleRecommendationReply(
                        $entries,
                        $journals,
                        $alternatives,
                        (string) $previousMessage->body,
                    ));

                    return;
                }
            }
        }

        if ($this->directory->isOffTopic($body) && ! $isRoutingCandidate) {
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
            $this->respond($message, 'Maksudnya jurnal '.$journalTypo['journal']->journal_code.', kak?');

            return;
        }

        if ($currentJournal === null && $isRoutingCandidate
            && ($routingEntry = $this->directory->routingEntry($entries, $body)) !== null) {
            $this->answer($message, $routingEntry, $body);

            return;
        }

        $option = $this->options->select($raw);

        if ($option !== null) {
            $this->answerOption($message, $option, $entries, $journals, $history);

            return;
        }

        if ($this->isJournalDefinitionQuestion($body) && $fieldJournals->isEmpty()) {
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

        if ($linkRequested && $journals->isNotEmpty() && ! $this->directory->isComparisonQuestion($body)) {
            $linkReply = $this->linkRequestReply($entries, $journals, $body, $contextCode, $contextEntry);
            $linkCode = $currentJournal?->journal_code ?? $contextCode;

            if ($linkReply !== null && $linkCode !== null && $linkCode !== '' && $linkCode !== 'ALL') {
                $linkEntry = $this->directory->journalEntry($entries, $linkCode, ['template', 'link', 'kontak', 'submission']);

                if ($linkEntry !== null) {
                    $linkReply = $this->hedgeUnverified($linkEntry, $linkReply);
                }
            }

            if ($linkReply !== null && $this->asksSubmitProcedure($body)) {
                $linkReply .= "\n\n".ConversationFlow::submissionStepsReply();
            }

            $requestedCategory = $linkReply === null ? LinkPolicy::requestedCategory($body) : null;

            if ($requestedCategory !== null && $linkCode !== null && $linkCode !== '' && $linkCode !== 'ALL') {
                $categoryEntry = $this->directory->journalEntry($entries, $linkCode, [$requestedCategory]);

                if ($categoryEntry !== null) {
                    $this->answer($message, $categoryEntry, $body);

                    return;
                }
            }

            $this->respond(
                $message,
                $linkReply ?? 'Link jurnal yang mana, kak? Sebut aja nama atau kode jurnalnya ya.',
                $linkReply !== null,
            );

            return;
        }

        if ($this->directory->isComparisonQuestion($body)) {
            $codes = $this->directory->findJournals($journals, $body)->pluck('journal_code')->all();

            if (count($codes) < 2) {
                $codes = $comparisonCodes;
            }

            if (count($codes) >= 2) {
                $previousTitle = $history->first(fn (Message $item): bool => $item->direction === 'in'
                    && $this->directory->isArticleTitle((string) $item->body));

                if ($previousTitle !== null) {
                    $titleMatches = $this->directory->byField($entries, $journals, (string) $previousTitle->body)
                        ->filter(fn (KnowledgeBase $journal): bool => in_array($journal->journal_code, $codes, true))
                        ->values();
                    $reply = $this->directory->titleComparisonReply($entries, $journals, $codes, $titleMatches);
                } else {
                    $reply = $this->directory->comparisonWithoutTitleReply($entries, $journals, $codes);
                }

                $this->respond($message, $reply);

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

        if ($journals->isNotEmpty() && $currentJournal === null && ($extreme = $this->directory->priceExtreme($body)) !== null) {
            $this->respondInParts($message, $this->directory->apcRankingReplyParts($entries, $extreme));

            return;
        }

        if ($journals->isNotEmpty() && $isPriceQuestion) {
            $priceCode = $currentJournal?->journal_code;
            if ($priceCode === null && ! str_contains(TextNormalizer::normalize($body), 'jurnal')) {
                $priceCode = $contextCode;
            }

            if ($priceCode !== null) {
                $normalizedBody = TextNormalizer::normalize($body);
                $isFastTrackQuestion = (bool) preg_match('/\bfasttrack\b|\bfast\s+track\b/u', $normalizedBody);
                $categories = $isFastTrackQuestion
                    ? ['fasttrack']
                    : (preg_match('/\b(?:submit|submission|kirim|unggah)\b/u', $normalizedBody)
                        ? ['biaya_submission', 'apc', 'biaya_pembayaran']
                        : ['apc', 'biaya_pembayaran', 'biaya_submission']);

                $priceEntry = $this->directory->journalEntry($entries, $priceCode, $categories);

                if ($priceEntry !== null) {
                    $this->answer($message, $priceEntry, $body);

                    return;
                }

                if ($isFastTrackQuestion) {
                    $this->recordFallback($message, null);
                    $this->respond($message, "Untuk fasttrack {$priceCode}, aku pastikan dulu nominal dan ketersediaannya ke tim ya, Kak.");
                    $message->update(['is_answered' => false, 'knowledge_base_id' => null]);

                    return;
                }
            }

            if (preg_match('/\bfasttrack\b|\bfast\s+track\b/u', TextNormalizer::normalize($body))) {
                $this->recordFallback($message, null);
                $reply = $currentJournal !== null
                    ? "Untuk fasttrack {$currentJournal->journal_code}, aku pastikan dulu nominal dan ketersediaannya ke tim ya, Kak."
                    : 'Aku pastikan dulu ya, Kak. Nominal fasttrack bisa berbeda tiap jurnal; sebutkan nama atau kode jurnal yang ingin dicek.';
                $this->respond($message, $reply);
                $message->update(['is_answered' => false, 'knowledge_base_id' => null]);

                return;
            }

            $priceCandidates = $entries->filter(fn (KnowledgeBase $entry): bool => in_array($entry->category, [
                'apc', 'fasttrack', 'biaya_pembayaran', 'biaya_submission', 'ringkasan_apc',
            ], true));
            $priceRanked = $this->matcher->rank($body, $priceCandidates);
            $priceDecision = $this->matcher->decide($priceRanked, (float) Setting::get('match_threshold', 0.6));

            if ($priceDecision->entry?->entry !== null && ! $priceDecision->ambiguous) {
                $this->answer($message, $priceDecision->entry->entry, $body);

                return;
            }

            if (! $isScheduleQuestion) {
                $codes = $fieldJournals->pluck('journal_code')->all();
                $this->respondInParts($message, $this->directory->apcListReplyParts($entries, $codes));

                return;
            }
        }

        $contextCode = $currentJournal?->journal_code;

        if ($contextCode === null && ! $isDiscovery) {
            $contextCode = $this->context->recentJournalCode($history, $journals);
        }

        $previousIncoming = $history->first(fn (Message $item): bool => $item->direction === 'in');
        $requestedSintaRank = $this->directory->requestedSintaRank($body);
        $sintaSearchRank = $requestedSintaRank !== null
            && $this->directory->isSintaJournalSearch($body)
            && $currentJournal === null
            && $this->directory->findJournalCodeInEntries($entries, $body) === null
                ? $requestedSintaRank
                : null;

        if ($sintaSearchRank === null && $previousIncoming !== null
            && $this->directory->isSintaJournalSearch((string) $previousIncoming->body)
            && $this->directory->findJournalCodeInEntries($entries, (string) $previousIncoming->body) === null) {
            $sintaSearchRank = $this->directory->requestedSintaRank((string) $previousIncoming->body);
        }

        if ($sintaSearchRank !== null && $currentJournal === null) {
            $journalWord = (bool) preg_match('/\bjurnal\b/u', TextNormalizer::normalize($body));
            $listRequested = $this->directory->isSintaListRequest($body)
                || ($sintaSearchRank === 'Non Sinta' && $fieldJournals->isEmpty())
                || ($requestedSintaRank !== null && $journalWord && $fieldJournals->isEmpty());

            if ($listRequested) {
                $this->respond($message, $this->directory->sintaListReply(
                    $this->directory->journalsBySintaRank($entries, $journals, $sintaSearchRank),
                    $sintaSearchRank,
                ));

                return;
            }

            $hasField = $fieldJournals->isNotEmpty()
                || ($requestedSintaRank === null
                    && $previousIncoming !== null
                    && $this->directory->isSintaJournalSearch((string) $previousIncoming->body));

            if (! $hasField) {
                $this->respond($message, "Boleh, Kak. Bidang artikelnya apa? Aku carikan jurnal {$sintaSearchRank} yang sesuai.");

                return;
            }

            $fieldJournals = $this->directory->byField($entries, $journals, $body);
            $rankedJournals = $this->directory->journalsBySintaRank($entries, $journals, $sintaSearchRank);
            $matches = $fieldJournals
                ->whereIn('journal_code', $rankedJournals->pluck('journal_code'))
                ->values();
            $field = trim(preg_replace('/\b(?:kak(?:ak)?|ya|dong|sih)\b/iu', '', TextNormalizer::normalize($body)) ?? $body);

            $this->respond($message, $this->directory->sintaFieldReply($matches, $sintaSearchRank, $field));

            return;
        }

        $normalizedBody = TextNormalizer::normalize($body);

        if (preg_match('/\b(?:level|nasional|internasional|national|international|sinta|indeks|index|akreditasi)\b/u', $normalizedBody)) {
            $statusCode = $currentJournal?->journal_code
                ?? $contextCode
                ?? $this->directory->findJournalCodeInEntries($entries, $body);

            if ($statusCode === null || $statusCode === 'ALL') {
                $this->respond($message, 'Jurnal yang mana, Kak? Sebutkan nama atau kodenya supaya aku cek statusnya.');

                return;
            }

            $statusEntry = $this->directory->journalEntry($entries, $statusCode, ['status_jurnal', 'sinta']);

            if ($statusEntry !== null) {
                $this->answer($message, $statusEntry, $body);
            } else {
                $this->respond($message, "Status SINTA {$statusCode} belum tercatat; aku konfirmasi dulu ke tim.");
            }

            return;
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

        if ($this->directory->isLanguageRequirementQuestion($body)) {
            $languageCode = $currentJournal?->journal_code ?? $contextCode;

            if ($languageCode === null || $languageCode === 'ALL') {
                $this->respond($message, 'Boleh sebutkan nama atau kode jurnalnya, Kak? Persyaratan bahasa berbeda tiap jurnal.');

                return;
            }

            $languageEntry = $this->directory->journalEntry($entries, $languageCode, ['bahasa']);

            if ($languageEntry !== null) {
                $this->answer($message, $languageEntry, $body);

                return;
            }

            $languageReply = $this->directory->languagePolicyReply($entries, $languageCode);

            if ($languageReply !== null) {
                $this->respond($message, $languageReply);

                return;
            }

            $this->recordFallback($message, null);
            $this->respond($message, "Ketentuan bahasa {$languageCode} belum tercatat di data yang tersedia. Aku konfirmasi dulu ke tim ya, Kak.");
            $message->update(['is_answered' => false, 'knowledge_base_id' => null]);

            return;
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

        if ($journals->isNotEmpty() && $isScheduleQuestion) {
            if ($currentJournal !== null) {
                if ($this->directory->isScopeQuestion($body)) {
                    $this->respond($message, $this->directory->scopeAndScheduleReply(
                        $entries,
                        $currentJournal,
                        $generalSchedule,
                    ));

                    return;
                }

                $reply = $this->directory->journalScheduleReply($currentJournal, $generalSchedule);

                if ($this->directory->hasScheduleConflict($entries, $currentJournal)) {
                    $reply .= "\n\nCatatan: ada informasi jadwal yang berbeda antar halaman jurnal, jadi sebaiknya dikonfirmasi ulang ke redaksi ya, Kak.";
                }

                $this->respond($message, $reply);

                return;
            }

            if ($month === null) {
                if ($fieldJournals->isNotEmpty()) {
                    $this->respond($message, $this->fieldResponse($entries, $journals, $fieldJournals, $body, $scope, $isMultiScope));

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

        if ($this->answerCategoryIntent($message, $body, $entries, $currentJournal, $contextCode)) {
            return;
        }

        if ($currentJournal !== null && $this->directory->isJournalOnly($body, $currentJournal)) {
            $profile = $entries->first(fn (KnowledgeBase $entry): bool => $entry->journal_code === $currentJournal->journal_code
                && $entry->category === 'profil');

            if ($profile !== null) {
                $this->answer($message, $profile, $body);

                return;
            }
        }

        if ($journals->isNotEmpty() && $month !== null && $currentJournal === null) {
            $this->respond($message, $fieldJournals->isNotEmpty()
                ? $this->directory->fieldMonthReply($fieldJournals, $month)
                : $this->directory->monthReply($journals, $month));

            return;
        }

        $hasMatchingFieldContext = $contextCode !== null
            && $fieldJournals->contains('journal_code', $contextCode);

        if (! $isPriceQuestion && $currentJournal === null && $hasMatchingFieldContext && ! $isDiscovery
            && $this->directory->isFieldOnly($body)) {
            $previousTitle = $history->first(fn (Message $item): bool => $item->direction === 'in'
                && $this->directory->isArticleTitle((string) $item->body));

            if ($previousTitle !== null) {
                $contextualMatches = $this->directory->byField($entries, $journals, (string) $previousTitle->body, $contextCode);

                if ($contextualMatches->isNotEmpty()) {
                    $this->respond($message, $this->directory->titleRecommendationReply(
                        $entries,
                        $journals,
                        $contextualMatches,
                        (string) $previousTitle->body,
                    ));

                    return;
                }
            }
        }

        if (! $isPriceQuestion && $currentJournal === null && ! $hasMatchingFieldContext && $fieldJournals->isNotEmpty()
            && $this->directory->isFieldOnly($body)
            && ! $this->directory->isArticleTitle($body)
            && ! preg_match('/\b(?:bidang|jurusan|prodi|program\s+studi|multidisiplin)\b/u', mb_strtolower($body))
            && ! preg_match('/\b(?:scope|fokus|cakupan)\w*\b/u', mb_strtolower($body))
            && ! preg_match('/\b(?:ada\s+jurnal|jurnal\s+apa\s+saja|jurnal\s+untuk|jurnal\s+tentang|jurnal\s+bidang)\b/u', mb_strtolower($body))
            && ! $this->lastBotAskedForField($history)) {
            $this->respond($message, ConversationFlow::articleTitleQuestionReply());

            return;
        }

        if (! $isPriceQuestion && $currentJournal === null
            && ($scope !== InstitutionRouter::WESTSCIENCE || $fieldJournals->isEmpty())
            && preg_match('/\b(?:bidang|jurusan|prodi|program\s+studi|multidisiplin)\b/u', mb_strtolower($body))
            && ($fieldSelection = $this->fieldSelectionEntry($entries, $body)) !== null) {
            $this->answer($message, $fieldSelection, $body);

            return;
        }

        if (! $isPriceQuestion && $currentJournal === null && $fieldJournals->isNotEmpty()
            && preg_match('/\b(?:scope|fokus|bidang)\w*\b/u', mb_strtolower($body))) {
            $this->respond($message, $this->fieldResponse($entries, $journals, $fieldJournals, $body, $scope, $isMultiScope));

            return;
        }

        if ($journals->isNotEmpty() && $currentJournal === null && $month === null
            && $this->context->lastBotOfferedJournalList($history)
            && $this->directory->isJournalListFollowUp($body)) {
            $publishers = $this->institutions->publisherBrands($body);

            if ($publishers === null) {
                $this->respond($message, ConversationFlow::publisherListChoiceReply());

                return;
            }

            $this->respondWithJournalList($message, $publishers);

            return;
        }

        if ($currentJournal === null && $this->directory->isConfusionQuestion($body)) {
            if ($fieldJournals->isNotEmpty()) {
                $this->respond($message, $this->fieldResponse($entries, $journals, $fieldJournals, $body, $scope, $isMultiScope));
            } else {
                $this->respondInParts($message, ConversationFlow::journalChoiceReply());
            }

            return;
        }

        if (! $isPriceQuestion && $currentJournal === null && $fieldJournals->isNotEmpty()
            && ! ($hasMatchingFieldContext && ! $isDiscovery)
            && ($isDiscovery || $this->directory->isFieldOnly($body))) {
            $this->respond($message, $this->fieldResponse($entries, $journals, $fieldJournals, $body, $scope, $isMultiScope));

            return;
        }

        if ($currentJournal === null && $this->directory->isArticleTitle($body)) {
            $titleMatches = $this->directory->byField($entries, $journals, $body, $contextCode);

            if ($titleMatches->isNotEmpty()) {
                $this->respond($message, $this->directory->titleRecommendationReply($entries, $journals, $titleMatches, $body));

                return;
            }

            if ($this->directory->isTitleCased($body)) {
                $this->respond($message, ConversationFlow::unmatchedTitleReply());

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
        $rankCode = $currentJournal?->journal_code;

        if ($rankCode === null && $contextCode !== null && $contextCode !== '' && $contextCode !== 'ALL' && ! $isDiscovery) {
            $rankCode = $contextCode;
        }

        $rankEntries = $rankCode !== null
            ? $entries->filter(fn (KnowledgeBase $entry): bool => $entry->journal_code === 'ALL'
                || $entry->journal_code === $rankCode)
            : $entries;

        if ($this->directory->isArticleTitle($body)) {
            $contentEntries = $rankEntries
                ->reject(fn (KnowledgeBase $entry): bool => $this->directory->isConversationalCategory($entry->category))
                ->values();

            if ($contentEntries->isNotEmpty()) {
                $rankEntries = $contentEntries;
            }
        }

        $intentCategories = $this->directory->categoryIntent($body);

        if ($intentCategories !== [] && (! $isDiscovery || $currentJournal !== null)) {
            $intentEntries = $rankEntries
                ->filter(fn (KnowledgeBase $entry): bool => in_array($entry->category, $intentCategories, true))
                ->values();

            if ($intentEntries->isNotEmpty()) {
                $rankEntries = $intentEntries;
            }
        }

        $ranked = $this->matcher->rank($searchBody, $rankEntries);
        $decision = $this->matcher->decide($ranked, $threshold);
        $entry = $decision->entry?->entry;
        $ambiguous = $decision->ambiguous;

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
            $this->respond($message, $this->fieldResponse($entries, $journals, $fieldJournals, $body, $scope, $isMultiScope));

            return;
        }

        if ($ambiguous) {
            $topScore = (float) ($ranked[0]->score ?? 0);
            $tied = collect($ranked)
                ->take(5)
                ->filter(fn (MatchResult $result): bool => $result->score >= $topScore - 0.02)
                ->map(fn (MatchResult $result): KnowledgeBase => $result->entry)
                ->values();
            $tiedCodes = $tied
                ->pluck('journal_code')
                ->filter(fn ($code): bool => $code !== null && $code !== '' && $code !== 'ALL')
                ->unique();

            if ($tied->isNotEmpty() && $tiedCodes->count() === 1
                && ($currentJournal !== null || $contextCode !== null)
                && $tiedCodes->first() === ($currentJournal?->journal_code ?? $contextCode)) {
                $this->answer($message, $tied->first(), $body);

                return;
            }

            if ($handoffReason !== null) {
                $this->handoff($message, $handoffReason);

                return;
            }

            $kind = $this->ambiguity->kind($body);

            if ($kind !== null && ! $this->ambiguity->mentionsJournal($body)) {
                $this->respond($message, $this->ambiguity->clarifyReply($kind));
            } else {
                $this->respond($message, ConversationFlow::clarifyReply());
            }

            return;
        }

        if ($fieldJournals->isNotEmpty()) {
            $this->respond($message, $this->fieldResponse($entries, $journals, $fieldJournals, $body, $scope, $isMultiScope));

            return;
        }

        if ($handoffReason !== null) {
            $this->handoff($message, $handoffReason);

            return;
        }

        $message->update(['is_answered' => false, 'knowledge_base_id' => null]);
        $this->recordFallback($message, $ranked[0]->score ?? null);

        $journalCode = $currentJournal?->journal_code ?? $contextCode;

        if ($journalCode !== null && $journalCode !== '' && $journalCode !== 'ALL') {
            $this->respond($message, ConversationFlow::journalFallbackReply($journalCode));

            return;
        }

        $this->respond($message, $this->fallbackReply($conversation, (string) $message->id));
        $message->update(['is_answered' => false, 'knowledge_base_id' => null]);
    }

    private function safetyReply(string $body): ?string
    {
        $text = TextNormalizer::normalize($body);

        if (preg_match('/\b(?:backdate|tanggal mundur|mundurkan tanggal|undur tanggal|tanggal terbit dimundurkan)\b/u', $text)
            || preg_match('/\btanggal\b.{0,20}\b(?:dimundurkan|mundur|dikembalikan)\b/u', $text)) {
            return 'Soal backdate atau memundurkan tanggal terbit, belum ada kebijakan resmi yang bisa aku pastikan. Aku konfirmasikan dulu ke pengelola jurnal ya, kak.';
        }

        if (preg_match('/\bapc\b.{0,40}\b(?:langsung|otomatis)\b.{0,15}\bterbit\b/u', $text)
            || preg_match('/\b(?:bayar|pembayaran|transfer)\b.{0,30}\bapc\b.{0,40}\bterbit\b/u', $text)) {
            return 'Bayar APC bukan jaminan naskah langsung terbit ya, kak. Naskah tetap lewat review editor dan reviewer. Kalau mau, aku jelaskan alur publikasinya.';
        }

        if (preg_match('/\b(?:kirim|submit|unggah|mengirim)\b.{0,40}\b(?:naskah|artikel|paper|manuskrip)\b.{0,40}\b(?:lewat|via|ke)\s*(?:wa|whatsapp|chat)\b/u', $text)
            || preg_match('/\b(?:lewat|via)\s*(?:wa|whatsapp)\b.{0,40}\b(?:naskah|artikel|paper|manuskrip)\b/u', $text)) {
            return 'Pengiriman naskah lewat WhatsApp belum dijamin diproses ya, kak. Naskah tetap dikirim lewat sistem OJS jurnal yang dituju. Kalau ada kendala, aku arahkan ke kontak pengelola.';
        }

        if (preg_match('/\b(?:jamin|jaminan|dijamin|pasti)\b.{0,30}\b(?:loa|letter of acceptance|terbit|diterima|terima)\b/u', $text)
            || preg_match('/\bloa\b.{0,20}\b(?:minggu|hari|cepat)\b/u', $text)) {
            return 'Aku belum bisa menjanjikan LoA atau waktu terbit ya, kak. Keputusan penerimaan ada di editor dan reviewer. Kalau perlu, aku bantu cek alur review jurnalnya.';
        }

        return null;
    }

    private function lastBotAskedForField(Collection $history): bool
    {
        $lastOutbound = $history->first(fn (Message $message): bool => $message->direction !== 'in');

        if ($lastOutbound === null) {
            return false;
        }

        $body = (string) $lastOutbound->body;

        return str_contains($body, 'Bidang dan judulnya tentang apa')
            || str_contains($body, 'Bidang keilmuan atau topik')
            || str_contains($body, 'Ada judul atau topik khusus');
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
            return "Iyaa kak, betul. Itu jurnal {$code}.";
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

    private function answerCategoryIntent(Message $message, string $body, Collection $entries, ?KnowledgeBase $currentJournal, ?string $contextCode): bool
    {
        $categories = array_values(array_intersect(
            $this->directory->categoryIntent($body),
            ['open_access', 'arsip', 'lisensi', 'similarity', 'jenis_artikel', 'nama_jurnal', 'biaya_internasional', 'template'],
        ));
        $code = $currentJournal?->journal_code ?? $contextCode;

        if ($categories === [] || $code === null || $code === 'ALL') {
            return false;
        }

        $entry = $this->directory->journalEntry($entries, $code, $categories);

        if ($entry === null) {
            return false;
        }

        $this->answer($message, $entry, $body);

        return true;
    }

    private function asksSubmitProcedure(string $body): bool
    {
        $text = TextNormalizer::normalize($body);

        return (bool) preg_match('/\b(?:cara|gimana|bagaimana|langkah)\b.{0,30}\b(?:submit|submission|kirim|unggah|upload)\b/u', $text)
            || (bool) preg_match('/\b(?:submit|submission|kirim|unggah|upload)\b.{0,30}\b(?:cara|gimana|bagaimana|langkah)\b/u', $text);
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
        $recentFallbacks = FallbackQuestion::query()
            ->where('conversation_id', $conversation->id)
            ->where('created_at', '>=', now()->subMinutes(ConversationContext::TTL_MINUTES))
            ->count();

        if ($recentFallbacks >= 3) {
            return ConversationFlow::fallbackEscalationReply();
        }

        if ($conversation->fallback_sent_at !== null
            && $conversation->fallback_sent_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES))) {
            return ConversationFlow::repeatFallbackReply($seed, $conversation->knowledge_scope);
        }

        $conversation->update(['fallback_sent_at' => now()]);

        return ConversationFlow::fallbackReply(
            (string) Setting::get('default_message'),
            $conversation->knowledge_scope,
        );
    }

    private function answerOption(Message $message, int $option, Collection $entries, Collection $journals, Collection $history): void
    {
        $topic = $this->options->topic($option);

        if ($topic === 'daftar_jurnal') {
            if ($journals->isEmpty()) {
                $entry = $entries->firstWhere('category', 'daftar_jurnal');

                if ($entry !== null) {
                    $this->answer($message, $entry, $this->options->query($option));

                    return;
                }

                $this->respond($message, ConversationFlow::clarifyReply());

                return;
            }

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
            $parts = $this->directory->apcListReplyParts($entries, $codes);

            if ($journals->isEmpty()) {
                $entry = $entries->first(fn (KnowledgeBase $item): bool => $item->category === 'apc'
                    && $item->journal_code === 'ALL'
                    && trim((string) $item->answer) !== '');

                if ($entry !== null) {
                    $this->answer($message, $entry, $this->options->query($option));

                    return;
                }
            }

            $this->respondInParts($message, $parts);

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

    private function fieldResponse(
        Collection $entries,
        Collection $journals,
        Collection $matches,
        string $body,
        ?string $scope,
        bool $isMultiScope = false,
    ): string {
        return $scope === InstitutionRouter::WESTSCIENCE || $isMultiScope
            ? $this->directory->titleRecommendationReply($entries, $journals, $matches, $body)
            : $this->directory->fieldReply($matches);
    }

    private function fieldSelectionEntry(Collection $entries, string $body): ?KnowledgeBase
    {
        $candidates = $entries->where('category', 'pemilihan_jurnal')
            ->filter(fn (KnowledgeBase $entry): bool => trim((string) $entry->answer) !== '');

        if ($candidates->isEmpty()) {
            return null;
        }

        $ranked = $this->matcher->rank($body, $candidates);
        $decision = $this->matcher->decide($ranked, max(0.7, (float) Setting::get('match_threshold', 0.6)));

        if ($decision->entry === null || $decision->ambiguous) {
            return null;
        }

        return $decision->entry->entry;
    }

    private function comparisonCodesFromHistory(Collection $history, Collection $journals): array
    {
        $replyParts = [];

        foreach ($history as $item) {
            if ($item->direction === 'in') {
                if ($replyParts !== []) {
                    break;
                }

                continue;
            }

            $replyParts[] = (string) $item->body;
        }

        if ($replyParts === []) {
            return [];
        }

        $reply = implode("\n", array_reverse($replyParts));

        if (! preg_match('/\b(?:bandingkan|membandingkan|perbandingan)\b/iu', $reply)) {
            return [];
        }

        if (preg_match_all('/\b(?:bandingkan|membandingkan)\b/iu', $reply, $matches, PREG_OFFSET_CAPTURE)) {
            $lastMarker = end($matches[0]);
            $reply = substr($reply, $lastMarker[1] + strlen($lastMarker[0]));
        }

        $codes = $this->directory->findJournals($journals, $reply)->pluck('journal_code')->all();

        return count($codes) >= 2 ? array_values(array_unique($codes)) : [];
    }

    private function genericOptionReply(Collection $entries, ?string $topic, ?string $scope = null): ?string
    {
        if ($topic === 'lama_review') {
            $sample = $entries->firstWhere('category', 'lama_review');

            if ($sample === null) {
                return null;
            }

            $institution = InstitutionRouter::scopeLabel($scope);
            $text = preg_replace('/di portal [A-Z0-9]+/u', "di jurnal-jurnal {$institution}", trim((string) $sample->answer)) ?? trim((string) $sample->answer);

            return $text."\n\nKalau mau angka untuk jurnal tertentu, sebut nama jurnalnya, nanti aku cek yang lebih spesifik.";
        }

        if ($topic === 'template') {
            $examples = InstitutionRouter::journalCodeExamples($scope);

            return "Template dan pedoman tiap jurnal beda, kak. Sebut nama jurnalnya ({$examples}), nanti aku kirim link template dan Author Guidelines yang benar. Kalau belum tahu jurnalnya, ceritakan aja bidang artikelnya.";
        }

        return null;
    }

    private function answer(Message $message, KnowledgeBase $entry, string $userMessage, ?bool $includeLink = null): void
    {
        if ($entry->category === 'ringkasan_apc') {
            $scopes = $message->conversation->selected_knowledge_scopes ?? [];
            if ($scopes === [] && $message->conversation->knowledge_scope !== null) {
                $scopes = [$message->conversation->knowledge_scope];
            }
            $entries = $this->activeEntriesForScopes($scopes);
            $direction = $this->directory->priceExtreme($userMessage);
            $parts = $direction !== null
                ? $this->directory->apcRankingReplyParts($entries, $direction)
                : $this->directory->apcListReplyParts($entries);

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
        $reply = $this->contextualizeAnswer($entry, $userMessage, $reply);
        $reply = $this->hedgeUnverified($entry, $reply);

        if ($offerLink) {
            $conversation->update(['link_offered_at' => now()]);
        }

        foreach (Humanizer::parts($reply) as $part) {
            $this->deliver($conversation, $part, 'bot', $entry->id, $includeLink, $message->id);
        }

        $this->updateIncomingDeliveryStatus($message, $entry->id);

        if ($this->handoff->needsHandoff($entry->category)) {
            $this->handoff($message, $this->handoff->reasonForCategory($entry->category));
        }
    }

    private function answerScheduleAndPrice(
        Message $message,
        KnowledgeBase $journal,
        KnowledgeBase $priceEntry,
        ?KnowledgeBase $generalSchedule,
    ): void {
        $reply = $this->directory->journalScheduleReply($journal, $generalSchedule)
            ."\n\n".Humanizer::cleanAnswer((string) $priceEntry->answer);

        $this->respond($message, $reply);
        $message->update(['knowledge_base_id' => $priceEntry->id]);
    }

    /**
     * @param  array<int, string>  $scopes
     */
    private function activeEntriesForScopes(array $scopes): Collection
    {
        return KnowledgeBase::active()
            ->where(function ($query) use ($scopes): void {
                if ($scopes === []) {
                    $query->whereNull('knowledge_scope');

                    return;
                }

                $query->whereIn('knowledge_scope', $scopes)
                    ->orWhereNull('knowledge_scope');
            })
            ->get()
            ->reject(fn (KnowledgeBase $entry): bool => str_starts_with((string) $entry->category, 'sapaan'))
            ->values();
    }

    private function isAwaitingPublisherListSelection(Conversation $conversation, int $messageId): bool
    {
        $lastMessage = $conversation->messages()
            ->where('id', '<', $messageId)
            ->where('created_at', '>=', now()->subMinutes(ConversationContext::TTL_MINUTES))
            ->latest('id')
            ->first();

        return $lastMessage !== null
            && $lastMessage->direction !== 'in'
            && (string) $lastMessage->body === ConversationFlow::publisherListChoiceReply();
    }

    /**
     * @param  array<int, string>  $publishers
     */
    private function respondWithJournalList(Message $message, array $publishers): void
    {
        $scopes = $this->institutions->scopesForPublishers($publishers);
        $scope = count($scopes) === 1 ? $scopes[0] : null;
        $conversation = $message->conversation;
        $conversation->update([
            'selected_knowledge_scopes' => $scopes,
            'knowledge_scope' => $scope,
            'knowledge_scope_confirmed' => $scope !== null,
        ]);

        $entries = $this->activeEntriesForScopes($scopes);
        $journals = $this->directory->journalsForPublishers(
            $this->directory->journals($entries),
            $publishers,
        );

        if ($journals->isEmpty()) {
            $this->respond($message, 'Daftar jurnal untuk penerbit itu belum tersedia di data yang ada. Aku konfirmasi dulu ke tim ya, Kak.');

            return;
        }

        $this->respond($message, $this->directory->journalsReply($journals));
    }

    private function handoff(Message $message, string $reason): void
    {
        $conversation = $message->conversation;

        if ($this->handoff->alreadyHandedOff($conversation)) {
            return;
        }

        foreach (Humanizer::parts(Humanizer::soften($this->handoff->reply($reason))) as $part) {
            $this->deliver($conversation, $part, 'bot', $message->knowledge_base_id, false, $message->id);
        }

        $this->updateIncomingDeliveryStatus($message, $message->knowledge_base_id);
        $conversation->update([
            'handoff_at' => now(),
            'handoff_reason' => $reason,
        ]);
        $conversation->pauseBot();
    }

    private function respond(Message $message, string $text, bool $allowLinks = false): void
    {
        foreach (Humanizer::parts(Humanizer::soften($text)) as $part) {
            $this->deliver($message->conversation, $part, 'bot', null, $allowLinks, $message->id);
        }

        $this->updateIncomingDeliveryStatus($message);
    }

    private function respondInParts(Message $message, array $parts, ?int $knowledgeBaseId = null): void
    {
        foreach ($parts as $part) {
            $this->deliver(
                $message->conversation,
                Humanizer::soften($part),
                'bot',
                $knowledgeBaseId,
                false,
                $message->id,
            );
        }

        $this->updateIncomingDeliveryStatus($message, $knowledgeBaseId);
    }

    private function linkOfferIsRecent(Conversation $conversation): bool
    {
        return $conversation->link_offered_at !== null
            && $conversation->link_offered_at->gte(now()->subMinutes(ConversationContext::TTL_MINUTES));
    }

    private function contextualizeAnswer(KnowledgeBase $entry, string $userMessage, string $reply): string
    {
        if ($entry->source_id === 'KB-2343'
            && preg_match('/\b(?:kepala sekolah|disiplin guru|kepemimpinan sekolah)\b/iu', $userMessage)) {
            return preg_replace(
                '/^Topik kurikulum, kebijakan pendidikan, dan evaluasi pembelajaran/iu',
                'Topik kepemimpinan sekolah, disiplin guru, dan kebijakan pendidikan',
                $reply,
            ) ?? $reply;
        }

        return $reply;
    }

    private function hedgeUnverified(KnowledgeBase $entry, string $reply): string
    {
        $status = (string) $entry->verification_status;

        if (! in_array($status, ['belum_tersedia', 'perlu_konfirmasi'], true)) {
            return $reply;
        }

        if (preg_match('/\b(?:belum|konfirmasi|pastikan|cek ulang|tim)\b/iu', $reply)) {
            return $reply;
        }

        $note = $status === 'belum_tersedia'
            ? 'Catatan: data ini belum tersedia lengkap, jadi aku pastikan dulu ke tim ya, kak.'
            : 'Catatan: info ini masih perlu dikonfirmasi ke pengelola, jadi anggap sebagai arahan awal ya, kak.';

        return trim($reply)."\n\n".$note;
    }

    public function formatAnswer(KnowledgeBase $entry, bool $includeLink = false, string $seed = '', bool $offerLink = false): string
    {
        $code = trim((string) $entry->journal_code);
        $link = trim((string) $entry->link);

        $text = Humanizer::cleanAnswer(trim((string) $entry->answer));
        $text = LinkPolicy::stripUrls($text, $code, (string) $entry->journal_name);

        if ($text === '') {
            $text = $code !== '' && $code !== 'ALL'
                ? 'Detail '.$code.' bisa dilihat di halaman jurnalnya, kak.'
                : 'Bagian mana yang mau dibantu, kak?';
        }

        if ($includeLink && $link !== '') {
            return LinkPolicy::intro($entry->category, $code).' '.$link;
        }

        if ($offerLink && $link !== '') {
            $text .= ' '.LinkPolicy::offer($seed !== '' ? $seed : $code);
        }

        return Humanizer::soften($text);
    }

    public function deliver(
        Conversation $conversation,
        string $text,
        string $sender,
        ?int $knowledgeBaseId = null,
        bool $allowLinks = false,
        ?int $replyToMessageId = null,
    ): Message {
        if ($sender === 'bot') {
            $text = Humanizer::stripEmoji($text);

            if (! $allowLinks) {
                $text = LinkPolicy::stripUrls($text);
            }
        }

        [$status, $error] = $this->sendToGateway($conversation, $text, $sender);

        $message = $conversation->messages()->create([
            'direction' => 'out',
            'sender' => $sender,
            'body' => $text,
            'knowledge_base_id' => $knowledgeBaseId,
            'reply_to_message_id' => $replyToMessageId,
            'processed_at' => now(),
            'status' => $status,
            'error' => $error,
        ]);

        $conversation->update(['last_message_at' => now()]);

        return $message;
    }

    public function retryFailedMessage(Message $message): Message
    {
        if ($message->direction !== 'out' || $message->status !== 'failed') {
            throw new InvalidArgumentException('Hanya pesan keluar yang gagal yang dapat dicoba ulang.');
        }

        $message->loadMissing('conversation');
        [$status, $error] = $this->sendToGateway($message->conversation, (string) $message->body, (string) $message->sender);

        $message->update([
            'status' => $status,
            'error' => $error,
            'processed_at' => now(),
        ]);

        if ($message->reply_to_message_id !== null) {
            $originalMessage = Message::find($message->reply_to_message_id);

            if ($originalMessage !== null) {
                $this->updateIncomingDeliveryStatus($originalMessage, $originalMessage->knowledge_base_id);
            }
        }

        return $message->fresh();
    }

    private function updateIncomingDeliveryStatus(Message $message, ?int $knowledgeBaseId = null): void
    {
        $hasFailedReplies = Message::where('reply_to_message_id', $message->id)
            ->where('status', '!=', 'sent')
            ->exists();

        $message->update([
            'is_answered' => ! $hasFailedReplies,
            'knowledge_base_id' => $knowledgeBaseId,
            'error' => $hasFailedReplies
                ? Message::where('reply_to_message_id', $message->id)->where('status', 'failed')->value('error')
                : null,
        ]);
    }

    /**
     * @return array{0: string, 1: ?string}
     */
    private function sendToGateway(Conversation $conversation, string $text, string $sender): array
    {
        $status = 'sent';
        $error = null;
        $gateway = $this->gateways->driver();
        $recipient = $conversation->recipient();
        $typingStarted = false;

        try {
            if ($sender === 'bot' && $gateway instanceof TypingIndicator) {
                try {
                    $gateway->setTyping($recipient, true);
                    $typingStarted = true;

                    if (config('chatbot.typing_delay', true)) {
                        usleep(TypingDuration::secondsFor($text) * 1_000_000);
                    }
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

        return [$status, $error];
    }
}
