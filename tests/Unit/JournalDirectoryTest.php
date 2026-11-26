<?php

namespace Tests\Unit;

use App\Models\KnowledgeBase;
use App\Services\Chatbot\JournalDirectory;
use PHPUnit\Framework\TestCase;

class JournalDirectoryTest extends TestCase
{
    private function entry(array $attributes): KnowledgeBase
    {
        return new KnowledgeBase($attributes);
    }

    private function data(): array
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'ESLHR',
                'journal_name' => 'The Easta Journal Law and Human Rights',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'Februari, Juni, Oktober',
                'answer' => 'Ilmu hukum dan hak asasi manusia.',
                'keywords' => 'ESLHR, hukum',
            ]),
            $this->entry([
                'journal_code' => 'ESLHR',
                'journal_name' => 'The Easta Journal Law and Human Rights',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'profil',
                'months' => 'Februari, Juni, Oktober',
                'answer' => 'Profil ESLHR.',
                'keywords' => 'ESLHR',
            ]),
            $this->entry([
                'journal_code' => 'ESMB',
                'journal_name' => 'The Eastasouth Management and Business',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'Januari, Mei, September',
                'answer' => 'Manajemen dan bisnis.',
                'keywords' => 'ESMB, manajemen',
            ]),
            $this->entry([
                'journal_code' => 'SMB',
                'journal_name' => 'Sanskara Manajemen dan Bisnis',
                'portal' => 'Sanskara Journals',
                'category' => 'fokus_scope',
                'months' => 'Februari, Juni, Oktober',
                'answer' => 'Manajemen, bisnis, dan kewirausahaan.',
                'keywords' => 'SMB, manajemen',
            ]),
        ]);

        $directory = new JournalDirectory;

        return [$entries, $directory->journals($entries)];
    }

    public function test_detects_month_names_and_numbers(): void
    {
        $directory = new JournalDirectory;

        $this->assertSame('Februari', $directory->detectMonth('jurnal di bulan februari'));
        $this->assertSame('Juni', $directory->detectMonth('bulan 6 ada terbit apa?'));
        $this->assertSame('Oktober', $directory->detectMonth('edisi okt'));
        $this->assertNull($directory->detectMonth('berapa biaya publikasi'));
    }

    public function test_lists_journals_publishing_in_a_month(): void
    {
        [, $journals] = $this->data();

        $reply = (new JournalDirectory)->monthReply($journals, 'Februari');

        $this->assertStringContainsString('Februari', $reply);
        $this->assertStringContainsString('ESLHR', $reply);
        $this->assertStringContainsString('SMB', $reply);
        $this->assertStringNotContainsString('ESMB', $reply);
    }

    public function test_matches_journals_by_field(): void
    {
        [$entries, $journals] = $this->data();

        $matches = (new JournalDirectory)->byField($entries, $journals, 'ada jurnal tentang manajemen?');

        $this->assertEqualsCanonicalizing(['ESMB', 'SMB'], $matches->pluck('journal_code')->all());
    }

    public function test_detects_a_one_character_journal_code_typo_and_corrects_it(): void
    {
        [, $journals] = $this->data();
        $directory = new JournalDirectory;
        $typo = $directory->findJournalTypo($journals, 'berapa biaya smv?');

        $this->assertNotNull($typo);
        $this->assertSame('SMB', $typo['journal']->journal_code);
        $this->assertSame(
            'berapa biaya SMB?',
            $directory->replaceJournalTypo('berapa biaya smv?', $typo['typo'], 'SMB'),
        );
    }

    public function test_does_not_treat_common_words_as_journal_code_typos(): void
    {
        [, $journals] = $this->data();

        $this->assertNull((new JournalDirectory)->findJournalTypo($journals, 'saya mau tanya'));
    }

    public function test_scope_word_does_not_match_every_journal(): void
    {
        [$entries, $journals] = $this->data();

        $matches = (new JournalDirectory)->byField(
            $entries,
            $journals,
            'Halo, apa ada jurnal scope manajemen dan kapan terbitnya',
        );

        $this->assertEqualsCanonicalizing(['ESMB', 'SMB'], $matches->pluck('journal_code')->all());
    }

    public function test_matches_short_topic_tokens_like_ai(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'ESISCS',
                'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'April, Agustus, Desember',
                'answer' => 'Sistem informasi dan ilmu komputer: basis data, e-commerce, BI, cybersecurity, HCI, AI/ML, visi komputer.',
                'keywords' => 'ESISCS, kecerdasan buatan',
            ]),
        ]);

        $journals = (new JournalDirectory)->journals($entries);
        $matches = (new JournalDirectory)->byField($entries, $journals, 'jurnal tentang AI');

        $this->assertSame(['ESISCS'], $matches->pluck('journal_code')->all());
    }

    public function test_lists_field_journals_for_a_given_month(): void
    {
        [$entries, $journals] = $this->data();

        $matches = (new JournalDirectory)->byField($entries, $journals, 'jurnal manajemen');
        $reply = (new JournalDirectory)->fieldMonthReply($matches, 'Februari');

        $this->assertStringContainsString('SMB', $reply);
        $this->assertStringContainsString('Februari, Juni, Oktober', $reply);
        $this->assertStringNotContainsString('ESMB', $reply);
    }

    public function test_field_reply_includes_publishing_months(): void
    {
        [$entries, $journals] = $this->data();

        $matches = (new JournalDirectory)->byField($entries, $journals, 'jurnal manajemen');
        $reply = (new JournalDirectory)->fieldReply($matches);

        $this->assertStringContainsString('terbit: Januari, Mei, September', $reply);
        $this->assertStringContainsString('terbit: Februari, Juni, Oktober', $reply);
    }

    public function test_apc_list_is_split_into_separate_messages_by_portal(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'ESLHR',
                'journal_name' => 'The Easta Journal Law and Human Rights',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'apc',
                'answer' => 'APC: Rp 500.000.',
            ]),
            $this->entry([
                'journal_code' => 'SMB',
                'journal_name' => 'Sanskara Manajemen dan Bisnis',
                'portal' => 'Sanskara Journals',
                'category' => 'apc',
                'answer' => 'APC: Rp 750.000.',
            ]),
            $this->entry([
                'journal_code' => 'EJECS',
                'journal_name' => 'Eastasouth Journal of Effective Community Services',
                'portal' => 'Eastasouth Journals of Community Service',
                'category' => 'apc',
                'answer' => 'APC: Rp 250.000.',
            ]),
        ]);

        $parts = (new JournalDirectory)->apcListReplyParts($entries);

        $this->assertCount(3, $parts);
        $this->assertStringContainsString('ESLHR — The Easta Journal', $parts[0]);
        $this->assertStringNotContainsString('SMB —', $parts[0]);
        $this->assertStringContainsString('SMB — Sanskara Manajemen dan Bisnis', $parts[1]);
        $this->assertStringContainsString('EJECS — Eastasouth Journal', $parts[2]);
        $this->assertStringContainsString('Nominal dapat berubah', $parts[2]);
    }

    public function test_detects_schedule_questions(): void
    {
        $directory = new JournalDirectory;

        $this->assertTrue($directory->isScheduleQuestion('kapan terbitnya?'));
        $this->assertTrue($directory->isScheduleQuestion('jadwal penerbitan jurnal'));
        $this->assertFalse($directory->isScheduleQuestion('berapa biaya terbit'));
        $this->assertFalse($directory->isScheduleQuestion('berapa lama review'));
    }

    public function test_journal_schedule_reply_uses_months_from_data(): void
    {
        [, $journals] = $this->data();
        $eslhr = $journals->firstWhere('journal_code', 'ESLHR');

        $reply = (new JournalDirectory)->journalScheduleReply($eslhr);

        $this->assertStringContainsString('Jadwal terbit jurnal ESLHR', $reply);
        $this->assertStringContainsString('Februari, Juni, Oktober', $reply);
    }

    public function test_focus_question_is_not_treated_as_a_journal_only_question(): void
    {
        [, $journals] = $this->data();
        $eslhr = $journals->firstWhere('journal_code', 'ESLHR');

        $this->assertFalse((new JournalDirectory)->isJournalOnly('apa fokus dan scope jurnal ESLHR', $eslhr));
        $this->assertTrue((new JournalDirectory)->isJournalOnly('apa itu jurnal ESLHR', $eslhr));
    }

    public function test_schedule_reply_lists_every_journal_with_months(): void
    {
        [, $journals] = $this->data();

        $reply = (new JournalDirectory)->scheduleReply($journals);

        $this->assertStringContainsString('Jadwal terbit 3 jurnal Eastasouth', $reply);
        $this->assertStringContainsString('ESLHR — The Easta Journal Law and Human Rights: Februari, Juni, Oktober', $reply);
        $this->assertStringContainsString('ESMB — The Eastasouth Management and Business: Januari, Mei, September', $reply);
        $this->assertStringContainsString('SMB — Sanskara Manajemen dan Bisnis: Februari, Juni, Oktober', $reply);
    }

    public function test_field_reply_is_written_in_the_admin_persona(): void
    {
        [$entries, $journals] = $this->data();

        $matches = (new JournalDirectory)->byField($entries, $journals, 'ada jurnal tentang manajemen?');
        $reply = (new JournalDirectory)->fieldReply($matches);

        $this->assertStringContainsString('Untuk bidang itu', $reply);
        $this->assertStringContainsString('Kalau Kak kirim judul', $reply);
        $this->assertStringNotContainsString('Kalau Kakak kirim judul', $reply);
    }

    public function test_detects_journal_only_message(): void
    {
        [, $journals] = $this->data();
        $eslhr = $journals->firstWhere('journal_code', 'ESLHR');
        $directory = new JournalDirectory;

        $this->assertTrue($directory->isJournalOnly('apa itu ESLHR', $eslhr));
        $this->assertFalse($directory->isJournalOnly('berapa biaya ESLHR', $eslhr));
    }

    public function test_finds_journal_code_in_message(): void
    {
        [, $journals] = $this->data();

        $this->assertSame('ESMB', (new JournalDirectory)->findJournal($journals, 'jurnal esmb itu apa')?->journal_code);
        $this->assertNull((new JournalDirectory)->findJournal($journals, 'berapa biaya publikasi'));
    }

    public function test_detects_p_issn_and_e_issn_separately(): void
    {
        $directory = new JournalDirectory;

        $this->assertSame(['pissn'], $directory->issnCategories('Berapa p-ISSN jurnal ESLHR?'));
        $this->assertSame(['eissn'], $directory->issnCategories('e-ISSN ESLHR berapa?'));
        $this->assertSame(['eissn'], $directory->issnCategories('issn online ESLHR'));
        $this->assertSame(['pissn'], $directory->issnCategories('ISSN cetak ESLHR'));
        $this->assertSame(['pissn', 'eissn'], $directory->issnCategories('berapa ISSN ESLHR?'));
        $this->assertSame([], $directory->issnCategories('berapa biaya publikasi?'));
    }

    public function test_understands_short_language_answers(): void
    {
        $directory = new JournalDirectory;

        $this->assertSame('indonesia', $directory->languageChoice('indo kak'));
        $this->assertSame('indonesia', $directory->languageChoice('bhs indo'));
        $this->assertSame('inggris', $directory->languageChoice('b.ing'));
        $this->assertSame('keduanya', $directory->languageChoice('indonesia atau inggris'));
        $this->assertNull($directory->languageChoice('jurnal bahasa indonesia apa aja'));
    }

    public function test_detects_cheapest_and_most_expensive_questions(): void
    {
        $directory = new JournalDirectory;

        $this->assertSame('asc', $directory->priceExtreme('jurnal apa yang apc nya paling murah?'));
        $this->assertSame('asc', $directory->priceExtreme('ada jurnal yang murah ga kak?'));
        $this->assertSame('desc', $directory->priceExtreme('Yang termahal yang mana kak?'));
        $this->assertNull($directory->priceExtreme('Wah mahal ya'));
    }

    public function test_apc_ranking_orders_by_price_and_keeps_usd_separate(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'ESLHR',
                'journal_name' => 'The Easta Journal Law and Human Rights',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'apc',
                'answer' => 'APC: Rp 500.000.',
            ]),
            $this->entry([
                'journal_code' => 'SMB',
                'journal_name' => 'Sanskara Manajemen dan Bisnis',
                'portal' => 'Sanskara Journals',
                'category' => 'apc',
                'answer' => 'APC: Rp 750.000.',
            ]),
            $this->entry([
                'journal_code' => 'EJECS',
                'journal_name' => 'Eastasouth Journal of Effective Community Services',
                'portal' => 'Eastasouth Journals of Community Service',
                'category' => 'apc',
                'answer' => 'APC: Rp 250.000.',
            ]),
            $this->entry([
                'journal_code' => 'ESISCS',
                'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'apc',
                'answer' => 'APC: USD 30.',
            ]),
        ]);

        $directory = new JournalDirectory;
        $asc = implode("\n\n", $directory->apcRankingReplyParts($entries, 'asc'));

        $this->assertStringContainsString('paling murah EJECS (Rp 250.000)', $asc);
        $this->assertLessThan(strpos($asc, 'SMB —'), strpos($asc, 'EJECS —'));
        $this->assertLessThan(strpos($asc, 'SMB —'), strpos($asc, 'ESLHR —'));
        $this->assertStringContainsString('Pakai USD', $asc);
        $this->assertStringContainsString('ESISCS', $asc);
        $this->assertStringContainsString('USD 30', $asc);

        $desc = implode("\n\n", $directory->apcRankingReplyParts($entries, 'desc'));

        $this->assertStringContainsString('paling mahal SMB (Rp 750.000)', $desc);
        $this->assertLessThan(strpos($desc, 'ESLHR —'), strpos($desc, 'SMB —'));
        $this->assertLessThan(strpos($desc, 'EJECS —'), strpos($desc, 'ESLHR —'));
    }

    public function test_journal_directory_reply_groups_journals_and_shows_portal_counts(): void
    {
        [, $journals] = $this->data();

        $reply = (new JournalDirectory)->journalsReply($journals);

        $this->assertStringContainsString('Total ada 3 jurnal Eastasouth di tiga portal OJS', $reply);
        $this->assertStringContainsString('Eastasouth Scientific Journals (2 jurnal)', $reply);
        $this->assertStringContainsString('Sanskara Journals (1 jurnal)', $reply);
        $this->assertStringContainsString('ESLHR — The Easta Journal Law and Human Rights', $reply);
        $this->assertStringContainsString('ESMB — The Eastasouth Management and Business', $reply);
        $this->assertStringContainsString('SMB — Sanskara Manajemen dan Bisnis', $reply);
    }

    public function test_recognises_many_ways_to_ask_for_the_journal_list(): void
    {
        $directory = new JournalDirectory;

        foreach ([
            'daftar jurnalnya apa aja',
            'jurnalnya apa aja kak',
            'sebutkan jurnalnya',
            'list jurnalnya dong',
            'yang 17 jurnal itu ada listnya?',
            'jurnal apa saja yang ada?',
        ] as $message) {
            $this->assertTrue($directory->isAllJournalsQuestion($message), $message);
        }

        $this->assertFalse($directory->isAllJournalsQuestion('daftar jurnal sinta dong'));
        $this->assertFalse($directory->isAllJournalsQuestion('ada berapa jurnal di eastasouth?'));
    }

    public function test_recognises_short_journal_list_follow_ups(): void
    {
        $directory = new JournalDirectory;

        foreach ([
            'coba sebutkan',
            'sebutkan',
            'iya kak sebutkan',
            'sebutkan jurnalnya',
            'ada listnya?',
        ] as $message) {
            $this->assertTrue($directory->isJournalListFollowUp($message), $message);
        }

        $this->assertFalse($directory->isJournalListFollowUp('berapa biaya publikasi?'));
    }
}
