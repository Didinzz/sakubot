<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramService;
use Illuminate\Console\Command;

class TelegramSetWebhookCommand extends Command
{
    protected $signature = 'telegram:set-webhook {url? : URL HTTPS dasar aplikasi (mis. https://domainanda.com)}';

    protected $description = 'Daftarkan URL Webhook Telegram ke Telegram Bot API';

    public function handle(TelegramService $telegram): int
    {
        if (! $telegram->isConfigured()) {
            $this->error('TELEGRAM_BOT_TOKEN belum diisi di file .env.');

            return self::FAILURE;
        }

        $baseUrl = rtrim((string) ($this->argument('url') ?: config('app.url')), '/');

        if (! str_starts_with($baseUrl, 'https://')) {
            $this->error("URL webhook harus diawali https:// (saat ini: {$baseUrl}).");

            return self::FAILURE;
        }

        $webhookUrl = "{$baseUrl}/api/telegram/webhook";
        $secret = (string) config('services.telegram.webhook_secret');

        $response = $telegram->setWebhook($webhookUrl, $secret);

        if (! ($response['ok'] ?? false)) {
            $this->error('Gagal setWebhook: '.($response['description'] ?? 'Unknown error'));

            return self::FAILURE;
        }

        $this->info("Webhook berhasil didaftarkan ke: {$webhookUrl}");

        return self::SUCCESS;
    }
}
