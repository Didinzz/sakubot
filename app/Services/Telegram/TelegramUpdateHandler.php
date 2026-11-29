<?php

namespace App\Services\Telegram;

use App\Models\BotMember;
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
        $fromUsername = $message['from']['username'] ?? null;
        $text = trim((string) ($message['text'] ?? ''));

        if (! $chatId || ! $fromId) {
            return;
        }

        $fromIdStr = (string) $fromId;

        if ($text === '/id') {
            $this->telegram->sendMessage(
                $chatId,
                "🆔 Telegram User ID Anda: <code>{$fromIdStr}</code>"
            );

            return;
        }

        // Tangani klaim undangan link: /start inv_<token>
        if (preg_match('/^\/start\s+inv_([A-Za-z0-9]+)$/', $text, $inviteMatch)) {
            $this->claimInviteToken($chatId, $fromIdStr, $fromUsername, $inviteMatch[1]);

            return;
        }

        $actor = $this->resolveTelegramActor($fromIdStr);
        if (! $actor) {
            $this->telegram->sendMessage(
                $chatId,
                "⛔ Akses ditolak. Bot ini khusus untuk pengguna yang diundang.\n\nMinta link undangan ke pemilik akun atau kirim ID ini: <code>{$fromIdStr}</code>"
            );

            return;
        }

        /** @var User $user */
        $user = $actor['user'];
        $isOwner = $actor['is_owner'];
        $actorName = $actor['actor_name'];

        if (str_starts_with($text, '/start')) {
            $this->sendStartMessage($chatId, $isOwner, $actorName);

            return;
        }

        if ($text === '/ping') {
            $nowWita = now()->format('d M Y H:i:s');
            $roleLabel = $isOwner ? 'Pemilik' : 'Anggota';
            $this->telegram->sendMessage(
                $chatId,
                "🏓 <b>Pong!</b> SakuBot aktif.\n👤 Akun: <b>".e($actorName)."</b> ({$roleLabel})\n🕒 Waktu WITA: <code>{$nowWita}</code>"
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
            if (! $isOwner) {
                $this->telegram->sendMessage(
                    $chatId,
                    '🔒 Link login cepat dashboard web hanya tersedia untuk pemilik pembukuan. Gunakan /rekap atau /total untuk melihat ringkasan di Telegram.'
                );

                return;
            }

            $this->sendDashboardLink($chatId, $user);

            return;
        }

        if (preg_match('/^\/undang(?:\s+(.*))?$/s', $text, $inviteCmd)) {
            if (! $isOwner) {
                $this->telegram->sendMessage($chatId, '⛔ Hanya pemilik pembukuan yang dapat membuat undangan.');

                return;
            }

            $inviteName = trim((string) ($inviteCmd[1] ?? ''));
            if ($inviteName === '') {
                $this->telegram->sendMessage(
                    $chatId,
                    "ℹ️ Sertakan nama orang yang ingin diundang.\nContoh: <code>/undang Papa</code>"
                );

                return;
            }

            $this->createInviteFromTelegram($chatId, $user, $inviteName);

            return;
        }

        if ($text === '/batal') {
            Cache::forget($this->pendingKey($fromIdStr));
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

        $pending = Cache::get($this->pendingKey($fromIdStr));
        if (is_array($pending)) {
            $this->handlePendingFollowUp($chatId, $fromIdStr, $user, $actorName, $text, $pending);

            return;
        }

        $this->createDraftPreview($chatId, $fromIdStr, $user, $actorName, $text);
    }

    private function claimInviteToken(int|string $chatId, string $fromId, ?string $fromUsername, string $token): void
    {
        $existingActor = $this->resolveTelegramActor($fromId);
        if ($existingActor) {
            $this->telegram->sendMessage(
                $chatId,
                '✅ Akun Telegram Anda (<b>'.e($existingActor['actor_name']).'</b>) sudah aktif di SakuBot. Anda bisa langsung mengirim catatan transaksi!'
            );

            return;
        }

        $invite = BotMember::with('owner')->where('invite_token', $token)->first();
        if (! $invite || $invite->isExpired()) {
            $this->telegram->sendMessage(
                $chatId,
                '⚠️ Link undangan tidak valid, sudah dipakai, atau telah kedaluwarsa. Minta link baru kepada pemilik pembukuan.'
            );

            return;
        }

        $invite->update([
            'telegram_id' => $fromId,
            'telegram_username' => $fromUsername,
            'invite_token' => null,
            'invite_expires_at' => null,
            'joined_at' => now(),
            'is_active' => true,
        ]);

        $this->telegram->sendMessage(
            $chatId,
            implode("\n", [
                '🎉 <b>Selamat datang di SakuBot, '.e($invite->name).'!</b>',
                '',
                'Akses Telegram Anda sudah aktif. Anda sekarang bisa langsung mengirim catatan pemasukan dan pengeluaran bisnis di chat ini.',
                '',
                'Contoh: <i>beli tepung terigu 10 sak 1.250.000</i>',
                'Ketik /start kapan saja untuk melihat panduan perintah.',
            ])
        );

        $ownerTelegramId = $invite->owner?->telegram_id;
        if ($ownerTelegramId && $ownerTelegramId !== $fromId) {
            $usernameText = $fromUsername ? " (@{$fromUsername})" : '';
            $this->telegram->sendMessage(
                $ownerTelegramId,
                '🔔 <b>'.e($invite->name)."</b>{$usernameText} baru saja bergabung ke SakuBot menggunakan link undangan."
            );
        }
    }

    private function createInviteFromTelegram(int|string $chatId, User $owner, string $inviteName): void
    {
        $botUsername = $this->telegram->getBotUsername();
        if (! $botUsername) {
            $this->telegram->sendMessage(
                $chatId,
                '⚠️ Username bot belum terdeteksi. Pastikan bot token benar atau buat undangan melalui menu Akses Bot di Web.'
            );

            return;
        }

        $token = Str::random(16);
        $member = BotMember::create([
            'user_id' => $owner->id,
            'name' => mb_substr($inviteName, 0, 100),
            'invite_token' => $token,
            'invite_expires_at' => now()->addHours(24),
            'is_active' => true,
        ]);

        $inviteUrl = "https://t.me/{$botUsername}?start=inv_{$token}";

        $this->telegram->sendMessage(
            $chatId,
            implode("\n", [
                '🔗 <b>Link Undangan Dibuat</b>',
                '👤 Untuk: <b>'.e($member->name).'</b>',
                '',
                'Teruskan link berikut ke orang tersebut (berlaku 24 jam, hanya 1x pakai):',
                e($inviteUrl),
            ])
        );
    }

    private function handlePendingFollowUp(
        int|string $chatId,
        string $fromId,
        User $user,
        string $actorName,
        string $text,
        array $pending
    ): void {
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
                    Cache::put($this->pendingKey($fromId), $pending, now()->addMinutes(30));
                    $this->sendAskAmountMessage($chatId, $fromId, $items);

                    return;
                }

                Cache::forget($this->pendingKey($fromId));
                $this->sendDraftPreviewCard($chatId, $fromId, $user->id, $actorName, $rawMessage, $items);

                return;
            }
        }

        Cache::forget($this->pendingKey($fromId));
        $this->createDraftPreview($chatId, $fromId, $user, $actorName, $text, $pending['raw_message'] ?? null);
    }

    private function createDraftPreview(
        int|string $chatId,
        string $fromId,
        User $user,
        string $actorName,
        string $text,
        ?string $pendingContext = null
    ): void {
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
                $this->pendingKey($fromId),
                [
                    'user_id' => $user->id,
                    'actor_telegram_id' => $fromId,
                    'recorded_by_name' => $actorName,
                    'chat_id' => $chatId,
                    'raw_message' => $rawMessage,
                    'items' => $result['items'],
                ],
                now()->addMinutes(30)
            );

            $this->sendAskAmountMessage($chatId, $fromId, $result['items']);

            return;
        }

        $this->sendDraftPreviewCard($chatId, $fromId, $user->id, $actorName, $rawMessage, $result['items']);
    }

    private function sendAskAmountMessage(int|string $chatId, string $fromId, array $items): void
    {
        $missingIndex = 0;
        $missingItem = $items[0];
        foreach ($items as $idx => $item) {
            if (($item['amount'] ?? 0) <= 0) {
                $missingIndex = $idx;
                $missingItem = $item;
                break;
            }
        }

        $isIncome = ($missingItem['type'] ?? 'expense') === 'income';
        $typeBadge = $isIncome ? '💰 <b>PEMASUKAN</b>' : '💸 <b>PENGELUARAN</b>';
        $dateFormatted = Carbon::parse($missingItem['transaction_date'])->locale('id')->translatedFormat('l, d M Y');
        $itemLabel = count($items) > 1
            ? ' (Item #'.($missingIndex + 1).' dari '.count($items).')'
            : '';

        $message = implode("\n", [
            "❓ <b>Nominal Belum Disebutkan{$itemLabel}</b>",
            '',
            $typeBadge,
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
                        ['text' => '❌ Batal', 'callback_data' => "pending:cancel:{$fromId}"],
                    ],
                ],
            ],
        ]);
    }

    private function sendDraftPreviewCard(
        int|string $chatId,
        string $fromId,
        int $userId,
        string $actorName,
        string $rawMessage,
        array $items
    ): void {
        $token = Str::lower(Str::random(10));
        $draft = [
            'user_id' => $userId,
            'actor_telegram_id' => $fromId,
            'recorded_by_name' => $actorName,
            'chat_id' => $chatId,
            'raw_message' => $rawMessage,
            'items' => $items,
        ];

        Cache::put($this->draftKey($token), $draft, now()->addHours(2));

        $this->telegram->sendMessage(
            $chatId,
            $this->formatDraftMessage($draft['items'], isSaved: false, recordedByName: $actorName),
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

        $actor = $fromId ? $this->resolveTelegramActor((string) $fromId) : null;
        if (! $actor) {
            $this->telegram->answerCallbackQuery($callbackId, 'Akses ditolak.');

            return;
        }

        if (preg_match('/^total:(today|week|month|prev_month|year|all)$/', $data, $totalMatches)) {
            $period = $totalMatches[1];
            $messageText = $this->buildTotalReportMessage($actor['user'], $period);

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
            Cache::forget($this->pendingKey($pendingMatches[1]));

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

            $updatedItems = [];
            $newTypeLabel = '';

            foreach ($draft['items'] as $item) {
                $nextType = ($item['type'] ?? 'expense') === 'expense' ? 'income' : 'expense';
                $item['type'] = $nextType;
                $item['category_id'] = null;
                $updatedItems[] = $item;
                $newTypeLabel = $nextType === 'income' ? 'Pemasukan' : 'Pengeluaran';
            }

            $draft['items'] = $updatedItems;
            Cache::put($cacheKey, $draft, now()->addHours(2));

            if ($chatId && $messageId) {
                $this->telegram->editMessageText(
                    $chatId,
                    (int) $messageId,
                    $this->formatDraftMessage(
                        $draft['items'],
                        isSaved: false,
                        recordedByName: $draft['recorded_by_name'] ?? $actor['actor_name']
                    ),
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

        $recordedBy = $draft['recorded_by_name'] ?? $actor['actor_name'];

        DB::transaction(function () use ($draft, $messageId, $recordedBy): void {
            foreach ($draft['items'] as $item) {
                Transaction::create([
                    'user_id' => $draft['user_id'],
                    'category_id' => null,
                    'type' => $item['type'],
                    'amount' => $item['amount'],
                    'description' => $item['description'],
                    'transaction_date' => $item['transaction_date'],
                    'raw_message' => $draft['raw_message'],
                    'source' => 'telegram',
                    'recorded_by_name' => $recordedBy,
                    'telegram_message_id' => $messageId ? (int) $messageId : null,
                ]);
            }
        });

        if ($chatId && $messageId) {
            $this->telegram->editMessageText(
                $chatId,
                (int) $messageId,
                $this->formatDraftMessage($draft['items'], isSaved: true, recordedByName: $recordedBy),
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

    private function formatDraftMessage(array $items, bool $isSaved, ?string $recordedByName = null): string
    {
        $count = count($items);
        $header = $isSaved
            ? '✅ <b>TERSIMPAN KE PEMBUKUAN</b>'
            : '⏳ <b>PREVIEW DRAFT (Belum Tersimpan)</b>';

        if ($count > 1) {
            $header .= " ({$count} transaksi)";
        }

        if ($recordedByName) {
            $header .= "\n👤 Penginput: <b>".e($recordedByName).'</b>';
        }

        $blocks = [$header];
        $hasSuspiciousSmall = false;
        $hasSuspiciousLarge = false;
        $totalIncome = 0;
        $totalExpense = 0;
        $descLimit = $count > 4 ? 350 : 1500;

        foreach ($items as $index => $item) {
            $amount = (int) ($item['amount'] ?? 0);
            if ($amount > 0 && $amount < 500) {
                $hasSuspiciousSmall = true;
            } elseif ($amount >= 100_000_000) {
                $hasSuspiciousLarge = true;
            }

            $isIncome = ($item['type'] ?? 'expense') === 'income';
            if ($isIncome) {
                $totalIncome += $amount;
            } else {
                $totalExpense += $amount;
            }

            $typeBadge = $isIncome ? '💰 <b>PEMASUKAN</b>' : '💸 <b>PENGELUARAN</b>';
            $amountFormatted = 'Rp '.number_format($amount, 0, ',', '.');
            $dateFormatted = Carbon::parse($item['transaction_date'])->locale('id')->translatedFormat('l, d M Y');
            $prefix = $count > 1 ? '#'.($index + 1).' • ' : '';
            $previewDesc = mb_strimwidth((string) $item['description'], 0, $descLimit, '...');

            $blocks[] = implode("\n", [
                "{$prefix}{$typeBadge}",
                "💵 Nominal: <b>{$amountFormatted}</b>",
                "📅 Tanggal: {$dateFormatted}",
                '📝 Deskripsi: '.e($previewDesc),
            ]);
        }

        if ($count > 1) {
            $summaryLines = ["📦 <b>Ringkasan {$count} Transaksi:</b>"];
            if ($totalIncome > 0) {
                $summaryLines[] = '• 💰 Total Masuk: <b>'.$this->formatRupiah($totalIncome).'</b>';
            }
            if ($totalExpense > 0) {
                $summaryLines[] = '• 💸 Total Keluar: <b>'.$this->formatRupiah($totalExpense).'</b>';
            }
            $blocks[] = implode("\n", $summaryLines);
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
            '',
            '<i>Klik tombol di bawah untuk ganti periode lain:</i>',
        ];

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

    private function sendStartMessage(int|string $chatId, bool $isOwner, string $actorName): void
    {
        $lines = [
            '👋 <b>Selamat datang di SakuBot, '.e($actorName).'!</b>',
            '',
            'Kirim catatan keuangan dengan bahasa bebas (boleh deskripsi panjang, bahkan banyak transaksi sekaligus dalam satu chat). Jika lupa menulis nominalnya, bot akan menanyakannya terlebih dahulu, lalu menampilkan <b>Preview Draft</b> sebelum disimpan:',
            '• <i>beli bahan kemasan 10 pack dari Toko Maju 250rb nota #04</i>',
            '• <i>kemarin beli tepung 1.2jt &amp; ongkir 150rb, hari ini terima penjualan 2.5jt</i>',
            '• <i>beli tepung terigu 10 sak dari Toko Makmur</i> (nanti ditanya harganya)',
            '',
            '<b>Perintah tersedia:</b>',
            '/total — Hitung total dengan pilihan filter (Hari Ini, Minggu Ini, Bulan Ini, dll)',
            '/rekap — Ringkasan lengkap hari ini, bulan ini, dan tahun ini',
            '/batal — Batalkan catatan yang sedang tertunda',
            '/ping — Cek status bot & waktu WITA',
            '/id — Lihat Telegram User ID Anda',
        ];

        if ($isOwner) {
            $lines[] = '/undang Nama — Buat link undangan sekali pakai untuk anggota baru';
            $lines[] = '/dashboard — Link login cepat ke Web Dashboard';
        }

        $this->telegram->sendMessage($chatId, implode("\n", $lines));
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

    private function pendingKey(string $fromId): string
    {
        return "telegram_pending:{$fromId}";
    }

    private function resolveTelegramActor(string $fromId): ?array
    {
        $owner = User::where('telegram_id', $fromId)->first();
        if ($owner) {
            return [
                'user' => $owner,
                'is_owner' => true,
                'actor_name' => $owner->name,
                'member' => null,
            ];
        }

        $allowedId = trim((string) config('services.telegram.allowed_user_id'));
        if ($allowedId !== '' && hash_equals($allowedId, $fromId)) {
            $primary = User::orderBy('id')->first();
            if ($primary) {
                if ($primary->telegram_id === null) {
                    $primary->update(['telegram_id' => $fromId]);
                }

                return [
                    'user' => $primary,
                    'is_owner' => true,
                    'actor_name' => $primary->name,
                    'member' => null,
                ];
            }
        }

        $member = BotMember::with('owner')
            ->where('telegram_id', $fromId)
            ->where('is_active', true)
            ->first();

        if ($member && $member->owner) {
            return [
                'user' => $member->owner,
                'is_owner' => false,
                'actor_name' => $member->name,
                'member' => $member,
            ];
        }

        return null;
    }
}
