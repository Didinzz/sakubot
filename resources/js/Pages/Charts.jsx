import { Head, Link, router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import { ReceiptText } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import CashflowCharts from '@/Components/CashflowCharts';
import DateRangeFilter, { getPresetRange } from '@/Components/DateRangeFilter';
import KpiCards from '@/Components/KpiCards';
import { Button } from '@/Components/ui/button';

export default function Charts({
    filters,
    periodLabel,
    rangeDays,
    kpi,
    dailyTrend,
    flowDistribution,
}) {
    const applyFilters = (nextValues) => {
        router.get(
            route('charts'),
            {
                start_date: nextValues.start_date ?? filters.start_date,
                end_date: nextValues.end_date ?? filters.end_date,
                preset: nextValues.preset ?? filters.preset,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const handleResetFilters = () => {
        const range = getPresetRange('month');
        applyFilters({
            ...range,
            preset: 'month',
        });
    };

    const periodKey = `${filters.start_date}_${filters.end_date}`;

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight text-slate-900">
                            Grafik Keuangan
                        </h1>
                        <p className="mt-0.5 text-sm text-slate-500">
                            Analisis visual arus kas masuk dan keluar periode {periodLabel}.
                        </p>
                    </div>
                    <Button type="button" variant="outline" asChild>
                        <Link href={route('dashboard')}>
                            <ReceiptText className="h-4 w-4 text-blue-600" aria-hidden="true" />
                            <span>Lihat Tabel Riwayat</span>
                        </Link>
                    </Button>
                </div>
            }
        >
            <Head title="Grafik Keuangan" />

            <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <DateRangeFilter
                    filters={filters}
                    onApply={applyFilters}
                    onReset={handleResetFilters}
                    showTypeFilter={false}
                    layoutIdPrefix="charts-preset"
                />

                <AnimatePresence mode="wait">
                    <motion.div
                        key={periodKey}
                        initial={{ opacity: 0, y: 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -6 }}
                        transition={{ duration: 0.22, ease: 'easeOut' }}
                        className="space-y-6"
                    >
                        <KpiCards kpi={kpi} rangeDays={rangeDays} />

                        <CashflowCharts
                            dailyTrend={dailyTrend}
                            flowDistribution={flowDistribution}
                            periodLabel={periodLabel}
                            rangeDays={rangeDays}
                        />
                    </motion.div>
                </AnimatePresence>
            </div>
        </AuthenticatedLayout>
    );
}
