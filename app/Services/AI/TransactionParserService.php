<?php

namespace App\Services\AI;

use App\Models\Category;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TransactionParserService
{
    public function isConfigured(): bool
    {
        return filled(config('services.gemini.api_key'));
    }

    /**
     * Parse pesan bahasa bebas menjadi daftar transaksi terstruktur.
     *
     * @param  Collection<int, Category>  $categories
     */
    public function parse(string $message, Collection $categories, ?string $pendingContext = null): array
    {
        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'reason' => 'not_configured',
                'message' => 'GEMINI_API_KEY belum diisi di file .env.',
            ];
        }

        $today = now();
        $prompt = $this->buildPrompt($message, $categories, $today, $pendingContext);
        $models = $this->candidateModels();
        $apiKey = (string) config('services.gemini.api_key');

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $prompt],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => $this->responseSchema(),
            ],
        ];

        $lastReason = 'api_error';
        $lastMessage = 'Gagal menghubungi Gemini API.';

        foreach ($models as $model) {
            $attempt = $this->callGemini($model, $apiKey, $payload);

            if ($attempt['ok']) {
                return $this->parseDecodedPayload($attempt['decoded'], $categories, $today);
            }

            $lastReason = $attempt['reason'];
            $lastMessage = $attempt['message'];

            if (! ($attempt['retryable'] ?? false)) {
                break;
            }
        }

        return [
            'ok' => false,
            'reason' => $lastReason,
            'message' => $lastMessage,
        ];
    }

    /**
     * Ekstrak nominal jika user membalas pertanyaan harga secara singkat (mis. "250rb", "Rp 1.250.000", "harganya 1,5jt").
     */
    public function extractStandaloneAmount(string $text): ?int
    {
        $cleaned = trim($text);
        $cleaned = preg_replace('/^(?:harganya|harga|nominalnya|nominal|totalnya|total|sebesar|cuma|sekitar)\s+/iu', '', $cleaned) ?? $cleaned;
        $cleaned = preg_replace('/^rp\.?\s*/iu', '', trim($cleaned)) ?? $cleaned;
        $cleaned = rtrim(trim($cleaned), '.,!? ');

        if (! preg_match('/^([\d.,]+)\s*(rb|ribu|k|jt|juta)?$/iu', $cleaned, $matches)) {
            return null;
        }

        $rawNumber = $matches[1];
        $unit = isset($matches[2]) ? mb_strtolower($matches[2]) : '';

        if ($unit !== '') {
            // Untuk satuan rb/k/jt, koma atau titik tunggal (mis. 1,5jt atau 1.5jt) diperlakukan sebagai desimal
            if (preg_match('/^\d+[.,]\d{1,2}$/', $rawNumber)) {
                $floatVal = (float) str_replace(',', '.', $rawNumber);
            } else {
                $floatVal = (float) str_replace(['.', ','], '', $rawNumber);
            }

            $multiplier = in_array($unit, ['jt', 'juta'], true) ? 1_000_000 : 1_000;
            $amount = (int) round($floatVal * $multiplier);

            return $amount > 0 ? $amount : null;
        }

        $digitsOnly = preg_replace('/[.,]/', '', $rawNumber);
        if (! is_string($digitsOnly) || $digitsOnly === '' || ! ctype_digit($digitsOnly)) {
            return null;
        }

        $amount = (int) $digitsOnly;

        return $amount > 0 ? $amount : null;
    }

    private function candidateModels(): array
    {
        $primary = trim((string) config('services.gemini.model', 'gemini-flash-lite-latest'));
        $fallbacks = (array) config('services.gemini.fallback_models', [
            'gemini-3.5-flash-lite',
            'gemini-3.5-flash',
            'gemini-2.5-flash',
        ]);

        return array_values(array_unique(array_filter(array_merge([$primary], $fallbacks))));
    }

    private function callGemini(string $model, string $apiKey, array $payload): array
    {
        try {
            $response = Http::timeout(12)
                ->withOptions(['force_ip_resolve' => 'v4'])
                ->acceptJson()
                ->withHeaders(['x-goog-api-key' => $apiKey])
                ->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent",
                    $payload
                );

            if (! $response->successful()) {
                $status = $response->status();
                Log::warning("Gemini API error ({$model})", [
                    'status' => $status,
                    'body' => $response->body(),
                ]);

                return [
                    'ok' => false,
                    'retryable' => in_array($status, [404, 429, 500, 502, 503, 504], true),
                    'reason' => 'api_error',
                    'message' => 'Gagal menghubungi Gemini API.',
                ];
            }

            $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text');
            $decoded = is_string($rawText) ? json_decode($rawText, true) : null;

            if (! is_array($decoded) || ! array_key_exists('is_transaction', $decoded)) {
                Log::warning("Gemini invalid JSON output ({$model})", ['raw' => $rawText]);

                return [
                    'ok' => false,
                    'retryable' => false,
                    'reason' => 'invalid_response',
                    'message' => 'Format respons AI tidak valid.',
                ];
            }

            return [
                'ok' => true,
                'decoded' => $decoded,
            ];
        } catch (Throwable $e) {
            Log::error("TransactionParserService exception ({$model}): {$e->getMessage()}");

            return [
                'ok' => false,
                'retryable' => true,
                'reason' => 'api_error',
                'message' => 'Terjadi gangguan saat memproses pesan.',
            ];
        }
    }

    /**
     * @param  Collection<int, Category>  $categories
     */
    private function parseDecodedPayload(array $decoded, Collection $categories, Carbon $today): array
    {
        if (! ($decoded['is_transaction'] ?? false)) {
            return [
                'ok' => true,
                'is_transaction' => false,
                'has_missing_amount' => false,
                'items' => [],
                'reply_hint' => trim((string) ($decoded['reply_hint'] ?? '')) ?: null,
            ];
        }

        $items = $this->normalizeItems($decoded['transactions'] ?? [], $categories, $today);

        if ($items === []) {
            return [
                'ok' => true,
                'is_transaction' => false,
                'has_missing_amount' => false,
                'items' => [],
                'reply_hint' => 'Catatan transaksi belum jelas. Sebutkan minimal keterangan atau nominalnya.',
            ];
        }

        $hasMissingAmount = collect($items)->contains(fn (array $item) => ($item['amount'] ?? 0) <= 0);

        return [
            'ok' => true,
            'is_transaction' => true,
            'has_missing_amount' => $hasMissingAmount,
            'items' => $items,
            'reply_hint' => null,
        ];
    }

    /**
     * @param  Collection<int, Category>  $categories
     */
    private function buildPrompt(string $message, Collection $categories, Carbon $today, ?string $pendingContext = null): string
    {
        $expenseCategories = $categories->where('type', 'expense')->pluck('name')->implode(', ');
        $incomeCategories = $categories->where('type', 'income')->pluck('name')->implode(', ');
        $todayDate = $today->format('Y-m-d');
        $todayLabel = $today->copy()->locale('id')->translatedFormat('l, d F Y');
        $timezone = config('app.timezone', 'Asia/Makassar');

        $contextBlock = $pendingContext
            ? "\nKonteks catatan sebelumnya (yang belum ada nominalnya): \"{$pendingContext}\"\nJika pesan pengguna di bawah melengkapi harga/tanggal/detail catatan sebelumnya, gabungkan menjadi satu transaksi lengkap. Jika pesan pengguna adalah transaksi baru yang sama sekali berbeda, proses pesan baru tersebut.\n"
            : '';

        return implode("\n", [
            'Anda adalah parser pencatat keuangan pribadi dan bisnis berbahasa Indonesia.',
            "Tanggal hari ini: {$todayDate} ({$todayLabel}), zona waktu {$timezone}.",
            '',
            'Daftar kategori yang tersedia:',
            "- Pengeluaran (expense): {$expenseCategories}",
            "- Pemasukan (income): {$incomeCategories}",
            '',
            'Tugas Anda mengekstrak pesan pengguna menjadi JSON terstruktur dengan aturan:',
            '1. Pengguna bisa mengirim SATU atau BANYAK transaksi sekaligus dalam satu pesan (dipisah baris baru, daftar "-"/angka, tanda koma, atau campuran pemasukan & pengeluaran). Ekstrak SETIAP transaksi menjadi elemen terpisah pada array transactions.',
            '2. Jika suatu transaksi menggambarkan pembelian/pembayaran/pemasukan meskipun pengguna BELUM menyebutkan harga/nominalnya, tetap set is_transaction = true dan ekstrak detailnya dengan amount = 0.',
            '3. Set is_transaction = false HANYA jika pesan benar-benar bukan catatan transaksi (misal sapaan "halo", pertanyaan umum, ucapan terima kasih), lalu isi reply_hint secara ramah.',
            '4. Jika nominal disebut, ubah singkatan Indonesia menjadi integer Rupiah (contoh: 25rb / 25k -> 25000, 1.5jt / 1,5 juta -> 1500000, goceng -> 5000). Jika belum ada nominal, isi amount = 0.',
            '5. Aturan transaction_date PER ITEM (format wajib YYYY-MM-DD):',
            "   - Jika item tidak punya konteks tanggal sama sekali, wajib isi {$todayDate} (hari ini).",
            '   - Jika pengguna menyebut waktu relatif (contoh: "kemarin", "lusa", "2 hari lalu", "senin lalu") atau tanggal spesifik (contoh: "tgl 15", "20 nov"), hitung tanggal tepatnya relatif terhadap hari ini.',
            '   - Jika pengguna menulis header/grup tanggal (misal "27 nov:" diikuti beberapa baris di bawahnya, atau "kemarin beli A 50rb dan B 20rb"), wariskan tanggal tersebut ke semua item dalam grup itu sampai muncul tanggal baru.',
            '   - Jika dalam satu pesan terdapat beberapa tanggal berbeda (misal tgl 27 dan tgl 28), tiap item wajib memakai tanggalnya masing-masing.',
            '6. Pilih kategori yang paling cocok persis dari daftar di atas sesuai type (income/expense). Jika ragu, pilih "Lainnya".',
            '7. Untuk description, pertahankan detail penting dari catatan bisnis pengguna secara lengkap dan rapi (nama barang/jasa, jumlah/satuan, supplier/pelanggan, nomor nota, keperluan). Jangan memotong informasi penting jika catatan pengguna panjang.',
            $contextBlock,
            "Pesan pengguna: \"{$message}\"",
        ]);
    }

    private function responseSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'is_transaction' => ['type' => 'boolean'],
                'reply_hint' => ['type' => 'string'],
                'transactions' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'type' => ['type' => 'string', 'enum' => ['income', 'expense']],
                            'amount' => ['type' => 'integer'],
                            'category' => ['type' => 'string'],
                            'description' => ['type' => 'string'],
                            'transaction_date' => ['type' => 'string'],
                        ],
                        'required' => ['type', 'amount', 'category', 'description', 'transaction_date'],
                    ],
                ],
            ],
            'required' => ['is_transaction', 'transactions'],
        ];
    }

    /**
     * @param  Collection<int, Category>  $categories
     */
    private function normalizeItems(array $rawItems, Collection $categories, Carbon $today): array
    {
        $normalized = [];

        foreach ($rawItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $type = in_array($item['type'] ?? '', ['income', 'expense'], true)
                ? $item['type']
                : 'expense';

            $amount = max(0, (int) ($item['amount'] ?? 0));
            $category = $this->resolveCategory((string) ($item['category'] ?? ''), $type, $categories);
            $description = trim((string) ($item['description'] ?? ''));

            if ($description === '' && $amount <= 0) {
                continue;
            }

            if ($description === '') {
                $description = $category?->name ?? ($type === 'income' ? 'Pemasukan' : 'Pengeluaran');
            }

            $normalized[] = [
                'type' => $type,
                'amount' => $amount,
                'needs_amount' => $amount <= 0,
                'category_id' => $category?->id,
                'category_name' => $category?->name ?? 'Lainnya',
                'description' => mb_substr($description, 0, 5000),
                'transaction_date' => $this->normalizeDate($item['transaction_date'] ?? null, $today),
            ];
        }

        return $normalized;
    }

    /**
     * @param  Collection<int, Category>  $categories
     */
    public function resolveCategory(string $name, string $type, Collection $categories): ?Category
    {
        $typed = $categories->where('type', $type);
        $needle = mb_strtolower(trim($name));

        if ($needle !== '') {
            $exact = $typed->first(fn (Category $c) => mb_strtolower($c->name) === $needle);
            if ($exact) {
                return $exact;
            }

            $partial = $typed->first(
                fn (Category $c) => str_contains(mb_strtolower($c->name), $needle)
                    || str_contains($needle, mb_strtolower($c->name))
            );
            if ($partial) {
                return $partial;
            }
        }

        return $typed->first(fn (Category $c) => mb_strtolower($c->name) === 'lainnya')
            ?? $typed->first();
    }

    private function normalizeDate(?string $rawDate, Carbon $today): string
    {
        if (is_string($rawDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($rawDate))) {
            $trimmed = trim($rawDate);
            $parsed = Carbon::createFromFormat('!Y-m-d', $trimmed);

            if ($parsed && $parsed->format('Y-m-d') === $trimmed) {
                return $trimmed;
            }
        }

        return $today->format('Y-m-d');
    }
}
