# WA Chatbot — Knowledge Base WhatsApp

Aplikasi Laravel (Blade + Livewire + MySQL) untuk menjawab pertanyaan pelanggan di WhatsApp secara otomatis berdasarkan Knowledge Base yang dikelola admin lewat website. Gateway: **WAHA** atau **Fonnte** (bisa ditukar dari halaman Pengaturan).

## Persyaratan
PHP 8.3+, Composer, MySQL 8 / MariaDB 10.6+, dan salah satu: WAHA atau akun Fonnte. Server harus bisa dijangkau gateway lewat HTTPS (untuk uji lokal gunakan tunnel seperti ngrok atau Cloudflare Tunnel).

## Instalasi
```bash
composer install
cp .env.example .env
php artisan key:generate
# isi DB_* di .env, lalu:
php artisan migrate --seed
# buat akun admin dengan kata sandi yang diminta secara tersembunyi:
php artisan chatbot:create-admin email@anda.com --name=Admin
php artisan serve
```
Buka `http://localhost:8000` dan masuk dengan akun yang dibuat. Seeder hanya membuat akun admin jika `ADMIN_PASSWORD` diisi; tidak ada kata sandi bawaan. Buat atau reset akun kapan saja lewat `php artisan chatbot:create-admin email@anda.com --name=Admin`.

Seeder juga membuat satu contoh Knowledge Base (“Cara Submit Artikel”).

## Menghubungkan WhatsApp
1. Buka **Pengaturan**, pilih gateway, isi URL/sesi/API key (WAHA) atau token (Fonnte), simpan, lalu klik **Tes koneksi**.
2. Salin **URL webhook** dari halaman yang sama (berbentuk `https://domain-anda/api/webhook/whatsapp/<rahasia>`).
3. Pasang URL itu di gateway:
   - **WAHA**: tambahkan webhook pada sesi dengan event `message` saja (mis. env `WHATSAPP_HOOK_URL` dan `WHATSAPP_HOOK_EVENTS=message`, atau `config.webhooks` saat membuat sesi). Jika WAHA berjalan di Docker dan Laravel di mesin yang sama, gunakan `host.docker.internal` sebagai host.
   - **Fonnte**: dashboard Fonnte → perangkat → Webhook → isi URL untuk pesan masuk.
4. Kirim pesan ke nomor yang terhubung. Percakapan muncul di halaman **Percakapan**.

## Cara kerja
1. Pelanggan mengirim pesan → gateway memanggil webhook.
2. Webhook memeriksa rahasia URL, mengabaikan duplikat yang memiliki ID eksternal sama, menyimpan pesan, lalu memprosesnya **setelah** respons dikirim (tidak perlu queue worker). Pesan identik tanpa ID eksternal tetap disimpan karena bisa merupakan pesan baru yang sah.
3. Pesan dicocokkan hanya dengan Knowledge Base **aktif**: judul, pertanyaan, dan kata kunci dinormalisasi (huruf kecil, singkatan chat, kata sambung, imbuhan Indonesia) lalu dihitung kemiripannya. Typo ringan tetap dikenali.
4. Cocok → kirim jawaban + link. Tidak cocok → kirim pesan default dan catat di **Tidak Terjawab**.
5. Jika dua jawaban sama kuatnya, chatbot memilih tidak menjawab daripada menebak.
6. Pada gateway WAHA, indikator mengetik muncul 1–3 detik sebelum balasan otomatis dikirim, bergantung pada panjang balasan.
7. Pesan keluar yang gagal ditandai gagal dan balasan masuk tetap berstatus belum terjawab; admin dapat mencoba mengirim ulang pesan bot dari tampilan percakapan.

Chatbot tidak mengarang: balasan selalu teks dari Knowledge Base atau pesan default. AI (opsional, mati secara default) hanya memilih salah satu entri yang ada; ia tidak menulis jawaban.

### Tips agar mudah dikenali
Isi kolom **Kata kunci** dengan cara lain pelanggan bertanya (“cara kirim naskah, mau submit artikel”). Pakai kotak **Uji chatbot** di halaman Knowledge Base untuk mencoba sebelum diaktifkan. Atur **Ambang kecocokan** di Pengaturan bila terlalu longgar/ketat.

## Pengambilalihan admin
Saat admin membalas manual, auto-reply untuk percakapan itu dijeda (default 60 menit, atur di Pengaturan; 0 = tidak otomatis). Tombol di kepala percakapan bisa menjeda/melanjutkan kapan saja.

