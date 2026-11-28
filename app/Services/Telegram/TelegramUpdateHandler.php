<?php

namespace App\Services\Telegram;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AI\TransactionParserService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class TelegramUpdateHandler
{
    public function __construct(
        private readonly TelegramService $telegram,
        private readonly TransactionParserService $parser,
    ) {}

    public function handle(array $update): void
    {
        $updateId = $update['update_id'] ?? null;
        if ($updateId !== null && ! Cache::add("telegram_update:{$updateId}", true, now()->addMinutes(10))) {
            return;
        }

        if (isset($update['callback_query'])) {
            $this->handleCallbackQuery($update['callback_query']);

            return;
        }

        if (isset($update['message'])) {
            $this->handleMessage($update['message']);
        }
    }

    private function handleMessage(array $message): void
    {
        $chatId = $message['chat']['id'] ?? null;
        $fromId = $message['from']['id'] ?? null;
        $text = trim((string) ($message['text'] ?? ''));

        if (! $chatId || ! $fromId) {
            return;
        }

        if ($text === '/id') {
            $this->telegram->sendMessage(
                $chatId,
                "🆔 Telegram User ID Anda: <code>{$fromId}</code>"
            );

            return;
        }

        if (! $this->isAllowedUser((string) $fromId)) {
            $this->telegram->sendMessage(
                $chatId,
                "⛔ Akses ditolak. Bot ini hanya untuk pemilik akun.\n\nID Anda: <code>{$fromId}</code>"
            );

            return;
        }

        $user = $this->resolveAndSyncUser((string) $fromId);

        if (str_starts_with($text, '/start')) {
            $this->sendStartMessage($chatId);

            return;
        }

        if ($text === '/ping') {
            $nowWita = now()->format('d M Y H:i:s');
            $this->telegram->sendMessage(
                $chatId,
                "🏓 <b>Pong!</b> SakuBot aktif.\n🕒 Waktu WITA: <code>{$nowWita}</code>"
            );

            return;
        }

        if (! $user) {
            $this->telegram->sendMessage(
                $chatId,
                '⚠️ Akun user belum ditemukan di database. Jalankan seeder terlebih dahulu.'
            );

            return;
        }

        if ($text === '/rekap') {
            $this->sendRecapMessage($chatId, $user);

            return;
        }

        if ($text === '/total') {
            $this->sendTotalMenu($chatId);

            return;
        }

        if ($text === '/dashboard') {
            $this->sendDashboardLink($chatId, $user);

            return;
        }

        if ($text === '/batal') {
            Cache::forget($this->pendingKey($user->id));
            $this->telegram->sendMessage($chatId, '🗑️ Catatan tertunda dibatalkan.');

            return;
        }

        if ($text === '') {
            $this->telegram->sendMessage(
                $chatId,
                'Silakan kirim pesan teks, misalnya: <i>"beli bahan baku tepung 10 sak dari Toko Jaya 1.250.000"</i>.'
            );

            return;
        }

        $pending = Cache::get($this->pendingKey($user->id));
        if (is_array($pending)) {
            $this->handlePendingFollowUp($chatId, $user, $text, $pending);

            return;
        }

        $this->createDraftPreview($chatId, $user, $text);
    }

    private function handlePendingFollowUp(int|string $chatId, User $user, string $text, array $pending): void
    {
        $amount = $this->parser->extractStandaloneAmount($text);

        if ($amount !== null) {
            $items = $pending['items'] ?? [];
            $updated = false;

            foreach ($items as $index => $item) {
                if (($item['amount'] ?? 0) <= 0) {
                    $items[$index]['amount'] = $amount;
                    $items[$index]['needs_amount'] = false;
                    $updated = true;
                    break;
                }
            }

            if ($updated) {
                $rawMessage = trim(($pending['raw_message'] ?? '')." ({$text})");
                $stillMissing = collect($items)->contains(fn (array $item) => ($item['amount'] ?? 0) <= 0);

                if ($stillMissing) {
                    $pending['items'] = $items;
                    $pending['raw_message'] = $rawMessage;
                    Cache::put($this->pendingKey($user->id), $pending, now()->addMinutes(30));
                    $this->sendAskAmountMessage($chatId, $user->id, $items);

                    return;
                }

                Cache::forget($this->pendingKey($user->id));
                $this->sendDraftPreviewCard($chatId, $user->id, $rawMessage, $items);

                return;
            }
        }

        // Jika jawaban bukan angka nominal murni (misal dilengkapi tanggal/detail atau transaksi baru)
        Cache::forget($this->pendingKey($user->id));
        $this->createDraftPreview($chatId, $user, $text, $pending['raw_message'] ?? null);
    }

