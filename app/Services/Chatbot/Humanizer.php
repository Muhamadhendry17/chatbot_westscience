<?php

namespace App\Services\Chatbot;

final class Humanizer
{
    private const MONTHS = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    private const REWRITES = [
        ['~^Keempat jurnal pengabdian \(([^)]+)\) berada di portal ([^.]+?) dan scope-nya sama: (.+?); ([A-Z0-9]+) menekankan pengabdian melalui inovasi\.~u', 'Keempat jurnal pengabdian ini ($1) ada di portal $2. Cakupannya sama: $3. Bedanya, $4 lebih menonjolkan pengabdian lewat inovasi.'],
        ['~Perbedaannya ada di jadwal terbit dan APC\.~u', 'Untuk jadwal terbit dan APC, ini rinciannya:'],
        ['~Menurut data (?:saya|kami)(?: yang ada)?:\s*~iu', ''],
        ['~Biaya dan jadwal bisa berubah, jadi verifikasi lagi di halaman jurnal sebelum membayar\.~u', 'Biaya dan jadwal bisa berubah, jadi cek lagi di halaman jurnal sebelum bayar.'],
        ['~Bahasa naskah belum tertulis tegas, jadi saya konfirmasi ke pengelola\.~u', 'Untuk bahasa naskahnya, aku belum bisa memastikan, jadi sebaiknya tanyakan langsung ke pengelola jurnal.'],
        ['~Yang dilihat adalah topik atau variabel utama naskah, bukan objek atau lokasi penelitiannya\.~u', 'Yang jadi patokan itu topik atau variabel utamanya, bukan objek atau lokasi penelitiannya.'],
        ['~^Biaya publikasi \(APC\) ([A-Z0-9]+) menurut [^\n:]{0,90}:\s*(Rp\s?[\d.,]+|USD\s?[\d.,]+)\.\s*Besaran dapat berubah.*$~su', 'Biaya publikasi (APC) $1: $2.'],
        ['~^(e-ISSN) ([A-Z0-9-]+) yang tercantum dalam sumber resmi:\s*~u', '$1 $2: '],
        ['~^(p-ISSN) ([A-Z0-9-]+) menurut halaman resmi jurnal:\s*~u', '$1 $2: '],
        ['~^Pengumuman di (?:situs|halaman) resmi ([A-Z0-9]+) menyebut akreditasi (SINTA\s?\d+)\.\s*Ini merujuk.*$~su', '$1 sudah terakreditasi $2.'],
        ['~^Bidang (.+?) termasuk area yang berhubungan dengan fokus dan scope ([A-Z0-9]+) \(([^)]+)\)\.\s*Tetap periksa.*$~su', 'Bidang $1 masuk ke fokus dan scope $2 ($3).'],
        ['~^Artikel yang berpotensi sesuai dengan ([A-Z0-9]+) adalah artikel ilmiah atau penelitian sesuai fokus jurnal yang substansinya mencakup (.+?)\.\s*Kesesuaian akhir.*$~su', 'Artikel yang cocok untuk $1 adalah artikel ilmiah atau penelitian yang membahas $2.'],
        ['~^Artikel yang berpotensi sesuai dengan ([A-Z0-9]+) adalah artikel pengabdian kepada masyarakat yang substansinya mencakup (?:[Pp]engabdian kepada masyarakat pada )?(.+?)\.\s*Kesesuaian akhir.*$~su', 'Artikel yang cocok untuk $1: artikel pengabdian ke masyarakat. Cakupannya $2.'],
        ['~^([A-Z0-9]+) menggunakan proses peer review double-blind; penulis dan reviewer tidak saling mengetahui identitas sebagaimana dijelaskan pada kebijakan review jurnal\.$~u', '$1 memakai double-blind peer review, jadi penulis dan reviewer tidak saling tahu identitasnya.'],
        ['~^Kebijakan editorial ([A-Z0-9]+) menjelaskan penilaian naskah oleh reviewer sebelum artikel dinyatakan diterima\. Jurnal menggunakan dua reviewer independen dan double-blind review, sesuai kebijakan editorial\.$~u', 'Setiap naskah $1 dinilai dua reviewer independen dengan double-blind review.'],
        ['~^Kebijakan editorial ([A-Z0-9]+) menjelaskan penilaian naskah oleh reviewer sebelum artikel dinyatakan diterima\. Detail metode dan jumlah reviewer mengikuti editorial policy jurnal\.$~u', 'Naskah $1 dinilai reviewer sebelum diputuskan diterima.'],
        ['~^Kebijakan editorial seri Sanskara menyebut proses review dapat berlangsung sekitar (.+?); ini estimasi, bukan jaminan\..*$~su', 'Proses review biasanya sekitar $1.'],
        ['~^Keterangan proses review di portal ([A-Z0-9]+) mencantumkan perkiraan peninjauan rata-rata sekitar (.+?) dan publikasi sekitar (.+?)\.\s*Angka ini perkiraan.*$~su', 'Review di $1 biasanya sekitar $2, publikasi sekitar $3.'],
        ['~^Durasi review yang pasti belum dapat dikonfirmasi.*$~su', 'Durasi review tergantung antrean reviewer masing-masing jurnal. Status naskah bisa dipantau di OJS.'],
        ['~^Kebijakan editorial ([A-Z0-9]+) menerapkan pemeriksaan plagiarisme/Turnitin dengan acuan kemiripan sekitar (.+?)\.\s*Persyaratan dapat berubah.*$~su', '$1 memakai pemeriksaan plagiarisme/Turnitin dengan batas kemiripan sekitar $2.'],
        ['~^Pedoman ([A-Z0-9]+) menyebut pemeriksaan kemiripan/Turnitin, namun ambang persentase maksimum belum dapat dipastikan.*$~su', '$1 memakai pemeriksaan kemiripan/Turnitin. Untuk batas persentasenya, sebaiknya tanyakan langsung ke editor.'],
        ['~^Jadwal bulan terbit ([A-Z0-9]+) yang tercantum pada situs resmi adalah (.+?)\. Jurnal menerbitkan tiga edisi per tahun\..*$~su', '$1 terbit tiga kali setahun: $2.'],
        ['~^Menurut (?:situs|halaman) resmi ([A-Z0-9]+), jurnal terbit tiga kali setahun dalam periode (.+?)\.\s*Halaman kebijakan.*$~su', '$1 terbit tiga kali setahun dalam periode $2.'],
        ['~^Jadwal atau periode terbit yang dicantumkan ([A-Z0-9]+): (.+?)\.\s*Ketersediaan slot.*$~su', '$1 terbit: $2.'],
        ['~^([A-Z0-9]+) mencantumkan tiga periode terbit per tahun \((.+)\)\.\s*Tanggal rilis konkret.*$~su', '$1 terbit tiga kali setahun: $2.'],
        ['~^Bahasa naskah yang disebutkan untuk ([A-Z0-9]+): (.+?)\. Ikuti instruksi.*$~su', 'Bahasa naskah $1: $2.'],
        ['~^Bahasa naskah untuk ([A-Z0-9]+) belum terverifikasi dari informasi yang ditinjau; cek panduan penulis di \S+ atau tanyakan ke pengelola\.$~u', 'Untuk bahasa naskah $1, sebaiknya tanyakan langsung ke pengelola jurnal.'],
        ['~^Halaman resmi biaya publikasi ([A-Z0-9]+) mencantumkan APC (Rp\s?[\d.,]+|USD\s?[\d.,]+), tetapi biaya pengiriman naskah.*$~su', 'APC $1 $2. Tidak ada biaya submit terpisah yang disebutkan.'],
        ['~^Kebijakan editorial menyatakan APC dibayarkan untuk artikel yang telah diterima sebelum publikasi\. Biaya tercantum: (.+?)\.$~u', 'APC $1, dibayar setelah artikel diterima dan sebelum publikasi.'],
        ['~^Periksa persyaratan pembayaran dan tahap penagihan pada halaman biaya publikasi; nominal tercantum di halaman tersebut tetapi jangan mengasumsikan proses penagihan tanpa konfirmasi editor\. Biaya tercantum: (.+?)\.$~u', 'Biaya publikasinya $1.'],
        ['~^([A-Z0-9]+) menyajikan artikel melalui situs jurnal yang bersifat open access bagi pembaca\. Namun, artikel yang diterima dapat dikenakan biaya publikasi/APC bagi penulis, berdasarkan kebijakan \S+\.$~u', '$1 open access untuk pembaca. Artikel yang diterima dikenakan biaya publikasi (APC).'],
        ['~^Catatan verifikasi sumber jurnal ([A-Z0-9]+): (.+?)\s*Untuk nominal atau metadata yang krusial.*$~su', 'Catatan $1: $2'],
        ['~^Portal Sanskara mencantumkan alamat email pengelola (\S+?)\. Untuk keperluan naskah ([A-Z0-9]+), periksa juga halaman Contact dan dashboard OJS jurnal agar pesan sampai ke editor yang tepat\.$~u', 'Email pengelola Sanskara: $1. Untuk urusan naskah $2, lebih aman lewat halaman Contact atau OJS jurnalnya.'],
        ['~^Portal Eastasouth Journals of Community Service mencantumkan (\S+?)\. Untuk penanganan naskah ([A-Z0-9]+), gunakan juga kontak pada halaman jurnal dan sistem OJS\.$~u', 'Email pengelola: $1. Untuk naskah $2, bisa juga lewat halaman jurnal atau OJS.'],
        ['~^Gunakan halaman Contact dan About pada masing-masing portal OJS\. Portal Sanskara menampilkan (\S+?) dan portal Eastasouth Journals of Community Service menampilkan (\S+?)\. Kontak untuk jurnal individual dapat berbeda\.$~u', 'Email pengelola: $1 dan $2.'],
        ['~^Gunakan halaman About/Contact pada \S+ dan akun OJS untuk berkomunikasi dengan editor ([A-Z0-9]+)\. Kontak pengelola dapat berbeda antara jurnal sehingga jangan mengasumsikan satu alamat untuk semuanya\.$~u', 'Untuk menghubungi editor $1, lewat halaman About/Contact di situs jurnal atau akun OJS.'],
        ['~^Arsip terbitan ([A-Z0-9]+) dapat dilihat di (\S+)\.\s*Untuk ketersediaan nomor terbit berikutnya, tanyakan ke editorial jurnal\.$~u', 'Arsip terbitan $1 bisa dilihat di $2.'],
        ['~^Pengiriman naskah ([A-Z0-9]+) diproses melalui sistem OJS di (\S+); penulis perlu masuk atau mendaftar akun untuk memulai dan melacak submission\.$~u', 'Naskah $1 dikirim lewat OJS di $2. Penulis perlu daftar atau login akun dulu untuk submit dan memantau statusnya.'],
        ['~^(.+?) \(([A-Z0-9]+)\) adalah jurnal di bawah portal (.+?)\. Jurnal ini menerbitkan (.+?)\. Situs resmi: \S+\.$~u', '$2 ($1) adalah jurnal di bawah portal $3, menerbitkan $4.'],
        ['~^Halaman Author Guidelines ([A-Z0-9]+): (\S+)\. Pedoman ini mencantumkan persyaratan susunan naskah dan referensi\.$~u', 'Author Guidelines $1: $2. Isinya syarat susunan naskah dan referensi.'],
        ['~^Panduan dan checklist pengiriman dapat dibaca di (\S+); kebijakan editorial tersedia di (\S+)\. Gunakan template jurnal yang terbaru\.$~u', 'Panduan dan checklist pengiriman: $1. Kebijakan editorial: $2. Pakai template terbaru jurnalnya.'],
        ['~^Kebijakan proses editorial dan/atau review ([A-Z0-9]+) tersedia pada (\S+)\.$~u', 'Kebijakan editorial dan review $1: $2.'],
        ['~^Template terbaru ([A-Z0-9]+) tersedia melalui tautan atau informasi di situs jurnal (\S+) dan pedoman penulis/submission (\S+)\.\s*Gunakan file yang saat ini ditautkan redaksi; tautan unduhan langsung tidak dicatat.*$~su', 'Template terbaru $1 ada di halaman jurnal ($2) dan halaman submission-nya ($3). Pakai file yang saat ini ditautkan redaksi.'],
        ['~^Checklist submission ([A-Z0-9]+) mencantumkan format berkas pengolah kata \(misalnya Word/OpenOffice/RTF\) dan ketentuan format teks seperti 12-point dan spasi sesuai petunjuk\.\s*Gunakan template terbaru.*$~su', 'Format naskah $1: file Word/OpenOffice/RTF, teks 12-point, dan spasi sesuai petunjuk template terbaru.'],
        ['~^([A-Z0-9]+) meminta manuskrip dalam (.+?), umumnya format (.+?), dan anonimisasi sesuai prosedur double-blind review\.\s*Ikuti template.*$~su', '$1 meminta naskah dalam $2, umumnya $3, dan tanpa identitas penulis untuk double-blind review.'],
        ['~^(.+?)\.\s*Periksa kategori submission dan kebijakan editorial aktual pada laman jurnal\.$~su', '$1.'],
        ['~^Buka (\S+), pelajari Author Guidelines dan checklist, daftar/masuk sebagai author, lalu gunakan formulir submission OJS melalui (\S+)\. Unggah naskah sesuai format dan template yang diminta\.\s*Pengiriman tidak menjamin diterima\.$~u', 'Buka $1, cek Author Guidelines dan checklist, daftar atau login sebagai author, lalu submit lewat $2. Unggah naskah sesuai format dan template jurnalnya.'],
        ['~^Pilih jurnal yang sesuai fokus artikel, buka laman jurnal resminya, masuk atau daftar akun OJS, lalu gunakan fitur New Submission/Make a Submission\. Pelajari Author Guidelines, template, dan checklist masing-masing jurnal terlebih dahulu\. Pengiriman tidak dijamin melalui WhatsApp atau email\.$~u', 'Pilih jurnal yang sesuai fokus artikel, buka situs jurnalnya, daftar atau login akun OJS, lalu pakai fitur New Submission. Cek Author Guidelines, template, dan checklist jurnalnya dulu.'],
        ['~^Periksa dashboard submission setelah login OJS di (\S+)\.\s*Status penugasan editor.*$~su', 'Status naskah bisa dilihat di dashboard OJS $1 setelah login.'],
        ['~^Ikuti citation style dan ketentuan daftar pustaka yang tercantum pada template serta panduan submission ([A-Z0-9]+); gaya spesifik tidak dapat dipastikan.*$~su', 'Gaya referensi $1 mengikuti template dan panduan submission jurnalnya.'],
        ['~^Pedoman penulis ([A-Z0-9]+) mencantumkan gaya referensi (.+?)\.\s*Persyaratan jumlah referensi yang disebutkan: sekurang-kurangnya (\d+) untuk artikel riset dan (\d+) untuk artikel review; pastikan kembali.*$~su', '$1 memakai gaya referensi $2. Minimal $3 referensi untuk artikel riset dan $4 untuk review.'],
        ['~^Author Guidelines ([A-Z0-9]+) menyebut abstrak sekitar (.+?) kata dan (.+?) kata kunci\.\s*Periksa panduan terbaru sebelum submission\.$~su', 'Abstrak $1 sekitar $2 kata dan $3 kata kunci.'],
        ['~^Informasi inti jurnal ([A-Z0-9]+) menyebut lisensi (.+?)\.\s*Cek kebijakan hak cipta pada jurnal untuk syarat detail\.$~su', '$1 memakai lisensi $2.'],
        ['~^((?:p|e)-ISSN) ([A-Z0-9-]+) belum dapat dipastikan dari informasi resmi yang diperiksa\. Silakan lihat situs jurnal dan hubungi editor untuk konfirmasi\.$~u', '$1 $2 belum tercatat. Sebaiknya tanyakan langsung ke editor jurnal.'],
        ['~^Tiga portal yang diperiksa: (.+)$~su', 'Ada tiga portal: $1'],
        ['~^Terdapat (\d+) jurnal pada tiga portal OJS yang diperiksa per (.+?): (.+?)\.\s*Ini adalah jumlah jurnal.*$~su', 'Ada $1 jurnal di tiga portal OJS: $3.'],
        ['~^Peringkat SINTA berbeda antarsubjudul jurnal dan perlu dibuktikan dengan pengumuman resmi serta dicek kembali untuk status terbaru\. Bila tidak ada pengumuman peringkat di situs yang diperiksa, status dicatat belum terverifikasi, bukan dinyatakan tidak terakreditasi\.$~u', 'Peringkat SINTA bisa berbeda per jurnal. Kalau butuh status terbaru, sebaiknya cek langsung di laman SINTA atau tanyakan ke editor jurnalnya.'],
        ['~^Peringkat akreditasi SINTA ([A-Z0-9]+) belum dapat diverifikasi dari pengumuman resmi jurnal yang ditinjau\. Ini tidak berarti jurnal pasti tidak terakreditasi\..*$~su', 'Peringkat SINTA $1 belum ada di data kami. Sebaiknya tanyakan langsung ke editor jurnalnya.'],
        ['~^Kebijakan publikasi dengan tanggal mundur tidak terverifikasi pada situs resmi yang diperiksa\. Jangan menjanjikan backdate; hubungi pengelola jurnal untuk pertanyaan administrasi penerbitan\.$~u', 'Untuk kebijakan tanggal publikasi mundur, sebaiknya tanyakan langsung ke pengelola jurnal.'],
        ['~^Seluruh informasi berasal dari laman resmi portal OJS Eastasouth Institute: beranda jurnal, tentang jurnal, kebijakan editorial, pedoman penulis, petunjuk submission, biaya publikasi, dan pengumuman jurnal\. Setiap entri mencantumkan source_url dan tanggal verifikasi \d{4}-\d{2}-\d{2}\.$~u', 'Data jurnal di sini dihimpun dari portal OJS Eastasouth Institute dan diperbarui 23 November 2026.'],
        ['~^Tidak\. Tiap jurnal memiliki Article Processing Charge \(APC\) sesuai halaman resmi Publication Fees atau Editorial Policies masing-masing\. Akses untuk membaca artikel \(open access\) berbeda dari biaya pemrosesan/publikasi penulis\..*$~su', 'Tidak. Tiap jurnal punya APC sendiri, mengikuti halaman Publication Fees atau Editorial Policies-nya. Open access untuk pembaca tetap beda dari biaya publikasi penulis.'],
        ['~^Situs resmi ([A-Z0-9]+): (\S+)\. Portal penerbitnya adalah (\S+)\.$~u', 'Situs $1: $2. Portal penerbit: $3.'],
        ['~^Catatan ([A-Z0-9]+): Halaman core-information menggunakan placeholder ISSN; ISSN diambil dari halaman depan jurnal\. APC (USD\s?[\d.,]+) termasuk PPN menurut halaman publication-fees\.$~u', 'Catatan $1: Halaman core-information masih memakai placeholder ISSN; ISSN asli diambil dari halaman depan jurnal. APC $2 sudah termasuk PPN.'],
        ['~^Catatan ([A-Z0-9]+): Halaman core-information menggunakan placeholder ISSN; ISSN berasal dari beranda jurnal\. APC (USD\s?[\d.,]+) termasuk PPN menurut publication-fees\.$~u', 'Catatan $1: Halaman core-information masih memakai placeholder ISSN; ISSN asli diambil dari beranda jurnal. APC $2 sudah termasuk PPN.'],
        ['~^Catatan ([A-Z0-9]+): Halaman core-information membalik posisi e-ISSN dan p-ISSN; gunakan home dan pengumuman jurnal untuk e-ISSN\. APC core-information juga berbeda dari publication-fees\.$~u', 'Catatan $1: Halaman core-information membalik posisi e-ISSN dan p-ISSN; e-ISSN yang benar ada di halaman utama jurnal. APC di core-information juga beda dari halaman publication-fees.'],
        ['~^Catatan ([A-Z0-9]+): SINTA (\d+) tercantum dalam pengumuman resmi ([\d-]+)\.$~u', 'Catatan $1: SINTA $2, data $3.'],
        ['~^Catatan ([A-Z0-9]+): Informasi SINTA (\d+) merujuk pengumuman pada situs jurnal \(beranda\)\.$~u', 'Catatan $1: SINTA $2, info dari beranda jurnal.'],
        ['~^Catatan ([A-Z0-9]+): Core-information ([A-Z0-9]+) menampilkan ISSN yang tampaknya disalin dari ESEE; e-ISSN ([\d-]+) berasal dari pengumuman resmi jurnal\. p-ISSN tidak dicantumkan sampai diverifikasi dari sumber resmi\.$~u', 'Catatan $1: Core-information $2 menampilkan ISSN yang tampaknya disalin dari ESEE; e-ISSN $3 berasal dari halaman jurnal. p-ISSN belum tercatat.'],
        ['~^Catatan ([A-Z0-9]+): p-ISSN dan bahasa naskah belum dapat dipastikan dari halaman resmi yang ditinjau\.$~u', 'Catatan $1: p-ISSN dan bahasa naskah belum tercatat.'],
        ['~^Catatan ([A-Z0-9]+): Situs menyatakan periode terbit lintas bulan, bukan satu bulan spesifik\.$~u', 'Catatan $1: Periode terbitnya lintas bulan, bukan satu bulan spesifik.'],
    ];

