# WA Chatbot — Knowledge Base WhatsApp

Aplikasi Laravel (Blade + Livewire + MySQL) untuk menjawab pertanyaan pelanggan di WhatsApp secara otomatis berdasarkan Knowledge Base yang dikelola admin lewat website. Gateway: **WAHA** atau **Fonnte** (bisa ditukar dari halaman Pengaturan).

## Persyaratan
PHP 8.3+, Composer, MySQL 8 / MariaDB 10.6+, dan salah satu: WAHA atau akun Fonnte. Server harus bisa dijangkau gateway lewat HTTPS (untuk uji lokal gunakan tunnel seperti ngrok atau Cloudflare Tunnel).

## Instalasi
```bash
composer install
cp .env.example .env
php artisan key:generate
# isi DB_* dan ADMIN_EMAIL / ADMIN_PASSWORD di .env, lalu:
php artisan migrate --seed
php artisan serve
```
Buka `http://localhost:8000`, masuk dengan ADMIN_EMAIL/ADMIN_PASSWORD. **Ganti kata sandi bawaan.** Akun tambahan: `php artisan chatbot:create-admin email@anda.com`.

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
2. Webhook memeriksa rahasia URL, membuang duplikat, menyimpan pesan, lalu memprosesnya **setelah** respons dikirim (tidak perlu queue worker).
3. Pesan dicocokkan hanya dengan Knowledge Base **aktif**: judul, pertanyaan, dan kata kunci dinormalisasi (huruf kecil, singkatan chat, kata sambung, imbuhan Indonesia) lalu dihitung kemiripannya. Typo ringan tetap dikenali.
4. Cocok → kirim jawaban + link. Tidak cocok → kirim pesan default dan catat di **Tidak Terjawab**.
5. Jika dua jawaban sama kuatnya, chatbot memilih tidak menjawab daripada menebak.
6. Pada gateway WAHA, indikator mengetik muncul 1–3 detik sebelum balasan otomatis dikirim, bergantung pada panjang balasan.

Chatbot tidak mengarang: balasan selalu teks dari Knowledge Base atau pesan default. AI (opsional, mati secara default) hanya memilih salah satu entri yang ada; ia tidak menulis jawaban.

### Tips agar mudah dikenali
Isi kolom **Kata kunci** dengan cara lain pelanggan bertanya (“cara kirim naskah, mau submit artikel”). Pakai kotak **Uji chatbot** di halaman Knowledge Base untuk mencoba sebelum diaktifkan. Atur **Ambang kecocokan** di Pengaturan bila terlalu longgar/ketat.

## Pengambilalihan admin
Saat admin membalas manual, auto-reply untuk percakapan itu dijeda (default 60 menit, atur di Pengaturan; 0 = tidak otomatis). Tombol di kepala percakapan bisa menjeda/melanjutkan kapan saja.

## Keamanan
- Dashboard wajib login, dengan pembatasan percobaan masuk.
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

## Catatan
- Tampilan memakai Tailwind lewat CDN (tanpa langkah build) sehingga halaman admin butuh internet. Untuk produksi tanpa CDN, pindahkan ke Vite + Tailwind bawaan Laravel.
- Format payload Fonnte dan endpoint status perangkat mengikuti dokumentasi Fonnte yang diketahui; bila akun Anda mengirim field berbeda, sesuaikan `FonnteGateway::parseWebhook()`.
