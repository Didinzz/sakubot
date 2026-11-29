<?php

use App\Http\Controllers\BotMemberController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TransactionController;
use App\Models\User;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'history'])->name('dashboard');
    Route::get('/grafik', [DashboardController::class, 'charts'])->name('charts');
    Route::get('/akses-bot', [BotMemberController::class, 'index'])->name('bot-members.index');
});

Route::middleware('auth')->group(function () {
    Route::post('/akses-bot', [BotMemberController::class, 'store'])->name('bot-members.store');
    Route::patch('/akses-bot/{botMember}/toggle', [BotMemberController::class, 'toggle'])->name('bot-members.toggle');
    Route::delete('/akses-bot/{botMember}', [BotMemberController::class, 'destroy'])->name('bot-members.destroy');

    Route::post('/transactions', [TransactionController::class, 'store'])->name('transactions.store');
    Route::delete('/transactions/bulk', [TransactionController::class, 'bulkDestroy'])->name('transactions.bulk-destroy');
    Route::post('/transactions/bulk-restore', [TransactionController::class, 'bulkRestore'])->name('transactions.bulk-restore');
    Route::put('/transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
    Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');
    Route::post('/transactions/{id}/restore', [TransactionController::class, 'restore'])->name('transactions.restore');
    Route::delete('/transactions/{id}/force', [TransactionController::class, 'forceDelete'])->name('transactions.force-delete');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::get('/telegram/access/{user}', function (Request $request, User $user) {
    Auth::login($user);
    $request->session()->regenerate();

    return redirect()->route('dashboard');
})->middleware('signed')->name('telegram.dashboard.login');

require __DIR__.'/auth.php';
