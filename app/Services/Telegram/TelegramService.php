<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramService
{
    private const MAX_MESSAGE_LENGTH = 4000;

    public function isConfigured(): bool
    {
        return filled(config('services.telegram.bot_token'));
    }

    public function getMe(): array
    {
        return $this->request('getMe');
    }

    public function getBotUsername(): ?string
    {
        $configured = trim((string) config('services.telegram.bot_username'));
        if ($configured !== '') {
            return ltrim($configured, '@');
        }

        return Cache::remember('telegram_bot_username', now()->addDay(), function () {
            $me = $this->getMe();
            $username = data_get($me, 'result.username');

            return is_string($username) && $username !== '' ? $username : null;
        });
    }

    public function sendChatAction(int|string $chatId, string $action = 'typing'): array
    {
        return $this->request('sendChatAction', [
            'chat_id' => $chatId,
            'action' => $action,
        ]);
    }

    public function sendMessage(int|string $chatId, string $text, array $options = []): array
    {
        return $this->request('sendMessage', array_merge([
            'chat_id' => $chatId,
            'text' => $this->truncateText($text),
            'parse_mode' => 'HTML',
        ], $options));
    }

    public function editMessageText(int|string $chatId, int $messageId, string $text, array $options = []): array
    {
        return $this->request('editMessageText', array_merge([
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $this->truncateText($text),
            'parse_mode' => 'HTML',
        ], $options));
    }

    public function answerCallbackQuery(string $callbackQueryId, ?string $text = null): array
    {
        $payload = ['callback_query_id' => $callbackQueryId];

        if ($text !== null) {
            $payload['text'] = mb_substr($text, 0, 200);
        }

        return $this->request('answerCallbackQuery', $payload);
    }

    public function setWebhook(string $url, ?string $secretToken = null): array
    {
        $payload = [
            'url' => $url,
            'allowed_updates' => ['message', 'callback_query'],
        ];

        if (filled($secretToken)) {
            $payload['secret_token'] = $secretToken;
        }

        return $this->request('setWebhook', $payload);
    }

    public function deleteWebhook(bool $dropPendingUpdates = false): array
    {
        return $this->request('deleteWebhook', [
            'drop_pending_updates' => $dropPendingUpdates,
        ]);
    }

    private function truncateText(string $text): string
    {
        if (mb_strlen($text) <= self::MAX_MESSAGE_LENGTH) {
            return $text;
        }

        return mb_substr($text, 0, self::MAX_MESSAGE_LENGTH - 3).'...';
    }

    private function client(int $timeout = 15): PendingRequest
    {
        $token = (string) config('services.telegram.bot_token');

        return Http::baseUrl("https://api.telegram.org/bot{$token}")
            ->timeout($timeout)
            ->acceptJson();
    }

    private function request(string $method, array $payload = [], int $timeout = 15): array
    {
        if (! $this->isConfigured()) {
            Log::warning("TelegramService: bot_token belum dikonfigurasi saat memanggil {$method}.");

            return ['ok' => false, 'description' => 'Bot token not configured'];
        }

        try {
            $response = $this->client($timeout)->post($method, $payload);
            $data = $response->json() ?? [];

            if (! $response->successful() || ! ($data['ok'] ?? false)) {
                Log::warning("Telegram API error on {$method}", [
                    'status' => $response->status(),
                    'response' => $data,
                ]);
            }

            return $data;
        } catch (Throwable $e) {
            Log::error("Telegram API exception on {$method}: {$e->getMessage()}");

            return ['ok' => false, 'description' => $e->getMessage()];
        }
    }
}