    private const CAVEATS = [
        '~^(?:Periksa|Pastikan|Jangan|Gunakan|Ikuti|Hindari|Utamakan|Konfirmasi|Gunakan file|Untuk nominal|Untuk ketersediaan|Untuk keperluan|Untuk penanganan|Bulan terbit terjadwal|Tanggal rilis konkret|Angka ini|Ini merujuk|Besaran dapat berubah|Ketersediaan slot|Persyaratan dapat berubah|Tautan unduhan|Pengiriman tidak|Kesesuaian akhir|Tetap periksa|Selalu utamakan|Status penugasan|Kontak pengelola|Kontak untuk|Hasil akhir|Keputusan akhir|Durasi review yang pasti|Jadwal ini mengikuti|Jadwal terbit mengikuti|Tanpa (?:janji|menjanjikan)|Tidak ada dasar|Bukan fakta|Catatan verifikasi)\b~iu',
    ];

    private const SOURCE_PHRASES = [
        '~ menurut halaman resmi[^:.]{0,90}:~iu' => ':',
        '~ menurut halaman resmi jurnal[^:.]{0,40}:~iu' => ':',
        '~ menurut situs resmi [A-Z0-9]+,?~iu' => '',
        '~ yang tercantum dalam sumber resmi~iu' => '',
        '~ yang tercantum pada situs resmi~iu' => '',
        '~ (?:di|pada) (?:situs|halaman|laman) resmi~iu' => '',
        '~ Informasi setiap jurnal dirujuk pada portal OJS resminya\.~iu' => '',
        '~ Informasi (?:setiap|tiap) jurnal (?:dirujuk|mengacu) pada portal OJS(?: resminya)?\.~iu' => '',
        '~ di informasi resmi kami~iu' => '',
        '~ informasi resmi (?:masing-masing )?jurnal(?:nya)?~iu' => 'jadwal jurnal',
        '~ berdasarkan (?:kebijakan|data|informasi) \S+~iu' => '',
        '~ berdasarkan data(?: yang ada)?~iu' => '',
        '~ menurut data(?: yang ada)?~iu' => '',
        '~ (?:diperiksa|diverifikasi|dicatat) pada [\d-]+~iu' => '',
        '~ dalam knowledge base(?: ini)?~iu' => '',
        '~ sistem kami(?: mencatat| menyebutkan)?~iu' => '',
        '~ sebagaimana dijelaskan pada kebijakan review jurnal~iu' => '',
        '~ dari halaman resmi yang diperiksa~iu' => '',
        '~ sesuai kebijakan editorial~iu' => '',
        '~ \(menurut [^)]*\)~iu' => '',
        '~ \(seperti tercantum[^)]*\)~iu' => '',
    ];