## Keamanan
- Dashboard wajib login, dengan pembatasan percobaan masuk.
- Lupa kata sandi memakai tautan email yang tokennya disimpan dan dibatasi oleh Laravel. Atur `MAIL_*` agar email reset terkirim di produksi; reset lokal melalui mail log hanya tersedia di log aplikasi.
- URL webhook memuat rahasia acak; bisa dibuat ulang dari Pengaturan.
- Token/API key disimpan **terenkripsi** (`APP_KEY`) dan tidak pernah ditampilkan kembali. **Cadangkan `APP_KEY`**, jika hilang token harus diisi ulang.
- Isi pesan pelanggan disimpan apa adanya di database; batasi akses database dan gunakan HTTPS di produksi (`APP_ENV=production`, `APP_DEBUG=false`).
- Bila AI diaktifkan, teks pesan yang tidak cocok dikirim ke penyedia AI yang Anda pilih.

## Struktur kode
```
app/Services/WhatsApp/   WhatsAppGateway (interface), WahaGateway, FonnteGateway, GatewayManager
app/Services/Chatbot/    TextNormalizer, KnowledgeMatcher, AiResolver, ChatbotService
app/Http/Controllers/    WebhookController
app/Livewire/            Login, Dashboard, KnowledgeBases, Conversations, Unanswered, Settings
```
Gateway baru cukup mengimplementasikan `WhatsAppGateway` lalu didaftarkan di `GatewayManager::DRIVERS`.

## Tes
```bash
php artisan test
```

### Evaluasi perilaku chatbot (opsional)
`tests/Eval/LlmJudgeEvalTest.php` menjalankan 12 skenario percakapan. Ada dua mode penilaian:

**1. Deterministik (default, tanpa API key)**

```powershell
$env:LLM_EVAL=1
php artisan test tests/Eval/LlmJudgeEvalTest.php
```

Tiap skenario punya aturan teks di `scenarios()`: `must` (semua harus ada), `any` (minimal satu), `not` (tidak boleh ada), `regex`, dan `not_regex`. Contohnya: fallback harus menyebut ketiga penerbit, balasan submit harus memuat URL, dan bot tidak boleh menjanjikan LoA. Logikanya ada di `tests/Eval/Support/ReplyChecks.php` dan diuji negatif di `tests/Unit/ReplyChecksTest.php`, jadi cek ini terbukti bisa menangkap pelanggaran.

Karena tidak memanggil LLM, hasilnya selalu sama antar-run dan selesai dalam hitungan detik.

**2. LLM sebagai penilai (untuk skenario tanpa cek deterministik)**

```powershell
$env:LLM_EVAL=1
$env:LLM_EVAL_API_KEY="sk-..."
$env:LLM_EVAL_BASE_URL="https://api.openai.com/v1"
$env:LLM_EVAL_MODEL="gpt-4o-mini"
php artisan test tests/Eval/LlmJudgeEvalTest.php
```

Judge memakai pola checklist: ekspektasi dipecah menjadi syarat ya/tidak, bukti kutipan diminta, lalu verdict dihitung di PHP (`pass` bila semua terpenuhi, `fail` bila ada yang tidak, `review` bila ada yang `null`).

Env opsional: `LLM_EVAL_ONLY` (daftar id skenario, dipisah koma), `LLM_EVAL_LIMIT`, `LLM_EVAL_TIMEOUT` (detik, default 60), dan `LLM_EVAL_OUT` untuk folder keluaran. Hasil ditulis ke `analisis_kb/eval_llm/hasil.csv` dan `ringkasan.md` setiap kali satu skenario selesai. Test ini tidak ikut berjalan pada `php artisan test` biasa.

#### Endpoint lokal dengan Ollama
Ollama bisa dipakai lewat aplikasi desktop atau Docker:

```powershell
docker run -d --name ollama-eval -p 11434:11434 -v ollama-eval:/root/.ollama --restart unless-stopped ollama/ollama
docker exec ollama-eval ollama pull qwen2.5:7b
```

```powershell
$env:LLM_EVAL=1
$env:LLM_EVAL_API_KEY="ollama"
$env:LLM_EVAL_BASE_URL="http://127.0.0.1:11434/v1"
$env:LLM_EVAL_MODEL="qwen2.5:7b"
$env:LLM_EVAL_TIMEOUT="900"
php artisan test tests/Eval/LlmJudgeEvalTest.php
```

Catatan hasil uji di mesin 8 GB RAM: `qwen2.5:3b` dan `qwen2.5:7b` **belum layak jadi penilai** untuk skenario ini. Dengan prompt checklist, 7B masih memberi verdict berbeda untuk balasan yang sama antar-run, dan 3B sering mengembalikan `null` atau JSON terpotong. Untuk penilaian subjektif, pakai model yang lebih kuat lewat API; untuk cek objektif, pakai mode deterministik.



## Catatan
- Tampilan memakai Tailwind lewat CDN (tanpa langkah build) sehingga halaman admin butuh internet. Untuk produksi tanpa CDN, pindahkan ke Vite + Tailwind bawaan Laravel.
- Format payload Fonnte dan endpoint status perangkat mengikuti dokumentasi Fonnte yang diketahui; bila akun Anda mengirim field berbeda, sesuaikan `FonnteGateway::parseWebhook()`.