    private function createDraftPreview(int|string $chatId, User $user, string $text, ?string $pendingContext = null): void
    {
        $this->telegram->sendChatAction($chatId, 'typing');

        $categories = Category::whereNull('user_id')
            ->orWhere('user_id', $user->id)
            ->get();

        $result = $this->parser->parse($text, $categories, $pendingContext);

        if (! ($result['ok'] ?? false)) {
            $errorMessage = $result['reason'] === 'not_configured'
                ? '⚙️ <b>GEMINI_API_KEY</b> belum diisi di <code>.env</code>.'
                : '⚠️ Maaf, AI sedang tidak dapat memproses pesan sekarang. Coba ulangi beberapa saat lagi.';

            $this->telegram->sendMessage($chatId, $errorMessage);

            return;
        }

        if (! ($result['is_transaction'] ?? false)) {
            $hint = $result['reply_hint']
                ?? 'Saya belum menangkap catatan transaksi dari pesan itu.';

            $this->telegram->sendMessage(
                $chatId,
                e($hint)."\n\nContoh: <i>beli bahan toko 350rb nota #12</i> atau <i>kemarin terima pembayaran pelanggan 1.5jt</i>"
            );

            return;
        }

        $rawMessage = $pendingContext ? "{$pendingContext} — {$text}" : $text;

        if ($result['has_missing_amount'] ?? false) {
            Cache::put(
                $this->pendingKey($user->id),
                [
                    'user_id' => $user->id,
                    'chat_id' => $chatId,
                    'raw_message' => $rawMessage,
                    'items' => $result['items'],
                ],
                now()->addMinutes(30)
            );

            $this->sendAskAmountMessage($chatId, $user->id, $result['items']);

            return;
        }

        $this->sendDraftPreviewCard($chatId, $user->id, $rawMessage, $result['items']);
    }

    private function sendAskAmountMessage(int|string $chatId, int $userId, array $items): void
    {
        $missingItem = collect($items)->first(fn (array $item) => ($item['amount'] ?? 0) <= 0) ?? $items[0];
        $isIncome = ($missingItem['type'] ?? 'expense') === 'income';
        $typeBadge = $isIncome ? '💰 <b>PEMASUKAN</b>' : '💸 <b>PENGELUARAN</b>';
        $dateFormatted = Carbon::parse($missingItem['transaction_date'])->locale('id')->translatedFormat('d M Y');

        $message = implode("\n", [
            '❓ <b>Nominal Belum Disebutkan</b>',
            '',
            $typeBadge,
            '🏷️ Kategori: '.e((string) ($missingItem['category_name'] ?? 'Lainnya')),
            "📅 Tanggal: {$dateFormatted}",
            '📝 Deskripsi: '.e((string) $missingItem['description']),
            '',
            '💬 <b>Berapa harga/nominalnya?</b>',
            '<i>Balas angkanya saja (contoh: <code>250rb</code> atau <code>1.250.000</code>), atau klik Batal.</i>',
        ]);

        $this->telegram->sendMessage($chatId, $message, [
            'reply_markup' => [
                'inline_keyboard' => [
                    [
                        ['text' => '❌ Batal', 'callback_data' => "pending:cancel:{$userId}"],
                    ],
                ],
            ],
        ]);
    }

