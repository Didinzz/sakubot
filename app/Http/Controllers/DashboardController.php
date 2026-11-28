<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();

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

        $typeFilter = (string) $request->query('type', 'all');
        if (! in_array($typeFilter, ['all', 'income', 'expense'], true)) {
            $typeFilter = 'all';
        }

        $categoryFilter = $request->query('category_id', 'all');
        $search = trim((string) $request->query('search', ''));

        $basePeriodQuery = Transaction::query()
            ->where('user_id', $user->id)
            ->whereBetween('transaction_date', [
                $periodStart->format('Y-m-d'),
                $periodEnd->format('Y-m-d'),
            ]);

        $incomeTotal = (int) (clone $basePeriodQuery)->where('type', 'income')->sum('amount');
        $expenseTotal = (int) (clone $basePeriodQuery)->where('type', 'expense')->sum('amount');
        $transactionCount = (clone $basePeriodQuery)->count();

        $prevIncome = (int) Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'income')
            ->whereBetween('transaction_date', [$prevStart->format('Y-m-d'), $prevEnd->format('Y-m-d')])
            ->sum('amount');

        $prevExpense = (int) Transaction::query()
            ->where('user_id', $user->id)
            ->where('type', 'expense')
            ->whereBetween('transaction_date', [$prevStart->format('Y-m-d'), $prevEnd->format('Y-m-d')])
            ->sum('amount');

        $filteredQuery = (clone $basePeriodQuery)->with('category:id,name,type,icon,color');

        if ($typeFilter !== 'all') {
            $filteredQuery->where('type', $typeFilter);
        }

        if ($categoryFilter !== 'all' && is_numeric($categoryFilter)) {
            $filteredQuery->where('category_id', (int) $categoryFilter);
        }

        if ($search !== '') {
            $filteredQuery->where('description', 'like', "%{$search}%");
        }

        $transactions = $filteredQuery
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Transaction $trx) => [
                'id' => $trx->id,
                'type' => $trx->type,
                'amount' => $trx->amount,
                'description' => $trx->description,
                'transaction_date' => $trx->transaction_date?->format('Y-m-d'),
                'source' => $trx->source,
                'raw_message' => $trx->raw_message,
                'category_id' => $trx->category_id,
                'category' => $trx->category ? [
                    'id' => $trx->category->id,
                    'name' => $trx->category->name,
                    'color' => $trx->category->color,
                    'icon' => $trx->category->icon,
                ] : null,
            ])
            ->values();

        $periodRows = (clone $basePeriodQuery)
            ->with('category:id,name,icon,color')
            ->get();

        $categoryBreakdown = $periodRows
            ->where('type', 'expense')
            ->groupBy(fn (Transaction $t) => $t->category?->id ?? 0)
            ->map(function ($group) use ($expenseTotal) {
                $first = $group->first();
                $total = (int) $group->sum('amount');

                return [
                    'category_id' => $first->category?->id,
                    'name' => $first->category?->name ?? 'Lainnya',
                    'icon' => $first->category?->icon ?? 'circle-ellipsis',
                    'color' => $first->category?->color ?? '#64748b',
                    'total' => $total,
                    'percentage' => $expenseTotal > 0 ? round(($total / $expenseTotal) * 100, 1) : 0,
                    'count' => $group->count(),
                ];
            })
            ->sortByDesc('total')
            ->values();

        $dailyTrend = $this->buildTrendSeries($periodRows, $periodStart, $periodEnd, $rangeDays);

        $categories = Category::query()
            ->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $user->id))
            ->orderBy('type')
            ->orderBy('name')
            ->get(['id', 'name', 'type', 'icon', 'color']);

        $periodLabel = $periodStart->isSameDay($periodEnd)
            ? $periodStart->copy()->locale('id')->translatedFormat('d M Y')
            : $periodStart->copy()->locale('id')->translatedFormat('d M Y')
                .' – '
                .$periodEnd->copy()->locale('id')->translatedFormat('d M Y');

        return Inertia::render('Dashboard', [
            'filters' => [
                'start_date' => $periodStart->format('Y-m-d'),
                'end_date' => $periodEnd->format('Y-m-d'),
                'preset' => $preset,
                'type' => $typeFilter,
                'category_id' => $categoryFilter === 'all' ? 'all' : (string) $categoryFilter,
                'search' => $search,
            ],
            'periodLabel' => $periodLabel,
            'rangeDays' => $rangeDays,
            'kpi' => [
                'income' => $incomeTotal,
                'expense' => $expenseTotal,
                'balance' => $incomeTotal - $expenseTotal,
                'count' => $transactionCount,
                'prev_income' => $prevIncome,
                'prev_expense' => $prevExpense,
            ],
            'transactions' => $transactions,
            'categories' => $categories,
            'categoryBreakdown' => $categoryBreakdown,
            'dailyTrend' => $dailyTrend,
        ]);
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
