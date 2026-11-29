<?php

namespace Tests\Unit;

use App\Services\AI\TransactionParserService;
use App\Services\Telegram\TelegramService;
use App\Services\Telegram\TelegramUpdateHandler;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramUpdateHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.telegram.bot_token' => 'test-token',
            'services.telegram.allowed_user_id' => '1122682696',
        ]);
    }

    public function test_ignores_duplicate_update_id_retries(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true]),
        ]);

        $handler = new TelegramUpdateHandler(
            new TelegramService(),
            new TransactionParserService(),
        );

        $update = [
            'update_id' => 999888,
            'message' => [
                'chat' => ['id' => 1122682696],
                'from' => ['id' => 1122682696],
                'text' => '/id',
            ],
        ];

        $handler->handle($update);
        $handler->handle($update);

        Http::assertSentCount(1);
    }

    public function test_formats_warning_for_suspicious_small_amount(): void
    {
        $handler = new TelegramUpdateHandler(
            new TelegramService(),
            new TransactionParserService(),
        );

        $method = new \ReflectionMethod($handler, 'formatDraftMessage');
        $method->setAccessible(true);

        $html = $method->invoke($handler, [
            [
                'type' => 'expense',
                'amount' => 25,
                'category_name' => 'Makan & Minum',
                'transaction_date' => '2026-11-28',
                'description' => 'Beli kopi',
            ],
        ], false);

        $this->assertStringContainsString('Nominal di bawah Rp 500', $html);
        $this->assertStringContainsString('PREVIEW DRAFT', $html);
    }

    public function test_send_chat_action_calls_telegram_api(): void
    {
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => true]),
        ]);

        $telegram = new TelegramService();
        $telegram->sendChatAction(1122682696, 'typing');

        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), 'sendChatAction')
                && $request['action'] === 'typing'
                && $request['chat_id'] === 1122682696;
        });
    }

    public function test_total_period_keyboard_marks_active_period(): void
    {
        $handler = new TelegramUpdateHandler(
            new TelegramService(),
            new TransactionParserService(),
        );

        $method = new \ReflectionMethod($handler, 'totalPeriodKeyboard');
        $method->setAccessible(true);

        $keyboard = $method->invoke($handler, 'week');

        $this->assertSame('total:today', $keyboard['inline_keyboard'][0][0]['callback_data']);
        $this->assertSame('total:week', $keyboard['inline_keyboard'][0][1]['callback_data']);
        $this->assertStringStartsWith('✅', $keyboard['inline_keyboard'][0][1]['text']);
        $this->assertSame('total:year', $keyboard['inline_keyboard'][2][0]['callback_data']);
        $this->assertSame('total:all', $keyboard['inline_keyboard'][2][1]['callback_data']);
    }

    public function test_formats_multi_item_multi_date_draft_with_totals_and_weekday(): void
    {
        $handler = new TelegramUpdateHandler(
            new TelegramService(),
            new TransactionParserService(),
        );

        $method = new \ReflectionMethod($handler, 'formatDraftMessage');
        $method->setAccessible(true);

        $html = $method->invoke($handler, [
            [
                'type' => 'expense',
                'amount' => 1200000,
                'transaction_date' => '2026-11-27',
                'description' => 'Beli tepung terigu 10 sak',
            ],
            [
                'type' => 'income',
                'amount' => 2500000,
                'transaction_date' => '2026-11-28',
                'description' => 'Terima penjualan toko A',
            ],
        ], false);

        $this->assertStringContainsString('(2 transaksi)', $html);
        $this->assertStringContainsString('#1 • 💸', $html);
        $this->assertStringContainsString('#2 • 💰', $html);
        $this->assertStringContainsString('Jumat, 27 Nov 2026', $html);
        $this->assertStringContainsString('Sabtu, 28 Nov 2026', $html);
        $this->assertStringContainsString('Total Masuk', $html);
        $this->assertStringContainsString('Total Keluar', $html);
    }
}