    private const OPENERS = [
        '~^(?:Halo|Hai|Helo|Hello)[,!]?\s+~iu',
        '~^(?:Siap|Oke|Baik|Boleh|Tentu|Sip)(?:,)?\s*(?:kak|noted|siap)?[.!]?\s+~iu',
        '~^(?:Oke|Ok)\s+noted[.!]?\s+~iu',
        '~^(?:[Kk]ak,?\s*)?[Ss]aya jawab ya[.!]?\s+~iu',
        '~^[Ss]ebentar ya,?\s*kak,?\s*ini yang saya temukan[.!]?\s+~iu',
        '~^[Ii]ni (?:yang saya temukan|infonya)(?: ya)?[.!]?\s+~iu',
    ];

    public static function cleanAnswer(string $text): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $text = preg_replace_callback(
            '~^Informasi ([A-Z0-9]+) dalam knowledge base ini diperiksa pada (\d{4})-(\d{2})-(\d{2})\.\s*Jadwal edisi.*$~su',
            fn (array $match): string => 'Data '.$match[1].' diperbarui terakhir pada '.(int) $match[4].' '.(self::MONTHS[(int) $match[3]] ?? $match[3]).' '.$match[2].'.',
            $text,
        ) ?? $text;

        foreach (self::OPENERS as $pattern) {
            $text = preg_replace($pattern, '', $text) ?? $text;
        }

