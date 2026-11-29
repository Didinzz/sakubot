<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function history(Request $request): Response
    {
        $user = $request->user();
        [$periodStart, $periodEnd, $preset, $rangeDays, $prevStart, $prevEnd] = $this->resolveDateRange($request);

        $typeFilter = (string) $request->query('type', 'all');
        if (! in_array($typeFilter, ['all', 'income', 'expense'], true)) {
            $typeFilter = 'all';
        }

        $statusFilter = (string) $request->query('status', 'active');
        if (! in_array($statusFilter, ['active', 'trashed'], true)) {
            $statusFilter = 'active';
        }

        $search = trim((string) $request->query('search', ''));

        $kpi = $this->computeKpi($user->id, $periodStart, $periodEnd, $prevStart, $prevEnd);

        $listQuery = Transaction::query()
            ->where('user_id', $user->id);

        if ($statusFilter === 'trashed') {
            $listQuery->onlyTrashed();
        } else {
            $listQuery->whereBetween('transaction_date', [
                $periodStart->format('Y-m-d'),
                $periodEnd->format('Y-m-d'),
            ]);
        }

        if ($typeFilter !== 'all') {
            $listQuery->where('type', $typeFilter);
        }

        if ($search !== '') {
            $listQuery->where('description', 'like', "%{$search}%");
        }

        $transactions = $listQuery
            ->orderByDesc($statusFilter === 'trashed' ? 'deleted_at' : 'transaction_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Transaction $trx) => [
                'id' => $trx->id,
                'type' => $trx->type,
                'amount' => $trx->amount,
                'description' => $trx->description,
                'transaction_date' => $trx->transaction_date?->format('Y-m-d'),
                'deleted_at' => $trx->deleted_at?->format('d M Y H:i'),
                'source' => $trx->source,
                'recorded_by_name' => $trx->recorded_by_name,
                'raw_message' => $trx->raw_message,
            ])
            ->values();

        $trashedCount = Transaction::onlyTrashed()
            ->where('user_id', $user->id)
            ->count();

        return Inertia::render('Dashboard', [
            'filters' => [
                'start_date' => $periodStart->format('Y-m-d'),
                'end_date' => $periodEnd->format('Y-m-d'),
                'preset' => $preset,
                'type' => $typeFilter,
                'status' => $statusFilter,
                'search' => $search,
            ],
            'periodLabel' => $this->formatPeriodLabel($periodStart, $periodEnd),
            'rangeDays' => $rangeDays,
            'kpi' => $kpi,
            'transactions' => $transactions,
            'trashedCount' => $trashedCount,
        ]);
    }

    public function charts(Request $request): Response
    {
        $user = $request->user();
        [$periodStart, $periodEnd, $preset, $rangeDays, $prevStart, $prevEnd] = $this->resolveDateRange($request);

        $kpi = $this->computeKpi($user->id, $periodStart, $periodEnd, $prevStart, $prevEnd);

        $periodRows = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('transaction_date', [
                $periodStart->format('Y-m-d'),
                $periodEnd->format('Y-m-d'),
            ])
            ->get();

        $dailyTrend = $this->buildTrendSeries($periodRows, $periodStart, $periodEnd, $rangeDays);

        $totalFlow = $kpi['income'] + $kpi['expense'];
        $flowDistribution = collect([
            [
                'name' => 'Pemasukan',
                'key' => 'income',
                'total' => $kpi['income'],
                'percentage' => $totalFlow > 0 ? round(($kpi['income'] / $totalFlow) * 100, 1) : 0,
                'count' => $periodRows->where('type', 'income')->count(),
            ],
            [
                'name' => 'Pengeluaran',
                'key' => 'expense',
                'total' => $kpi['expense'],
                'percentage' => $totalFlow > 0 ? round(($kpi['expense'] / $totalFlow) * 100, 1) : 0,
                'count' => $periodRows->where('type', 'expense')->count(),
            ],
        ])->filter(fn (array $item) => $item['total'] > 0)->values();

        return Inertia::render('Charts', [
            'filters' => [
                'start_date' => $periodStart->format('Y-m-d'),
                'end_date' => $periodEnd->format('Y-m-d'),
                'preset' => $preset,
            ],
            'periodLabel' => $this->formatPeriodLabel($periodStart, $periodEnd),
            'rangeDays' => $rangeDays,
            'kpi' => $kpi,
            'dailyTrend' => $dailyTrend,
            'flowDistribution' => $flowDistribution,
        ]);
    }

    private function resolveDateRange(Request $request): array
    {
        $defaultStart = now()->startOfMonth()->format('Y-m-d');
        $defaultEnd = now()->endOfMonth()->format('Y-m-d');

        $startInput = (string) $request->query('start_date', $defaultStart);
        $endInput = (string) $request->query('end_date', $defaultEnd);

        $periodStart = $this->parseDateOrFallback($startInput, $defaultStart)->startOfDay();
        $periodEnd = $this->parseDateOrFallback($endInput, $defaultEnd)->startOfDay();

        if ($periodStart->gt($periodEnd)) {
            [$periodStart, $periodEnd] = [$periodEnd, $periodStart];
        }

        $preset = (string) $request->query('preset', 'month');
        if (! in_array($preset, ['today', '7d', '30d', 'month', 'prev_month', 'year', 'custom'], true)) {
            $preset = 'custom';
        }

        $rangeDays = (int) $periodStart->diffInDays($periodEnd) + 1;
        if ($preset === 'year') {
            $prevStart = $periodStart->copy()->subYear();
            $prevEnd = $periodEnd->copy()->subYear();
        } else {
            $prevEnd = $periodStart->copy()->subDay();
            $prevStart = $prevEnd->copy()->subDays($rangeDays - 1);
        }

        return [$periodStart, $periodEnd, $preset, $rangeDays, $prevStart, $prevEnd];
    }

    private function computeKpi(int $userId, Carbon $periodStart, Carbon $periodEnd, Carbon $prevStart, Carbon $prevEnd): array
    {
        $basePeriodQuery = Transaction::query()
            ->where('user_id', $userId)
            ->whereBetween('transaction_date', [
                $periodStart->format('Y-m-d'),
                $periodEnd->format('Y-m-d'),
            ]);

        $incomeTotal = (int) (clone $basePeriodQuery)->where('type', 'income')->sum('amount');
        $expenseTotal = (int) (clone $basePeriodQuery)->where('type', 'expense')->sum('amount');
        $transactionCount = (clone $basePeriodQuery)->count();

        $prevIncome = (int) Transaction::query()
            ->where('user_id', $userId)
            ->where('type', 'income')
            ->whereBetween('transaction_date', [$prevStart->format('Y-m-d'), $prevEnd->format('Y-m-d')])
            ->sum('amount');

        $prevExpense = (int) Transaction::query()
            ->where('user_id', $userId)
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$prevStart->format('Y-m-d'), $prevEnd->format('Y-m-d')])
            ->sum('amount');

        return [
            'income' => $incomeTotal,
            'expense' => $expenseTotal,
            'balance' => $incomeTotal - $expenseTotal,
            'count' => $transactionCount,
            'prev_income' => $prevIncome,
            'prev_expense' => $prevExpense,
        ];
    }

    private function formatPeriodLabel(Carbon $periodStart, Carbon $periodEnd): string
    {
        return $periodStart->isSameDay($periodEnd)
            ? $periodStart->copy()->locale('id')->translatedFormat('d M Y')
            : $periodStart->copy()->locale('id')->translatedFormat('d M Y')
                .' – '
                .$periodEnd->copy()->locale('id')->translatedFormat('d M Y');
    }

    private function parseDateOrFallback(string $value, string $fallback): Carbon
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            $parsed = Carbon::createFromFormat('!Y-m-d', $value);
            if ($parsed && $parsed->format('Y-m-d') === $value) {
                return $parsed;
            }
        }

        return Carbon::createFromFormat('!Y-m-d', $fallback);
    }

    private function buildTrendSeries($periodRows, Carbon $periodStart, Carbon $periodEnd, int $rangeDays): array
    {
        $trend = [];

        if ($rangeDays <= 62) {
            $grouped = $periodRows->groupBy(fn (Transaction $t) => $t->transaction_date?->format('Y-m-d'));
            $cursor = $periodStart->copy();

            while ($cursor->lte($periodEnd)) {
                $dateKey = $cursor->format('Y-m-d');
                $rows = $grouped->get($dateKey, collect());

                $trend[] = [
                    'date' => $dateKey,
                    'label' => $cursor->locale('id')->translatedFormat('d M'),
                    'income' => (int) $rows->where('type', 'income')->sum('amount'),
                    'expense' => (int) $rows->where('type', 'expense')->sum('amount'),
                ];

                $cursor->addDay();
            }

            return $trend;
        }

        $grouped = $periodRows->groupBy(fn (Transaction $t) => $t->transaction_date?->format('Y-m'));
        $cursor = $periodStart->copy()->startOfMonth();
        $endMonth = $periodEnd->copy()->startOfMonth();

        while ($cursor->lte($endMonth)) {
            $monthKey = $cursor->format('Y-m');
            $rows = $grouped->get($monthKey, collect());

            $trend[] = [
                'date' => $monthKey,
                'label' => $cursor->locale('id')->translatedFormat('M Y'),
                'income' => (int) $rows->where('type', 'income')->sum('amount'),
                'expense' => (int) $rows->where('type', 'expense')->sum('amount'),
            ];

            $cursor->addMonthNoOverflow();
        }

        return $trend;
    }
}
