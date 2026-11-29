<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreTransactionRequest;
use App\Models\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function store(StoreTransactionRequest $request): RedirectResponse
    {
        Transaction::create([
            ...$request->validated(),
            'user_id' => $request->user()->id,
            'category_id' => null,
            'source' => 'web',
            'recorded_by_name' => $request->user()->name,
        ]);

        return back()->with('success', 'Transaksi berhasil ditambahkan.');
    }

    public function update(StoreTransactionRequest $request, Transaction $transaction): RedirectResponse
    {
        abort_unless($transaction->user_id === $request->user()->id, 403);

        $transaction->update($request->validated());

        return back()->with('success', 'Transaksi berhasil diperbarui.');
    }

    public function destroy(Request $request, Transaction $transaction): RedirectResponse
    {
        abort_unless($transaction->user_id === $request->user()->id, 403);

        $transaction->delete();

        return back()->with('success', 'Transaksi dipindahkan ke sampah.');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        Transaction::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('id', $validated['ids'])
            ->delete();

        return back()->with('success', 'Transaksi terpilih dipindahkan ke sampah.');
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $transaction = Transaction::onlyTrashed()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $transaction->restore();

        return back()->with('success', 'Transaksi berhasil dipulihkan.');
    }

    public function bulkRestore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        Transaction::onlyTrashed()
            ->where('user_id', $request->user()->id)
            ->whereIn('id', $validated['ids'])
            ->restore();

        return back()->with('success', 'Transaksi terpilih berhasil dipulihkan.');
    }

    public function forceDelete(Request $request, int $id): RedirectResponse
    {
        $transaction = Transaction::onlyTrashed()
            ->where('user_id', $request->user()->id)
            ->findOrFail($id);

        $transaction->forceDelete();

        return back()->with('success', 'Transaksi dihapus permanen.');
    }
}