        foreach (self::REWRITES as [$pattern, $replacement]) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        $text = self::dropCaveats($text);

        foreach (self::SOURCE_PHRASES as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return self::tidy($text);
    }

    public static function soften(string $text): string
    {
        $replacements = [
            '/\bAnda\b/u' => 'Kak',
            '/\banda\b/u' => 'kak',
            '/\bTerdapat\b/u' => 'Ada',
            '/\bterdapat\b/u' => 'ada',
            '/\bmemiliki\b/u' => 'punya',
            '/\bmerupakan\b/u' => 'itu',
            '/\bMerupakan\b/u' => 'Itu',
            '/\bapabila\b/u' => 'kalau',
            '/\bApabila\b/u' => 'Kalau',
            '/\bnamun\b/u' => 'tapi',
            '/\bNamun\b/u' => 'Tapi',
            '/\bSaat ini\b/u' => 'Sekarang',
            '/\bsaat ini\b/u' => 'sekarang',
            '/\bDapat\b/u' => 'Bisa',
            '/\bdapat\b/u' => 'bisa',
        ];

        foreach ($replacements as $pattern => $replacement) {
            $text = preg_replace($pattern, $replacement, $text) ?? $text;
        }

        return trim($text);
    }

    private static function dropCaveats(string $text): string
    {
        $sentences = preg_split('/(?<=[.!?])\s+/u', $text) ?: [$text];

        $kept = array_values(array_filter($sentences, function (string $sentence): bool {
            foreach (self::CAVEATS as $pattern) {
                if (preg_match($pattern, trim($sentence))) {
                    return false;
                }
            }

            return true;
        }));

        return $kept === [] ? $text : implode(' ', $kept);
    }