    private function sendDraftPreviewCard(int|string $chatId, int $userId, string $rawMessage, array $items): void
    {
        $token = Str::lower(Str::random(10));
        $draft = [
            'user_id' => $userId,
            'chat_id' => $chatId,
            'raw_message' => $rawMessage,
            'items' => $items,
        ];

        Cache::put($this->draftKey($token), $draft, now()->addHours(2));

        $this->telegram->sendMessage(
            $chatId,
            $this->formatDraftMessage($draft['items'], isSaved: false),
            ['reply_markup' => $this->draftKeyboard($token)]
        );
    }

    private function handleCallbackQuery(array $callbackQuery): void
    {
        $callbackId = $callbackQuery['id'] ?? null;
        $fromId = $callbackQuery['from']['id'] ?? null;
        $data = (string) ($callbackQuery['data'] ?? '');
        $chatId = $callbackQuery['message']['chat']['id'] ?? null;
        $messageId = $callbackQuery['message']['message_id'] ?? null;

        if (! $callbackId) {
            return;
        }

        if (! $fromId || ! $this->isAllowedUser((string) $fromId)) {
            $this->telegram->answerCallbackQuery($callbackId, 'Akses ditolak.');

            return;
        }

        if (preg_match('/^total:(today|week|month|prev_month|year|all)$/', $data, $totalMatches)) {
            $user = $this->resolveAndSyncUser((string) $fromId);
            if (! $user) {
                $this->telegram->answerCallbackQuery($callbackId, 'Akun user tidak ditemukan.');

                return;
            }

            $period = $totalMatches[1];
            $messageText = $this->buildTotalReportMessage($user, $period);

            if ($chatId && $messageId) {
                $this->telegram->editMessageText(
                    $chatId,
                    (int) $messageId,
                    $messageText,
                    ['reply_markup' => $this->totalPeriodKeyboard($period)]
                );
            }

            $this->telegram->answerCallbackQuery($callbackId, 'Total diperbarui.');

            return;
        }

        if (preg_match('/^pending:cancel:(\d+)$/', $data, $pendingMatches)) {
            $targetUserId = (int) $pendingMatches[1];
            Cache::forget($this->pendingKey($targetUserId));

            if ($chatId && $messageId) {
                $this->telegram->editMessageText(
                    $chatId,
                    (int) $messageId,
                    "🗑️ <b>Catatan dibatalkan</b>\n<i>Tidak ada transaksi yang disimpan.</i>",
                    ['reply_markup' => ['inline_keyboard' => []]]
                );
            }

            $this->telegram->answerCallbackQuery($callbackId, 'Catatan dibatalkan.');

            return;
        }

        if (! preg_match('/^draft:(confirm|toggle|cancel):([a-z0-9]+)$/', $data, $matches)) {
            $this->telegram->answerCallbackQuery($callbackId, 'Aksi tidak dikenal.');

            return;
        }

        [, $action, $token] = $matches;
        $cacheKey = $this->draftKey($token);

        if ($action === 'cancel') {
            Cache::forget($cacheKey);

            if ($chatId && $messageId) {
                $this->telegram->editMessageText(
                    $chatId,
                    (int) $messageId,
                    "🗑️ <b>Draft dibatalkan</b>\n<i>Transaksi tidak disimpan ke pembukuan.</i>",
                    ['reply_markup' => ['inline_keyboard' => []]]
                );
            }

            $this->telegram->answerCallbackQuery($callbackId, 'Draft dibatalkan.');

            return;
        }

        if ($action === 'toggle') {
            $draft = Cache::get($cacheKey);
            if (! is_array($draft)) {
                $this->handleExpiredDraft($callbackId, $chatId, $messageId);

                return;
            }

            $categories = Category::whereNull('user_id')
                ->orWhere('user_id', $draft['user_id'])
                ->get();

            $updatedItems = [];
            $newTypeLabel = '';

            foreach ($draft['items'] as $item) {
                $nextType = ($item['type'] ?? 'expense') === 'expense' ? 'income' : 'expense';
                $category = $this->parser->resolveCategory((string) ($item['category_name'] ?? ''), $nextType, $categories);

                $item['type'] = $nextType;
                $item['category_id'] = $category?->id;
                $item['category_name'] = $category?->name ?? 'Lainnya';
                $updatedItems[] = $item;
                $newTypeLabel = $nextType === 'income' ? 'Pemasukan' : 'Pengeluaran';
            }

            $draft['items'] = $updatedItems;
            Cache::put($cacheKey, $draft, now()->addHours(2));

            if ($chatId && $messageId) {
                $this->telegram->editMessageText(
                    $chatId,
                    (int) $messageId,
                    $this->formatDraftMessage($draft['items'], isSaved: false),
                    ['reply_markup' => $this->draftKeyboard($token)]
                );
            }

            $this->telegram->answerCallbackQuery($callbackId, "Diubah menjadi {$newTypeLabel}.");

            return;
        }

        $draft = Cache::pull($cacheKey);
        if (! is_array($draft)) {
            $this->handleExpiredDraft($callbackId, $chatId, $messageId);

            return;
        }

        DB::transaction(function () use ($draft, $messageId): void {
            foreach ($draft['items'] as $item) {
                Transaction::create([
                    'user_id' => $draft['user_id'],
                    'category_id' => $item['category_id'],
                    'type' => $item['type'],
                    'amount' => $item['amount'],
                    'description' => $item['description'],
                    'transaction_date' => $item['transaction_date'],
                    'raw_message' => $draft['raw_message'],
                    'source' => 'telegram',
                    'telegram_message_id' => $messageId ? (int) $messageId : null,
                ]);
            }
        });

        if ($chatId && $messageId) {
            $this->telegram->editMessageText(
                $chatId,
                (int) $messageId,
                $this->formatDraftMessage($draft['items'], isSaved: true),
                ['reply_markup' => ['inline_keyboard' => []]]
            );
        }

        $this->telegram->answerCallbackQuery($callbackId, 'Transaksi berhasil disimpan ke pembukuan!');
    }

