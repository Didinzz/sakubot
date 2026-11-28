
# SakuBot — Pencatatan Keuangan via Bot Telegram & Dashboard Web

Aplikasi pencatatan pemasukan dan pengeluaran berbasis chat **Bot Telegram** (dengan parsing bahasa bebas dan deteksi tanggal otomatis) yang terhubung ke **Web Dashboard** interaktif.

## Tech Stack
- **Backend:** Laravel 13 (PHP 8.4) + Laravel Breeze
- **Frontend:** Inertia.js + React (`.jsx`) + Tailwind CSS + Recharts + Lucide React
- **Database:** MySQL (`sakubot`)
- **Zona Waktu:** `Asia/Makassar` (WITA — Gorontalo)
- **Integrasi:** Telegram Bot API (Webhook) & Gemini API (AI Parser)

---

## Tahapan Pengerjaan (Target MVP 2 Hari)

| No | Tahap / Fitur | Rincian Pekerjaan | Estimasi | Status |
| :-: | :--- | :--- | :---: | :---: |
| 1 | **Setup Proyek Laravel + React (`.jsx`)** | Instalasi Laravel 13, Breeze React (`.jsx`), konfigurasi MySQL, zona waktu `Asia/Makassar`, serta install `recharts` & `lucide-react`. | 1 jam | ✅ Sudah |
| 2 | **Auth & Seeder User (`username`)** | Tambah kolom `username` & `telegram_id` di tabel `users`, ubah login Breeze pakai `username`, dan buat `DatabaseSeeder`. | 0,5 jam | ✅ Sudah |
| 3 | **Skema Database & Seeder Kategori** | Buat migrasi, model, relasi, dan seeder untuk tabel `categories` dan `transactions` (termasuk `transaction_date` & `raw_message`). | 1 jam | ✅ Sudah |
| 4 | **Koneksi Webhook Bot Telegram** | Buat bot di `@BotFather`, buat `TelegramWebhookController` (validasi secret token & `telegram_id`), uji `/start` via tunnel HTTPS. | 1,5 jam | ✅ Sudah |
| 5 | **AI Parser (Kalimat & Tanggal)** | Buat `TransactionParserService` ke Gemini API (JSON output) dengan konteks waktu WITA; deteksi tanggal otomatis (*hari ini*, *kemarin*, tanggal spesifik). | 2,5 jam | ✅ Sudah |
| 6 | **Validasi Draft, Tombol Aksi & Rekap** | Tampilkan preview draft sebelum masuk DB dengan tombol **`✅ Simpan`**, **`🔄 Tukar Masuk/Keluar`**, **`❌ Batal`**, plus perintah `/rekap` & `/dashboard`. | 1,5 jam | ✅ Sudah |
| 7 | **Backend Dashboard & Filter** | Buat `DashboardController` untuk hitung KPI (Masuk, Keluar, Selisih), agregasi kategori & tren harian, filter periode, dan CRUD manual. | 2 jam | ✅ Sudah |
| 8 | **UI Dashboard React (`.jsx`)** | Bangun 3 Kartu KPI, filter kalender dinamis + preset (**Hari Ini** s/d **Tahun Ini**), grafik **Donut & Bar Chart** (Recharts), animasi `motion`, serta `/total` di bot. | 2,5 jam | ✅ Sudah |
| 9 | **Tabel Riwayat & CRUD Manual** | Bangun **TanStack Table** dengan shadcn/ui (hari & tanggal, pagination, sort, pencarian) beserta modal Tambah, Edit, dan Hapus transaksi manual. | 1,5 jam | ✅ Sudah |
| 10 | **Uji Coba & Deploy HTTPS** | Tes variasi kalimat (*25rb*, *1.5jt*, *kemarin*, tanpa harga), validasi jam WITA, deploy ke Hostinger HTTPS via GitHub, dan jalankan `setWebhook` final. | 1 jam | ⬜ Belum |

---

## Panduan Deploy ke Hostinger via GitHub (Tahap 10)
1. **Di laptop sebelum push:**
   ```powershell
   npm run build
   git add .
   git commit -m "Build SakuBot siap deploy"
   git push
   ```
   *(Folder `public/build` sudah diizinkan masuk Git di `.gitignore`, sedangkan `public/hot` tetap diabaikan.)*
2. **Di Hostinger (hPanel):**
   * Pilih **PHP 8.3 atau 8.4** di *PHP Configuration*.
   * Aktifkan **SSL HTTPS** dan buat database MySQL.
   * Pull repository lewat *Git* di hPanel (atau SSH), pastikan Document Root mengarah ke folder `public/` (jangan taruh `.env` di dalam folder publik).
3. **Isi `.env` di server & jalankan via SSH:**
   ```bash
   composer install --no-dev --optimize-autoloader
   php artisan key:generate
   php artisan migrate --force
   php artisan db:seed --class=CategorySeeder --force
   php artisan optimize
   php artisan telegram:set-webhook https://domainanda.com
   ```

---

## Konfigurasi `.env` yang Dibutuhkan
```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://domainanda.com
APP_TIMEZONE=Asia/Makassar

TELEGRAM_BOT_TOKEN=
TELEGRAM_WEBHOOK_SECRET=
TELEGRAM_ALLOWED_USER_ID=
GEMINI_API_KEY=
GEMINI_MODEL=gemini-2.5-flash
```
