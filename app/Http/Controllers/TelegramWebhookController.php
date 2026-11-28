<?php

namespace App\Http\Controllers;

use App\Services\Telegram\TelegramUpdateHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramUpdateHandler $handler): JsonResponse
    {
        $expectedSecret = (string) config('services.telegram.webhook_secret');
        $incomingSecret = (string) $request->header('X-Telegram-Bot-Api-Secret-Token', '');

        if ($expectedSecret !== '' && ! hash_equals($expectedSecret, $incomingSecret)) {
            return response()->json(['ok' => false, 'message' => 'Unauthorized'], 403);
        }

        $handler->handle($request->all());

        return response()->json(['ok' => true]);
    }
}