    private function handleExpiredDraft(string $callbackId, int|string|null $chatId, int|string|null $messageId): void
    {
        if ($chatId && $messageId) {
            $this->telegram->editMessageText(
                $chatId,
                (int) $messageId,
                '⚠️ <b>Draft sudah kedaluwarsa atau sudah diproses.</b> Silakan kirim ulang catatan Anda.',
                ['reply_markup' => ['inline_keyboard' => []]]
            );
        }

        $this->telegram->answerCallbackQuery($callbackId, 'Draft sudah kedaluwarsa atau sudah diproses.');
    }

    private function formatDraftMessage(array $items, bool $isSaved): string
    {
        $header = $isSaved
            ? '✅ <b>TERSIMPAN KE PEMBUKUAN</b>'
            : '⏳ <b>PREVIEW DRAFT (Belum Tersimpan)</b>';

        $blocks = [$header];
        $hasSuspiciousSmall = false;
        $hasSuspiciousLarge = false;

        foreach ($items as $index => $item) {
            $amount = (int) ($item['amount'] ?? 0);
            if ($amount > 0 && $amount < 500) {
                $hasSuspiciousSmall = true;
            } elseif ($amount >= 100_000_000) {
                $hasSuspiciousLarge = true;
            }

            $isIncome = ($item['type'] ?? 'expense') === 'income';
            $typeBadge = $isIncome ? '💰 <b>PEMASUKAN</b>' : '💸 <b>PENGELUARAN</b>';
            $amountFormatted = 'Rp '.number_format($amount, 0, ',', '.');
            $dateFormatted = Carbon::parse($item['transaction_date'])->locale('id')->translatedFormat('d M Y');
            $prefix = count($items) > 1 ? '#'.($index + 1).' • ' : '';
            $previewDesc = mb_strimwidth((string) $item['description'], 0, 1500, '...');

            $blocks[] = implode("\n", [
                "{$prefix}{$typeBadge}",
                "💵 Nominal: <b>{$amountFormatted}</b>",
                '🏷️ Kategori: '.e((string) ($item['category_name'] ?? 'Lainnya')),
                "📅 Tanggal: {$dateFormatted}",
                '📝 Deskripsi: '.e($previewDesc),
            ]);
        }

        if (! $isSaved) {
            if ($hasSuspiciousSmall) {
                $blocks[] = '⚠️ <i>Nominal di bawah Rp 500. Pastikan tidak lupa menulis satuan <b>rb</b> atau <b>jt</b>.</i>';
            }
            if ($hasSuspiciousLarge) {
                $blocks[] = '⚠️ <i>Nominal mencapai ≥ Rp 100 juta. Mohon periksa kembali jumlah angka nolnya.</i>';
            }

            $blocks[] = '<i>Periksa kembali rincian di atas. Klik <b>Simpan</b> jika sudah valid, atau <b>Batal</b> untuk mengulang.</i>';
        }

        return implode("\n\n", $blocks);
    }

