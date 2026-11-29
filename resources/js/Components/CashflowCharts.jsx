import { useState } from 'react';
import { AnimatePresence, motion } from 'motion/react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Cell,
    Pie,
    PieChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { ArrowDownLeft, ArrowUpRight, BarChart3, PieChart as PieChartIcon } from 'lucide-react';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import { formatRupiah } from '@/lib/formatters';

function formatCompactRupiah(value) {
    const num = Number(value) || 0;
    if (num >= 1_000_000) {
        return `${(num / 1_000_000).toFixed(num % 1_000_000 === 0 ? 0 : 1)} jt`;
    }
    if (num >= 1_000) {
        return `${Math.round(num / 1_000)} rb`;
    }
    return String(num);
}

function TrendTooltip({ active, payload, label }) {
    if (!active || !payload?.length) {
        return null;
    }

    const income = payload.find((p) => p.dataKey === 'income')?.value ?? 0;
    const expense = payload.find((p) => p.dataKey === 'expense')?.value ?? 0;

    return (
        <div className="rounded-lg border border-slate-200 bg-white p-3 text-xs shadow-lg">
            <p className="mb-2 font-semibold text-slate-900">{label}</p>
            <div className="space-y-1">
                <div className="flex items-center justify-between gap-4">
                    <span className="inline-flex items-center gap-1.5 text-slate-600">
                        <span className="h-2 w-2 rounded-full bg-blue-600" />
                        Pemasukan
                    </span>
                    <span className="font-semibold text-blue-600 tabular-nums">
                        {formatRupiah(income)}
                    </span>
                </div>
                <div className="flex items-center justify-between gap-4">
                    <span className="inline-flex items-center gap-1.5 text-slate-600">
                        <span className="h-2 w-2 rounded-full bg-slate-400" />
                        Pengeluaran
                    </span>
                    <span className="font-semibold text-slate-800 tabular-nums">
                        {formatRupiah(expense)}
                    </span>
                </div>
            </div>
        </div>
    );
}

function FlowTooltip({ active, payload }) {
    if (!active || !payload?.length) {
        return null;
    }

    const item = payload[0]?.payload;
    if (!item) {
        return null;
    }

    return (
        <div className="rounded-lg border border-slate-200 bg-white p-3 text-xs shadow-lg">
            <p className="font-semibold text-slate-900">{item.name}</p>
            <p className="mt-1 font-semibold text-blue-600 tabular-nums">
                {formatRupiah(item.total)} ({item.percentage}%)
            </p>
            <p className="mt-0.5 text-slate-500">{item.count} transaksi</p>
        </div>
    );
}