    private static function tidy(string $text): string
    {
        $text = self::stripEmoji($text);
        $text = preg_replace('/\(\s*\)/u', '', $text) ?? $text;
        $text = preg_replace('/\s+([,.;:!?])/u', '$1', $text) ?? $text;
        $text = preg_replace('/:\s*\./u', '.', $text) ?? $text;
        $text = preg_replace('/\.\s*\./u', '.', $text) ?? $text;
        $text = preg_replace('/[ \t]{2,}/u', ' ', $text) ?? $text;
        $text = preg_replace('/[ \t]+\n/u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim($text);
    }

    public static function stripEmoji(string $text): string
    {
        $text = preg_replace('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}]/u', '', $text) ?? $text;

        return preg_replace('/[\x{FE0E}\x{FE0F}\x{200D}\x{20E3}]/u', '', $text) ?? $text;
    }

    /** @return array<int, string> */
    public static function parts(string $text, int $maxChars = 120, int $maxParts = 3): array
    {
        $text = trim($text);

        if ($text === '') {
            return [];
        }

        if ($numbered = self::numberedListParts($text)) {
            return $numbered;
        }

        $languagePattern = '/(?:Boleh tahu )?[Bb]ahasa naskah(?:nya| kakak)?,? Indonesia atau Inggris\?/u';

        if (preg_match($languagePattern, $text, $match, PREG_OFFSET_CAPTURE)) {
            $position = $match[0][1];
            $recommendation = trim(substr($text, 0, $position));
            $question = trim(substr($text, $position));

            if ($recommendation !== '' && $question !== '') {
                return array_merge(
                    self::sentenceChunks($recommendation, $maxChars, max(1, $maxParts - 1)),
                    [$question],
                );
            }
        }

        $paragraphs = array_values(array_filter(
            array_map('trim', preg_split('/\n{2,}/u', $text) ?: []),
            fn (string $paragraph): bool => $paragraph !== '',
        ));

        if (count($paragraphs) > 1) {
            return self::balancedChunks($paragraphs, "\n\n", min($maxParts, count($paragraphs)));
        }

        return self::sentenceChunks($text, $maxChars, $maxParts);
    }

    /**
     * @return array<int, string>|null
     */
    private static function numberedListParts(string $text): ?array
    {
        if (! preg_match_all('/\((\d{1,2})\)\s*/u', $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $markers = [];
        foreach ($matches[0] as $index => $match) {
            $markers[] = [
                'number' => (int) $matches[1][$index][0],
                'start' => $match[1],
            ];
        }

        if (count($markers) < 2 || count($markers) > 8) {
            return null;
        }

        $expected = 1;
        foreach ($markers as $marker) {
            if ($marker['number'] !== $expected) {
                return null;
            }

            $expected++;
        }

        $prefix = trim(substr($text, 0, $markers[0]['start']));
        $parts = [];

        foreach ($markers as $index => $marker) {
            $end = $markers[$index + 1]['start'] ?? strlen($text);
            $content = trim(substr($text, $marker['start'], $end - $marker['start']));
            $content = preg_replace('/^\(\d{1,2}\)\s*/u', '', $content) ?? $content;
            $content = preg_replace('/[;,]\s*$/u', '.', $content) ?? $content;

            if ($content !== '' && ! preg_match('/[.!?]$/u', $content)) {
                $content .= '.';
            }

            $part = $marker['number'].'. '.$content;

            if ($index === 0 && $prefix !== '') {
                $part = $prefix."\n\n".$part;
            }

            if ($content !== '') {
                $parts[] = $part;
            }
        }

        return count($parts) >= 2 ? $parts : null;
    }

    /**
     * @return array<int, string>
     */
    private static function sentenceChunks(string $text, int $maxChars, int $maxParts): array
    {
        if (mb_strlen($text) <= $maxChars) {
            return [$text];
        }

        $hasBlocks = str_contains($text, "\n\n");
        $isList = self::looksLikeList($text);
        $separator = $hasBlocks ? "\n\n" : ($isList ? "\n" : ' ');
        $units = $hasBlocks
            ? preg_split('/\n{2,}/u', $text)
            : ($isList ? preg_split('/\n+/u', $text) : preg_split('/(?<=[.!?])\s+/u', $text));

        $units = array_values(array_filter(
            array_map('trim', $units ?: [$text]),
            fn (string $unit): bool => $unit !== '',
        ));

        if (count($units) <= 1) {
            return [$text];
        }

        if ($isList && count($units) <= 3 && mb_strlen($text) <= 300) {
            return [$text];
        }

        $total = mb_strlen(implode($separator, $units));
        $targetGroups = min(
            $maxParts,
            max(1, (int) ceil($total / max(1, $maxChars))),
            count($units),
        );

        if ($targetGroups <= 1) {
            return [implode($separator, $units)];
        }

        return self::balancedChunks($units, $separator, $targetGroups);
    }

    /**
     * @param  array<int, string>  $units
     * @return array<int, string>
     */
    private static function balancedChunks(array $units, string $separator, int $maxParts): array
    {
        $count = count($units);

        if ($count <= 1 || $maxParts <= 1) {
            return [implode($separator, $units)];
        }

        $maxParts = min($maxParts, $count);
        $separatorLength = mb_strlen($separator);
        $prefix = [0];
        $running = 0;

        foreach ($units as $index => $unit) {
            $running += ($index === 0 ? 0 : $separatorLength) + mb_strlen($unit);
            $prefix[] = $running;
        }

        $groupLength = function (int $start, int $end) use ($prefix, $separatorLength): int {
            $length = $prefix[$end] - $prefix[$start];

            return $start > 0 ? $length - $separatorLength : $length;
        };

        $infinity = PHP_INT_MAX;
        $best = array_fill(0, $maxParts + 1, array_fill(0, $count + 1, $infinity));
        $cut = array_fill(0, $maxParts + 1, array_fill(0, $count + 1, 0));

        for ($end = 1; $end <= $count; $end++) {
            $best[1][$end] = $groupLength(0, $end);
        }

        for ($parts = 2; $parts <= $maxParts; $parts++) {
            for ($end = $parts; $end <= $count; $end++) {
                for ($start = $parts - 1; $start < $end; $start++) {
                    $candidate = max($best[$parts - 1][$start], $groupLength($start, $end));

                    if ($candidate < $best[$parts][$end]) {
                        $best[$parts][$end] = $candidate;
                        $cut[$parts][$end] = $start;
                    }
                }
            }
        }

        $groups = [];
        $end = $count;

        for ($parts = $maxParts; $parts >= 1; $parts--) {
            $start = $cut[$parts][$end];
            $groups[] = implode($separator, array_slice($units, $start, $end - $start));
            $end = $start;
        }

        return array_reverse($groups);
    }

    private static function looksLikeList(string $text): bool
    {
        if (str_contains($text, "\n")) {
            return true;
        }

        return (bool) preg_match('/^\s*(?:[•*\-\x{2022}]|\d+\.)\s/mu', $text);
    }
}