    private function draftKeyboard(string $token): array
    {
        return [
            'inline_keyboard' => [
                [
                    ['text' => '✅ Simpan ke Pembukuan', 'callback_data' => "draft:confirm:{$token}"],
                ],
                [
                    ['text' => '🔄 Tukar Masuk/Keluar', 'callback_data' => "draft:toggle:{$token}"],
                    ['text' => '❌ Batal', 'callback_data' => "draft:cancel:{$token}"],
                ],
            ],
        ];
    }

    private function sendRecapMessage(int|string $chatId, User $user): void
    {
        $today = now()->format('Y-m-d');
        $monthStart = now()->startOfMonth()->format('Y-m-d');
        $monthEnd = now()->endOfMonth()->format('Y-m-d');
        $monthLabel = now()->locale('id')->translatedFormat('F Y');
        $yearStart = now()->startOfYear()->format('Y-m-d');
        $yearLabel = now()->format('Y');

        $todayIncome = (int) Transaction::where('user_id', $user->id)
            ->where('type', 'income')
            ->whereDate('transaction_date', $today)
            ->sum('amount');

        $todayExpense = (int) Transaction::where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereDate('transaction_date', $today)
            ->sum('amount');

        $monthIncome = (int) Transaction::where('user_id', $user->id)
            ->where('type', 'income')
            ->whereBetween('transaction_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $monthExpense = (int) Transaction::where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $monthCount = Transaction::where('user_id', $user->id)
            ->whereBetween('transaction_date', [$monthStart, $monthEnd])
            ->count();

        $yearIncome = (int) Transaction::where('user_id', $user->id)
            ->where('type', 'income')
            ->whereBetween('transaction_date', [$yearStart, $today])
            ->sum('amount');

        $yearExpense = (int) Transaction::where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$yearStart, $today])
            ->sum('amount');

        $yearCount = Transaction::where('user_id', $user->id)
            ->whereBetween('transaction_date', [$yearStart, $today])
            ->count();

        $todayNet = $todayIncome - $todayExpense;
        $monthNet = $monthIncome - $monthExpense;
        $yearNet = $yearIncome - $yearExpense;