export default function CashflowCharts({
    dailyTrend,
    flowDistribution,
    periodLabel,
    rangeDays,
}) {
    const [chartTab, setChartTab] = useState('all');

    const hasTrendData = dailyTrend.some((d) => d.income > 0 || d.expense > 0);
    const hasFlowData = flowDistribution.length > 0;

    const tabs = [
        { id: 'all', label: 'Semua Grafik' },
        { id: 'trend', label: 'Tren Arus Kas' },
        { id: 'ratio', label: 'Proporsi Masuk/Keluar' },
    ];

    return (
        <div className="space-y-4">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 className="text-base font-semibold text-slate-900">
                        Visualisasi Keuangan
                    </h2>
                    <p className="text-xs text-slate-500">
                        {rangeDays > 62 ? 'Agregasi bulanan' : 'Agregasi harian'} untuk periode {periodLabel}.
                    </p>
                </div>

                <div
                    role="tablist"
                    aria-label="Pilih tampilan grafik"
                    className="inline-flex rounded-lg border border-slate-200 bg-white p-1 shadow-sm"
                >
                    {tabs.map((tab) => {
                        const isActive = chartTab === tab.id;
                        return (
                            <button
                                key={tab.id}
                                type="button"
                                role="tab"
                                aria-selected={isActive}
                                onClick={() => setChartTab(tab.id)}
                                className={`relative rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ${
                                    isActive ? 'text-white' : 'text-slate-600 hover:text-slate-900'
                                }`}
                            >
                                {isActive && (
                                    <motion.span
                                        layoutId="chart-tab-pill"
                                        transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                        className="absolute inset-0 rounded-md bg-blue-600"
                                    />
                                )}
                                <span className="relative z-10">{tab.label}</span>
                            </button>
                        );
                    })}
                </div>
            </div>

            <AnimatePresence mode="wait">
                <motion.div
                    key={chartTab}
                    initial={{ opacity: 0, y: 8 }}
                    animate={{ opacity: 1, y: 0 }}
                    exit={{ opacity: 0, y: -6 }}
                    transition={{ duration: 0.2, ease: 'easeOut' }}
                    className={
                        chartTab === 'all'
                            ? 'grid grid-cols-1 gap-4 lg:grid-cols-12'
                            : 'grid grid-cols-1 gap-4'
                    }
                >
                    {(chartTab === 'all' || chartTab === 'trend') && (
                        <Card className={chartTab === 'all' ? 'lg:col-span-7' : ''}>
                            <CardHeader className="flex flex-row items-center justify-between pb-3">
                                <div className="flex items-center gap-2.5">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                                        <BarChart3 className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <CardTitle className="text-sm font-semibold">
                                            Tren Pemasukan & Pengeluaran
                                        </CardTitle>
                                        <CardDescription className="text-xs">
                                            Perbandingan arus kas masuk dan keluar
                                        </CardDescription>
                                    </div>
                                </div>
                                <div className="hidden items-center gap-3 text-xs text-slate-600 sm:flex">
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-sm bg-blue-600" />
                                        Masuk
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <span className="h-2.5 w-2.5 rounded-sm bg-slate-400" />
                                        Keluar
                                    </span>
                                </div>
                            </CardHeader>
                            <CardContent>
                                {hasTrendData ? (
                                    <div className="h-[300px] w-full">
                                        <ResponsiveContainer width="100%" height="100%">
                                            <BarChart
                                                data={dailyTrend}
                                                margin={{ top: 8, right: 8, left: -8, bottom: 0 }}
                                            >
                                                <CartesianGrid
                                                    strokeDasharray="3 3"
                                                    vertical={false}
                                                    stroke="#e2e8f0"
                                                />
                                                <XAxis
                                                    dataKey="label"
                                                    tick={{ fontSize: 11, fill: '#64748b' }}
                                                    tickLine={false}
                                                    axisLine={{ stroke: '#e2e8f0' }}
                                                    minTickGap={16}
                                                />
                                                <YAxis
                                                    tickFormatter={formatCompactRupiah}
                                                    tick={{ fontSize: 11, fill: '#64748b' }}
                                                    tickLine={false}
                                                    axisLine={false}
                                                />
                                                <Tooltip
                                                    content={<TrendTooltip />}
                                                    cursor={{ fill: '#eff6ff' }}
                                                />
                                                <Bar
                                                    dataKey="income"
                                                    name="Pemasukan"
                                                    fill="#2563eb"
                                                    radius={[4, 4, 0, 0]}
                                                    maxBarSize={28}
                                                />
                                                <Bar
                                                    dataKey="expense"
                                                    name="Pengeluaran"
                                                    fill="#94a3b8"
                                                    radius={[4, 4, 0, 0]}
                                                    maxBarSize={28}
                                                />
                                            </BarChart>
                                        </ResponsiveContainer>
                                    </div>
                                ) : (
                                    <div className="flex h-[300px] flex-col items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50/40 text-center">
                                        <BarChart3 className="h-8 w-8 text-slate-300" aria-hidden="true" />
                                        <p className="mt-2 text-sm font-medium text-slate-500">
                                            Belum ada data arus kas
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">
                                            Catat transaksi lewat Telegram atau menu Riwayat untuk melihat grafik.
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    )}

                    {(chartTab === 'all' || chartTab === 'ratio') && (
                        <Card className={chartTab === 'all' ? 'lg:col-span-5' : ''}>
                            <CardHeader className="pb-3">
                                <div className="flex items-center gap-2.5">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                                        <PieChartIcon className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <CardTitle className="text-sm font-semibold">
                                            Proporsi Pemasukan vs Pengeluaran
                                        </CardTitle>
                                        <CardDescription className="text-xs">
                                            Rasio arus kas pada periode terpilih
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent>
                                {hasFlowData ? (
                                    <div className="space-y-4">
                                        <div className="h-[210px] w-full">
                                            <ResponsiveContainer width="100%" height="100%">
                                                <PieChart>
                                                    <Pie
                                                        data={flowDistribution}
                                                        dataKey="total"
                                                        nameKey="name"
                                                        cx="50%"
                                                        cy="50%"
                                                        innerRadius={56}
                                                        outerRadius={86}
                                                        paddingAngle={3}
                                                    >
                                                        {flowDistribution.map((entry) => (
                                                            <Cell
                                                                key={entry.key}
                                                                fill={
                                                                    entry.key === 'income'
                                                                        ? '#2563eb'
                                                                        : '#94a3b8'
                                                                }
                                                            />
                                                        ))}
                                                    </Pie>
                                                    <Tooltip content={<FlowTooltip />} />
                                                </PieChart>
                                            </ResponsiveContainer>
                                        </div>

                                        <div className="space-y-2.5 border-t border-slate-100 pt-3">
                                            {flowDistribution.map((item) => (
                                                <div
                                                    key={item.key}
                                                    className="flex items-center justify-between text-xs"
                                                >
                                                    <div className="flex items-center gap-2">
                                                        <span
                                                            className="h-2.5 w-2.5 shrink-0 rounded-full"
                                                            style={{
                                                                backgroundColor:
                                                                    item.key === 'income'
                                                                        ? '#2563eb'
                                                                        : '#94a3b8',
                                                            }}
                                                        />
                                                        {item.key === 'income' ? (
                                                            <ArrowDownLeft
                                                                className="h-3.5 w-3.5 text-blue-600"
                                                                aria-hidden="true"
                                                            />
                                                        ) : (
                                                            <ArrowUpRight
                                                                className="h-3.5 w-3.5 text-slate-500"
                                                                aria-hidden="true"
                                                            />
                                                        )}
                                                        <span className="font-medium text-slate-700">
                                                            {item.name} ({item.count}x)
                                                        </span>
                                                    </div>
                                                    <div className="flex items-center gap-2 tabular-nums">
                                                        <span className="font-semibold text-slate-900">
                                                            {formatRupiah(item.total)}
                                                        </span>
                                                        <span className="w-11 text-right text-slate-400">
                                                            {item.percentage}%
                                                        </span>
                                                    </div>
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                ) : (
                                    <div className="flex h-[300px] flex-col items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50/40 text-center">
                                        <PieChartIcon className="h-8 w-8 text-slate-300" aria-hidden="true" />
                                        <p className="mt-2 text-sm font-medium text-slate-500">
                                            Belum ada data periode ini
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">
                                            Proporsi arus kas muncul setelah ada transaksi.
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    )}
                </motion.div>
            </AnimatePresence>
        </div>
    );
}
