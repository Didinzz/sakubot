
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
| 8 | **UI Dashboard React (`.jsx`)** | Bangun komponen 3 Kartu KPI, filter Bulan/Tanggal, serta grafik **Donut Chart** (kategori) & **Bar Chart** (tren harian) dengan Recharts. | 2,5 jam | ⬜ Belum |
| 9 | **Tabel Riwayat & CRUD Manual** | Buat tabel transaksi (pencarian, filter tipe) beserta modal Tambah, Edit, dan Hapus transaksi manual di web. | 1,5 jam | ⬜ Belum |
| 10 | **Uji Coba & Deploy HTTPS** | Tes variasi kalimat (*25rb*, *1.5jt*, *kemarin*, chat non-transaksi), validasi jam WITA, deploy ke server HTTPS, dan jalankan `setWebhook` final. | 1 jam | ⬜ Belum |

---

## Konfigurasi `.env` yang Akan Dibutuhkan (Tahap 4 & 5)
```env
APP_TIMEZONE=Asia/Makassar

TELEGRAM_BOT_TOKEN=
TELEGRAM_WEBHOOK_SECRET=
TELEGRAM_ALLOWED_USER_ID=
GEMINI_API_KEY=
```