        $lines = [
            '📊 <b>Ringkasan Keuangan SakuBot</b>',
            '',
            '<b>Hari Ini ('.now()->locale('id')->translatedFormat('d M Y').'):</b>',
            '• 💰 Pemasukan: <b>'.$this->formatRupiah($todayIncome).'</b>',
            '• 💸 Pengeluaran: <b>'.$this->formatRupiah($todayExpense).'</b>',
            '• ⚖️ Selisih: <b>'.$this->formatRupiah($todayNet, signed: true).'</b>',
            '',
            "<b>Bulan {$monthLabel} ({$monthCount} transaksi):</b>",
            '• 💰 Pemasukan: <b>'.$this->formatRupiah($monthIncome).'</b>',
            '• 💸 Pengeluaran: <b>'.$this->formatRupiah($monthExpense).'</b>',
            '• ⚖️ Selisih: <b>'.$this->formatRupiah($monthNet, signed: true).'</b>',
            '',
            "<b>Tahun {$yearLabel} (1 Jan – Sekarang, {$yearCount} transaksi):</b>",
            '• 💰 Pemasukan: <b>'.$this->formatRupiah($yearIncome).'</b>',
            '• 💸 Pengeluaran: <b>'.$this->formatRupiah($yearExpense).'</b>',
            '• ⚖️ Selisih: <b>'.$this->formatRupiah($yearNet, signed: true).'</b>',
        ];

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
    }

    private function sendTotalMenu(int|string $chatId): void
    {
        $message = implode("\n", [
            '🧮 <b>Hitung Total Keuangan</b>',
            '',
            'Pilih periode yang ingin Anda hitung:',
        ]);

        $this->telegram->sendMessage($chatId, $message, [
            'reply_markup' => $this->totalPeriodKeyboard(),
        ]);
    }

    private function totalPeriodKeyboard(?string $activePeriod = null): array
    {
        $label = fn (string $period, string $text): string => $activePeriod === $period ? "✅ {$text}" : $text;

        return [
            'inline_keyboard' => [
                [
                    ['text' => $label('today', '📅 Hari Ini'), 'callback_data' => 'total:today'],
                    ['text' => $label('week', '📆 Minggu Ini'), 'callback_data' => 'total:week'],
                ],
                [
                    ['text' => $label('month', '🗓️ Bulan Ini'), 'callback_data' => 'total:month'],
                    ['text' => $label('prev_month', '📋 Bulan Lalu'), 'callback_data' => 'total:prev_month'],
                ],
                [
                    ['text' => $label('year', '📈 Tahun Ini'), 'callback_data' => 'total:year'],
                    ['text' => $label('all', '🌐 Semua Waktu'), 'callback_data' => 'total:all'],
                ],
            ],
        ];
    }

    private function buildTotalReportMessage(User $user, string $period): string
    {
        $now = now();
        [$title, $start, $end] = match ($period) {
            'today' => [
                'Hari Ini ('.$now->copy()->locale('id')->translatedFormat('d M Y').')',
                $now->copy()->startOfDay(),
                $now->copy()->endOfDay(),
            ],
            'week' => [
                'Minggu Ini ('.$now->copy()->startOfWeek(Carbon::MONDAY)->locale('id')->translatedFormat('d M')
                .' – '.$now->copy()->endOfWeek(Carbon::SUNDAY)->locale('id')->translatedFormat('d M Y').')',
                $now->copy()->startOfWeek(Carbon::MONDAY),
                $now->copy()->endOfWeek(Carbon::SUNDAY),
            ],
            'prev_month' => [
                'Bulan Lalu ('.$now->copy()->subMonthNoOverflow()->locale('id')->translatedFormat('F Y').')',
                $now->copy()->subMonthNoOverflow()->startOfMonth(),
                $now->copy()->subMonthNoOverflow()->endOfMonth(),
            ],
            'year' => [
                'Tahun '.$now->format('Y').' (1 Jan – Sekarang)',
                $now->copy()->startOfYear(),
                $now->copy()->endOfDay(),
            ],
            'all' => [
                'Semua Waktu',
                null,
                null,
            ],
            default => [
                'Bulan Ini ('.$now->copy()->locale('id')->translatedFormat('F Y').')',
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
            ],
        };

        $query = Transaction::query()->where('user_id', $user->id);
        if ($start !== null && $end !== null) {
            $query->whereBetween('transaction_date', [
                $start->format('Y-m-d'),
                $end->format('Y-m-d'),
            ]);
        }

        $income = (int) (clone $query)->where('type', 'income')->sum('amount');
        $expense = (int) (clone $query)->where('type', 'expense')->sum('amount');
        $count = (clone $query)->count();
        $net = $income - $expense;

        $lines = [
            '🧮 <b>Total Keuangan — '.e($title).'</b>',
            '',
            '• 💰 Total Pemasukan: <b>'.$this->formatRupiah($income).'</b>',
            '• 💸 Total Pengeluaran: <b>'.$this->formatRupiah($expense).'</b>',
            '• ⚖️ Selisih: <b>'.$this->formatRupiah($net, signed: true).'</b>',
            "• 🧾 Jumlah Transaksi: <b>{$count}</b>",
        ];

        $topCategories = (clone $query)
            ->where('type', 'expense')
            ->with('category:id,name')
            ->get()
            ->groupBy(fn (Transaction $t) => $t->category?->name ?? 'Lainnya')
            ->map(fn ($group) => (int) $group->sum('amount'))
            ->sortDesc()
            ->take(3);

        if ($topCategories->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '<b>Pengeluaran Terbanyak:</b>';
            foreach ($topCategories as $catName => $catTotal) {
                $lines[] = '  - '.e((string) $catName).': <b>'.$this->formatRupiah($catTotal).'</b>';
            }
        }

        $lines[] = '';
        $lines[] = '<i>Klik tombol di bawah untuk ganti periode lain:</i>';

        return implode("\n", $lines);
    }

    private function sendDashboardLink(int|string $chatId, User $user): void
    {
        $signedUrl = URL::temporarySignedRoute(
            'telegram.dashboard.login',
            now()->addMinutes(15),
            ['user' => $user->id]
        );

        $options = [];
        if (str_starts_with($signedUrl, 'https://')) {
            $options['reply_markup'] = [
                'inline_keyboard' => [
                    [
                        ['text' => '📊 Buka Dashboard SakuBot', 'url' => $signedUrl],
                    ],
                ],
            ];
        }

        $safeUrl = e($signedUrl);
        $message = implode("\n", [
            '📊 <b>Akses Dashboard SakuBot</b>',
            '',
            'Klik tautan berikut untuk masuk otomatis ke dashboard (berlaku 15 menit):',
            $safeUrl,
        ]);

        $this->telegram->sendMessage($chatId, $message, $options);
    }

    private function sendStartMessage(int|string $chatId): void
    {
        $message = implode("\n", [
            '👋 <b>Selamat datang di SakuBot!</b>',
            '',
            'Kirim catatan keuangan dengan bahasa bebas (boleh deskripsi panjang). Jika lupa menulis nominalnya, bot akan menanyakannya terlebih dahulu, lalu menampilkan <b>Preview Draft</b> sebelum disimpan:',
            '• <i>beli bahan kemasan 10 pack dari Toko Maju 250rb nota #04</i>',
            '• <i>beli tepung terigu 10 sak dari Toko Makmur</i> (nanti ditanya harganya)',
            '• <i>kemarin terima pelunasan invoice Pak Budi 1.5jt</i>',
            '',
            '<b>Perintah tersedia:</b>',
            '/total — Hitung total dengan pilihan filter (Hari Ini, Minggu Ini, Bulan Ini, dll)',
            '/rekap — Ringkasan lengkap hari ini, bulan ini, dan tahun ini',
            '/dashboard — Link login cepat ke Web Dashboard',
            '/batal — Batalkan catatan yang sedang tertunda',
            '/ping — Cek status bot & waktu WITA',
            '/id — Lihat Telegram User ID Anda',
        ]);

        $this->telegram->sendMessage($chatId, $message);
    }

    private function formatRupiah(int $amount, bool $signed = false): string
    {
        $prefix = '';
        if ($signed && $amount > 0) {
            $prefix = '+';
        } elseif ($amount < 0) {
            $prefix = '-';
        }

        return $prefix.'Rp '.number_format(abs($amount), 0, ',', '.');
    }

    private function draftKey(string $token): string
    {
        return "telegram_draft:{$token}";
    }

    private function pendingKey(int $userId): string
    {
        return "telegram_pending:{$userId}";
    }

    private function isAllowedUser(string $fromId): bool
    {
        $allowedId = trim((string) config('services.telegram.allowed_user_id'));

        if ($allowedId === '') {
            return true;
        }

        return hash_equals($allowedId, $fromId);
    }

    private function resolveAndSyncUser(string $fromId): ?User
    {
        $user = User::where('telegram_id', $fromId)->first();
        if ($user) {
            return $user;
        }

        $allowedId = trim((string) config('services.telegram.allowed_user_id'));
        if ($allowedId !== '' && hash_equals($allowedId, $fromId)) {
            $primary = User::whereNull('telegram_id')->orderBy('id')->first();
            if ($primary) {
                $primary->update(['telegram_id' => $fromId]);

                return $primary;
            }
        }

        return User::orderBy('id')->first();
    }
}
