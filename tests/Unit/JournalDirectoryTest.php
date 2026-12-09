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

    public function test_does_not_treat_common_status_words_as_journal_code_typos(): void
    {
        [, $journals] = $this->data();

        $this->assertNull((new JournalDirectory)->findJournalTypo($journals, 'bagaimana cek status naskah saya'));
    }

    public function test_does_not_treat_school_abbreviations_as_journal_code_typos(): void
    {
        [, $journals] = $this->data();

        $this->assertNull((new JournalDirectory)->findJournalTypo(
            $journals,
            'hubungan self efficacy dengan kecemasan ujian siswa SMA',
        ));
    }

    public function test_human_written_research_questions_are_routing_candidates(): void
    {
        $directory = new JournalDirectory;

        foreach ([
            'saya nulis tentang beban kerja dan stres perawat di rumah sakit swasta, tapi ini bukan penelitian klinis. jurnalnya apa?',
            'likuiditas dan leverage terhadap harga saham farmasi di BEI',
            'kepuasan pelanggan terhadap loyalitas di perusahaan manufaktur elektronik',
            'tax avoidance terhadap nilai perusahaan tambang',
            'literasi keuangan terhadap keputusan investasi milenial',
            'media sosial terhadap minat beli produk kecantikan',
            'kuat tekan beton dengan campuran abu sekam padi',
        ] as $message) {
            $this->assertTrue($directory->isRoutingCandidate($message), $message);
        }
    }

    public function test_does_not_mistake_a_research_variable_for_a_publication_fee(): void
    {
        $directory = new JournalDirectory;

        $this->assertFalse($directory->isPriceQuestion('likuiditas dan leverage terhadap harga saham farmasi di BEI'));
        $this->assertFalse($directory->isPriceQuestion('pengaruh harga produk terhadap minat beli'));
        $this->assertTrue($directory->isPriceQuestion('berapa harga jurnal SMB?'));
        $this->assertTrue($directory->isPriceQuestion('berapa biaya publikasi SMB?'));
        $this->assertTrue($directory->isPriceQuestion('kak JMWS fasttrack berapa?'));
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

    public function test_digital_technology_titles_go_to_information_systems_not_community_journals(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'ESISCS',
                'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'April, Agustus, Desember',
                'answer' => 'Sistem informasi dan ilmu komputer: basis data, keamanan data, blockchain, kecerdasan buatan, dan teknologi digital.',
                'keywords' => 'ESISCS, sistem informasi, komputer',
            ]),
            $this->entry([
                'journal_code' => 'EJECS',
                'journal_name' => 'Eastasouth Journal of Economic and Community Services',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'Januari, Mei, September',
                'answer' => 'Pengabdian masyarakat di bidang ekonomi dan bisnis.',
                'keywords' => 'EJECS, masyarakat, teknologi',
            ]),
            $this->entry([
                'journal_code' => 'EJECS',
                'journal_name' => 'Eastasouth Journal of Economic and Community Services',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'answer' => 'Kegiatan pengabdian masyarakat, penyuluhan, dan pemberdayaan.',
                'keywords' => 'masyarakat, teknologi, digital',
            ]),
            $this->entry([
                'journal_code' => 'EJECS',
                'journal_name' => 'Eastasouth Journal of Economic and Community Services',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'answer' => 'Pelatihan masyarakat dan pendampingan UMKM.',
                'keywords' => 'masyarakat, teknologi, digital',
            ]),
        ]);

        $directory = new JournalDirectory;
        $journals = $directory->journals($entries);

        $titles = [
            'Pengaruh Perkembangan Teknologi Digital terhadap Kehidupan Masyarakat',
            'Keamanan Data Pribadi di Tengah Pesatnya Perkembangan Teknologi',
            'Masa Depan Dunia Digital: Inovasi Teknologi yang Mengubah Kehidupan',
            'Teknologi Blockchain dan Masa Depan Transaksi Digital',
            'Pemanfaatan Artificial Intelligence dalam Meningkatkan Produktivitas dan Efisiensi di Era Digital',
        ];

        foreach ($titles as $title) {
            $this->assertTrue($directory->isRoutingCandidate($title), $title);

            $matches = $directory->byField($entries, $journals, $title);

            $this->assertContains('ESISCS', $matches->pluck('journal_code')->all(), $title);
            $this->assertNotContains('EJECS', $matches->pluck('journal_code')->all(), $title);
        }
    }

    public function test_training_title_for_teachers_reaches_community_journals_but_not_hr_titles(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'EJINCS',
                'journal_name' => 'Eastasouth Journal of Innovation and Community Services',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'Februari, Juni, Oktober',
                'answer' => 'Pelatihan, penyuluhan, dan pendampingan teknologi pembelajaran bagi guru dan masyarakat.',
                'keywords' => 'EJINCS, pelatihan, guru, masyarakat',
            ]),
            $this->entry([
                'journal_code' => 'ESLE',
                'journal_name' => 'The Eastasouth Journal of Learning and Educations',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'Maret, Juli, November',
                'answer' => 'Pendidikan dan pembelajaran.',
                'keywords' => 'ESLE, pendidikan, pembelajaran',
            ]),
        ]);

        $directory = new JournalDirectory;
        $journals = $directory->journals($entries);

        $training = $directory->byField($entries, $journals, 'Pelatihan Pemanfaatan Teknologi Pembelajaran bagi Guru');
        $this->assertContains('EJINCS', $training->pluck('journal_code')->all());

        $hr = $directory->byField($entries, $journals, 'Pengaruh Pelatihan terhadap Kinerja Karyawan');
        $this->assertNotContains('EJINCS', $hr->pluck('journal_code')->all());
    }

    public function test_ai_with_audit_context_matches_accounting_not_information_systems(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'ESISCS',
                'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'April, Agustus, Desember',
                'answer' => 'Sistem informasi dan ilmu komputer: basis data, kecerdasan buatan, dan teknologi digital.',
                'keywords' => 'ESISCS, komputer, sistem informasi',
            ]),
            $this->entry([
                'journal_code' => 'ESAF',
                'journal_name' => 'The Eastasouth Accounting and Finance',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'Januari, Mei, September',
                'answer' => 'Akuntansi dan keuangan: audit, pajak, laporan keuangan, dan kinerja perusahaan.',
                'keywords' => 'ESAF, akuntansi, audit',
            ]),
            $this->entry([
                'journal_code' => 'JAKWS',
                'journal_name' => 'Jurnal Akuntansi dan Keuangan West Science',
                'portal' => 'Westscience Press',
                'category' => 'profil',
                'answer' => 'Akuntansi dan keuangan: audit, pajak, dan pelaporan.',
                'keywords' => 'JAKWS, akuntansi, audit',
            ]),
        ]);

        $directory = new JournalDirectory;
        $journals = $directory->journals($entries);
        $matches = $directory->byField($entries, $journals, 'Pengaruh Kecerdasan Buatan terhadap Kinerja Audit Internal');

        $this->assertContains('ESAF', $matches->pluck('journal_code')->all());
        $this->assertNotSame('ESISCS', $matches->first()->journal_code);
    }

    public function test_community_journal_is_kept_when_the_title_is_about_pengabdian(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'EJECS',
                'journal_name' => 'Eastasouth Journal of Economic and Community Services',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'fokus_scope',
                'months' => 'Januari, Mei, September',
                'answer' => 'Pengabdian masyarakat di bidang ekonomi dan bisnis.',
                'keywords' => 'EJECS, pengabdian masyarakat',
            ]),
            $this->entry([
                'journal_code' => 'WSBM',
                'journal_name' => 'West Science Business and Management',
                'portal' => 'Westscience Press',
                'category' => 'profil',
                'answer' => 'Bisnis dan manajemen.',
                'keywords' => 'bisnis, manajemen',
            ]),
        ]);

        $directory = new JournalDirectory;
        $journals = $directory->journals($entries);
        $matches = $directory->byField($entries, $journals, 'pengabdian masyarakat tentang pemberdayaan UMKM');

        $this->assertContains('EJECS', $matches->pluck('journal_code')->all());
    }

    public function test_asks_for_a_title_before_recommending_from_a_broad_field(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'WSBM',
                'journal_name' => 'West Science Business and Management',
                'portal' => 'Westscience Press',
                'category' => 'profil',
                'answer' => 'WSBM berfokus pada bisnis dan manajemen.',
                'keywords' => 'bisnis, manajemen, pemasaran, sumber daya manusia',
            ]),
            $this->entry([
                'journal_code' => 'JAKWS',
                'journal_name' => 'Jurnal Akuntansi dan Keuangan West Science',
                'portal' => 'Westscience Press',
                'category' => 'profil',
                'answer' => 'JAKWS berfokus pada akuntansi dan keuangan.',
                'keywords' => 'akuntansi, keuangan, pajak, audit',
            ]),
        ]);
        $directory = new JournalDirectory;
        $journals = $directory->journals($entries);
        $matches = $directory->byField($entries, $journals, 'pemasaran digital');

        $this->assertSame(['WSBM'], $matches->pluck('journal_code')->all());
        $this->assertStringContainsString(
            'Ada judul atau topik khusus?',
            $directory->titleRecommendationReply($entries, $journals, $matches),
        );
        $this->assertStringContainsString(
            'Untuk topik itu, WSBM paling pas',
            $directory->titleRecommendationReply(
                $entries,
                $journals,
                $matches,
                'The influence of digital marketing on small business performance in Indonesia',
            ),
        );
    }

    public function test_recognizes_long_topic_titles_without_a_title_keyword(): void
    {
        $directory = new JournalDirectory;

        $this->assertTrue($directory->isArticleTitle(
            'inflation targeting and exchange rate volatility in emerging markets',
        ));
        $this->assertFalse($directory->isArticleTitle(
            'bagaimana cara mengirim artikel ke jurnal yang sesuai dengan topik saya',
        ));
        $this->assertFalse($directory->isArticleTitle('coba bandingkan dengan SHH dan WSLHR kak'));
        $this->assertTrue($directory->isFieldOnly('ekonomi kewirausahaan dan bisnis'));
    }

    public function test_applies_topic_aliases_when_matching_journal_profiles(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'JEKWS',
                'journal_name' => 'Jurnal Ekonomi dan Kewirausahaan West Science',
                'portal' => 'Westscience Press',
                'category' => 'profil',
                'answer' => 'JEKWS berfokus pada ekonomi dan kewirausahaan.',
                'keywords' => 'ekonomi, kewirausahaan, bisnis, usaha, keuangan',
            ]),
            $this->entry([
                'journal_code' => 'WSSHS',
                'journal_name' => 'West Science Social and Humanities Studies',
                'portal' => 'Westscience Press',
                'category' => 'profil',
                'answer' => 'WSSHS berfokus pada sosial dan humaniora.',
                'keywords' => 'sosial, humaniora, budaya, pendidikan, masyarakat',
            ]),
        ]);
        $directory = new JournalDirectory;
        $journals = $directory->journals($entries);

        $economics = $directory->byField($entries, $journals, 'inflation targeting and exchange rate volatility in emerging markets');
        $media = $directory->byField($entries, $journals, 'analisis wacana kritis pada pemberitaan pemilu di media daring');

        $this->assertSame(['JEKWS'], $economics->pluck('journal_code')->all());
        $this->assertSame(['WSSHS'], $media->pluck('journal_code')->all());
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

    public function test_comparison_keeps_unknown_language_clean_and_url_free(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'SAK',
                'journal_name' => 'Sanskara Akuntansi dan Keuangan',
                'portal' => 'Sanskara Journals',
                'category' => 'profil',
                'months' => 'Januari, Mei, September',
                'answer' => 'Profil SAK.',
            ]),
            $this->entry([
                'journal_code' => 'SAK',
                'journal_name' => 'Sanskara Akuntansi dan Keuangan',
                'portal' => 'Sanskara Journals',
                'category' => 'bahasa',
                'months' => 'Januari, Mei, September',
                'answer' => 'Hmm, SAK belum menyebut tegas bahasa naskahnya kak. Boleh cek halaman ini ya: https://sj.eastasouth-institute.com/index.php/sak/about/submissions. Saya cek dulu juga, nanti saya kabari.',
            ]),
            $this->entry([
                'journal_code' => 'SEK',
                'journal_name' => 'Sanskara Ekonomi dan Kewirausahaan',
                'portal' => 'Sanskara Journals',
                'category' => 'profil',
                'months' => 'Februari, Juni, Oktober',
                'answer' => 'Profil SEK.',
            ]),
            $this->entry([
                'journal_code' => 'SEK',
                'journal_name' => 'Sanskara Ekonomi dan Kewirausahaan',
                'portal' => 'Sanskara Journals',
                'category' => 'bahasa',
                'months' => 'Februari, Juni, Oktober',
                'answer' => 'Bahasa naskah yang disebutkan untuk SEK: Bahasa Indonesia. Ikuti instruksi template jurnalnya.',
            ]),
        ]);

        $journals = (new JournalDirectory)->journals($entries);
        $reply = (new JournalDirectory)->comparisonReply($entries, $journals, ['SAK', 'SEK']);

        $this->assertStringContainsString('Bahasa: belum tercatat', $reply);
        $this->assertStringContainsString('Bahasa: Indonesia', $reply);
        $this->assertStringNotContainsString('http', $reply);
        $this->assertStringNotContainsString('eastasouth-institute.com', $reply);
        $this->assertStringNotContainsString('Bahasa.eastasouth', $reply);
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
        $this->assertStringContainsString('Nominal bisa berubah', $parts[2]);
    }

    public function test_detects_schedule_questions(): void
    {
        $directory = new JournalDirectory;

        $this->assertTrue($directory->isScheduleQuestion('kapan terbitnya?'));
        $this->assertTrue($directory->isScheduleQuestion('jadwal penerbitan jurnal'));
        $this->assertTrue($directory->isScheduleQuestion('jadwal publish JPKWS beserta harganya'));
        $this->assertTrue($directory->isScheduleQuestion('spp edisi bulan apa'));
        $this->assertFalse($directory->isScheduleQuestion('di mana melihat volume dan nomor terbit sak'));
        $this->assertFalse($directory->isScheduleQuestion('berapa biaya terbit'));
        $this->assertFalse($directory->isScheduleQuestion('kapan pembayaran dilakukan'));
        $this->assertFalse($directory->isScheduleQuestion('berapa lama review'));
    }

    public function test_category_intent_recognises_real_phrasings_and_typos(): void
    {
        $directory = new JournalDirectory;

        $this->assertContains('open_access', $directory->categoryIntent('esle bisa dibaca gratis ga'));
        $this->assertNotContains('apc', $directory->categoryIntent('esle bisa dibaca gratis ga'));
        $this->assertContains('bulan_terbit', $directory->categoryIntent('spp edisi bulan apa'));
        $this->assertContains('arsip', $directory->categoryIntent('di mana melihat volume dan nomor terbit sak'));
        $this->assertContains('similarity', $directory->categoryIntent('batas turniitn esle berapa persen'));
        $this->assertContains('similarity', $directory->categoryIntent('batas tunritin esee berapa persen'));
        $this->assertContains('similarity', $directory->categoryIntent('batas turintin esaf berapa persen'));
        $this->assertNotContains('similarity', $directory->categoryIntent('apakah harga akan turun'));
        $this->assertContains('lisensi', $directory->categoryIntent('lisnesi atrikel esle apa'));
        $this->assertSame('jenis_artikel', $directory->categoryIntent('esssh nerima review article ga')[0]);
        $this->assertSame('nama_jurnal', $directory->categoryIntent('spp kepanjangannya apa')[0]);
        $this->assertSame('biaya_internasional', $directory->categoryIntent('apakah ada biaya khusus penulis luar negeri di spp')[0]);
        $this->assertContains('template', $directory->categoryIntent('spp ada tmeplate ga kak'));
        $this->assertContains('nama_jurnal', $directory->categoryIntent('ejecs kpeanjangannya apa'));
        $this->assertContains('nama_jurnal', $directory->categoryIntent('spp singktaan dari apa'));
        $this->assertNotContains('nama_jurnal', $directory->categoryIntent('berapa panjang naskah maksimal spp'));
        $this->assertSame('eissn', $directory->categoryIntent('e-ISSN SMB berapa?')[0]);
        $this->assertSame('pissn', $directory->categoryIntent('p-ISSN SMB berapa?')[0]);
    }

    public function test_journal_schedule_reply_uses_months_from_data(): void
    {
        [, $journals] = $this->data();
        $eslhr = $journals->firstWhere('journal_code', 'ESLHR');

        $reply = (new JournalDirectory)->journalScheduleReply($eslhr);

        $this->assertStringContainsString('Jadwal terbit jurnal ESLHR', $reply);
        $this->assertStringContainsString('Februari, Juni, Oktober', $reply);
    }

    public function test_journal_schedule_reply_uses_general_monthly_schedule_when_no_journal_months_are_recorded(): void
    {
        $journal = $this->entry([
            'journal_code' => 'JPKWS',
            'journal_name' => 'Jurnal Psikologi dan Konseling West Science',
            'months' => null,
        ]);
        $generalSchedule = $this->entry([
            'category' => 'waktu_terbit',
            'answer' => 'Kami ada jadwal terbitan tiap bulan. Untuk layanan reguler, artikel terbit paling lambat di akhir bulan terbitan. Untuk jadwal dan kuota terdekat di jurnal kakak, saya cek dulu ke tim.',
        ]);

        $reply = (new JournalDirectory)->journalScheduleReply($journal, $generalSchedule);

        $this->assertStringContainsString('Jadwal terbit jurnal JPKWS', $reply);
        $this->assertStringContainsString('tersedia setiap bulan', $reply);
        $this->assertStringContainsString('paling lambat pada akhir bulan edisi', $reply);
        $this->assertStringContainsString('perlu dikonfirmasi ke tim', $reply);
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

        $this->assertStringContainsString('Jadwal terbit 3 jurnal', $reply);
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
        $this->assertStringContainsString('Kalau kamu kirim judul', $reply);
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

        $this->assertStringContainsString('Jurnal yang bisa kakak pilih ada 3', $reply);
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
            'kak ada jurnal apa aja',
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

    public function test_parses_decimal_usd_prices_without_inflating_them(): void
    {
        $entries = collect([
            $this->entry([
                'journal_code' => 'ESISCS',
                'journal_name' => 'The Eastasouth Journal of Information System and Computer Science',
                'portal' => 'Eastasouth Scientific Journals',
                'category' => 'apc',
                'answer' => 'APC: USD 30.50.',
            ]),
        ]);

        $reply = implode("\n\n", (new JournalDirectory)->apcRankingReplyParts($entries, 'asc'));

        $this->assertStringContainsString('USD 30,50', $reply);
        $this->assertStringNotContainsString('USD 3.050', $reply);
    }

    public function test_recognises_all_sinta_levels_and_non_sinta_searches(): void
    {
        $directory = new JournalDirectory;

        foreach ([1, 2, 3, 4, 5, 6] as $level) {
            $this->assertSame('SINTA '.$level, $directory->requestedSintaRank('jurnal sinta '.$level));
            $this->assertTrue($directory->isSintaJournalSearch('jurnal sinta '.$level));
            $this->assertTrue($directory->isSintaListRequest('sebutkan aja sinta '.$level.' apa aja'));
        }

        $this->assertSame('Non Sinta', $directory->requestedSintaRank('ada jurnal non sinta?'));
        $this->assertSame('Non Sinta', $directory->requestedSintaRank('jurnal non-sinta'));
        $this->assertTrue($directory->isSintaJournalSearch('jurnal non sinta'));
        $this->assertTrue($directory->isSintaListRequest('sebutkan aja non sinta apa aja'));
        $this->assertFalse($directory->isSintaListRequest('jurnal sinta 4'));
    }

    public function test_detects_title_cased_article_titles(): void
    {
        $directory = new JournalDirectory;

        $this->assertTrue($directory->isTitleCased(
            'Ancaman Cybercrime dan Pentingnya Literasi Keamanan Digital',
        ));
        $this->assertTrue($directory->isTitleCased(
            'The Influence of Digital Marketing on Small Business Performance',
        ));
        $this->assertFalse($directory->isTitleCased(
            'naskah saya sudah saya kirim minggu lalu tapi belum ada kabar',
        ));
        $this->assertFalse($directory->isTitleCased('Ancaman cybercrime dan pentingnya literasi'));
    }

    public function test_flags_conversational_categories_that_must_not_answer_titles(): void
    {
        $directory = new JournalDirectory;

        $this->assertTrue($directory->isConversationalCategory('urgent'));
        $this->assertTrue($directory->isConversationalCategory('sapaan_pagi'));
        $this->assertTrue($directory->isConversationalCategory('wa_curhat'));
        $this->assertFalse($directory->isConversationalCategory('fokus_scope'));
        $this->assertFalse($directory->isConversationalCategory('keluhan_lama'));
        $this->assertFalse($directory->isConversationalCategory(null));
    }
}
