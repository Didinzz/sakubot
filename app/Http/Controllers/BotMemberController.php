<?php

namespace App\Http\Controllers;

use App\Models\BotMember;
use App\Services\Telegram\TelegramService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BotMemberController extends Controller
{
    public function index(Request $request, TelegramService $telegram): Response
    {
        $user = $request->user();
        $botUsername = $telegram->getBotUsername();

        $members = BotMember::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->get()
            ->map(function (BotMember $member) use ($botUsername) {
                $isPending = $member->isPending();
                $inviteUrl = ($isPending && $botUsername)
                    ? "https://t.me/{$botUsername}?start=inv_{$member->invite_token}"
                    : null;

                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'telegram_id' => $member->telegram_id,
                    'telegram_username' => $member->telegram_username,
                    'is_pending' => $isPending,
                    'is_expired' => $isPending && $member->isExpired(),
                    'is_active' => $member->is_active,
                    'invite_url' => $inviteUrl,
                    'invite_expires_at' => $member->invite_expires_at?->locale('id')->translatedFormat('d M Y H:i'),
                    'joined_at' => $member->joined_at?->locale('id')->translatedFormat('d M Y H:i'),
                ];
            })
            ->values();

        return Inertia::render('BotMembers', [
            'members' => $members,
            'botUsername' => $botUsername,
            'ownerTelegramId' => $user->telegram_id,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
        ], [
            'name.required' => 'Nama anggota wajib diisi.',
        ]);

        BotMember::create([
            'user_id' => $request->user()->id,
            'name' => trim($validated['name']),
            'invite_token' => Str::random(16),
            'invite_expires_at' => now()->addHours(24),
            'is_active' => true,
        ]);

        return back()->with('success', 'Link undangan berhasil dibuat.');
    }

    public function toggle(Request $request, BotMember $botMember): RedirectResponse
    {
        abort_unless($botMember->user_id === $request->user()->id, 403);

        $botMember->update([
            'is_active' => ! $botMember->is_active,
        ]);

        return back()->with('success', 'Status anggota diperbarui.');
    }

    public function destroy(Request $request, BotMember $botMember): RedirectResponse
    {
        abort_unless($botMember->user_id === $request->user()->id, 403);

        $botMember->delete();

        return back()->with('success', 'Akses anggota berhasil dihapus.');
    }
}
