import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import {
    ArrowDownLeft,
    ArrowUpRight,
    CalendarRange,
    Filter,
    Loader2,
    Plus,
    ReceiptText,
    RotateCcw,
    Scale,
    Trash2,
} from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import CashflowCharts from '@/Components/CashflowCharts';
import TransactionFormModal from '@/Components/TransactionFormModal';
import TransactionsTable from '@/Components/TransactionsTable';
import { Button } from '@/Components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/Components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/Components/ui/dialog';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import { formatRupiah } from '@/lib/formatters';

function toLocalYmd(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function getPresetRange(preset) {
    const now = new Date();
    const today = toLocalYmd(now);

    if (preset === 'today') {
        return { start_date: today, end_date: today };
    }
    if (preset === '7d') {
        const start = new Date(now);
        start.setDate(start.getDate() - 6);
        return { start_date: toLocalYmd(start), end_date: today };
    }
    if (preset === '30d') {
        const start = new Date(now);
        start.setDate(start.getDate() - 29);
        return { start_date: toLocalYmd(start), end_date: today };
    }
    if (preset === 'prev_month') {
        const start = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        const end = new Date(now.getFullYear(), now.getMonth(), 0);
        return { start_date: toLocalYmd(start), end_date: toLocalYmd(end) };
    }
    if (preset === 'year') {
        const start = new Date(now.getFullYear(), 0, 1);
        return { start_date: toLocalYmd(start), end_date: today };
    }

    // Default: month (Bulan Ini)
    const start = new Date(now.getFullYear(), now.getMonth(), 1);
    const end = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    return { start_date: toLocalYmd(start), end_date: toLocalYmd(end) };
}

const DATE_PRESETS = [
    { id: 'today', label: 'Hari Ini' },
    { id: '7d', label: '7 Hari' },
    { id: '30d', label: '30 Hari' },
    { id: 'month', label: 'Bulan Ini' },
    { id: 'prev_month', label: 'Bulan Lalu' },
    { id: 'year', label: 'Tahun Ini' },
];

export default function Dashboard({
    filters,
    periodLabel,
    rangeDays,
    kpi,
    transactions,
    categories,
    categoryBreakdown,
    dailyTrend,
}) {
    const [formModalOpen, setFormModalOpen] = useState(false);
    const [editingTransaction, setEditingTransaction] = useState(null);
    const [deletingTransaction, setDeletingTransaction] = useState(null);
    const [deleting, setDeleting] = useState(false);

    const applyFilters = (nextValues) => {
        router.get(
            route('dashboard'),
            {
                start_date: nextValues.start_date ?? filters.start_date,
                end_date: nextValues.end_date ?? filters.end_date,
                preset: nextValues.preset ?? filters.preset,
                type: nextValues.type ?? filters.type,
                category_id: nextValues.category_id ?? filters.category_id,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const handleSelectPreset = (presetId) => {
        const range = getPresetRange(presetId);
        applyFilters({
            ...range,
            preset: presetId,
        });
    };

    const handleResetFilters = () => {
        const range = getPresetRange('month');
        applyFilters({
            ...range,
            preset: 'month',
            type: 'all',
            category_id: 'all',
        });
    };

    const handleOpenCreate = () => {
        setEditingTransaction(null);
        setFormModalOpen(true);
    };

    const handleOpenEdit = (trx) => {
        setEditingTransaction(trx);
        setFormModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!deletingTransaction) {
            return;
        }

        setDeleting(true);
        router.delete(route('transactions.destroy', deletingTransaction.id), {
            preserveScroll: true,
            onFinish: () => {
                setDeleting(false);
                setDeletingTransaction(null);
            },
        });
    };

    const filterableCategories =
        filters.type === 'all'
            ? categories
            : categories.filter((c) => c.type === filters.type);

    const periodKey = `${filters.start_date}_${filters.end_date}_${filters.type}_${filters.category_id}`;

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight text-slate-900">
                            Pembukuan Keuangan
                        </h1>
                        <p className="mt-0.5 text-sm text-slate-500">
                            Ringkasan arus kas, grafik, dan riwayat transaksi periode {periodLabel}.
                        </p>
                    </div>
                    <Button type="button" onClick={handleOpenCreate}>
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        <span>Catat Transaksi</span>
                    </Button>
                </div>
            }
        >
            <Head title="Dashboard Pembukuan" />

            <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                {/* Dynamic Calendar Date Range & Filter Bar */}
                <Card>
                    <CardContent className="space-y-4 p-4 sm:p-5">
                        <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                            <div className="flex items-center gap-2 text-sm font-medium text-slate-700">
                                <CalendarRange className="h-4 w-4 text-blue-600" aria-hidden="true" />
                                <span>Rentang Tanggal</span>
                            </div>

                            <div className="flex flex-wrap items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50/70 p-1">
                                {DATE_PRESETS.map((item) => {
                                    const isActive = filters.preset === item.id;
                                    return (
                                        <button
                                            key={item.id}
                                            type="button"
                                            onClick={() => handleSelectPreset(item.id)}
                                            className={`relative rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ${
                                                isActive
                                                    ? 'text-white'
                                                    : 'text-slate-600 hover:text-slate-900'
                                            }`}
                                        >
                                            {isActive && (
                                                <motion.span
                                                    layoutId="date-preset-pill"
                                                    transition={{
                                                        type: 'spring',
                                                        stiffness: 420,
                                                        damping: 32,
                                                    }}
                                                    className="absolute inset-0 rounded-md bg-blue-600"
                                                />
                                            )}
                                            <span className="relative z-10">{item.label}</span>
                                        </button>
                                    );
                                })}
                                {filters.preset === 'custom' && (
                                    <span className="rounded-md bg-blue-50 px-2.5 py-1.5 text-xs font-medium text-blue-700">
                                        Kustom
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-3 border-t border-slate-100 pt-4 sm:grid-cols-2 lg:flex lg:flex-wrap lg:items-end lg:justify-between">
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:flex lg:items-end">
                                <div className="space-y-1.5">
                                    <Label htmlFor="filter-start-date" className="text-xs text-slate-500">
                                        Dari Tanggal
                                    </Label>
                                    <Input
                                        id="filter-start-date"
                                        type="date"
                                        value={filters.start_date}
                                        max={filters.end_date}
                                        onChange={(e) => {
                                            if (e.target.value) {
                                                applyFilters({
                                                    start_date: e.target.value,
                                                    preset: 'custom',
                                                });
                                            }
                                        }}
                                        className="h-9 w-full lg:w-[165px]"
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="filter-end-date" className="text-xs text-slate-500">
                                        Sampai Tanggal
                                    </Label>
                                    <Input
                                        id="filter-end-date"
                                        type="date"
                                        value={filters.end_date}
                                        min={filters.start_date}
                                        onChange={(e) => {
                                            if (e.target.value) {
                                                applyFilters({
                                                    end_date: e.target.value,
                                                    preset: 'custom',
                                                });
                                            }
                                        }}
                                        className="h-9 w-full lg:w-[165px]"
                                    />
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:flex lg:items-end">
                                <div className="space-y-1.5">
                                    <Label className="flex items-center gap-1.5 text-xs text-slate-500">
                                        <Filter className="h-3 w-3 text-blue-600" aria-hidden="true" />
                                        <span>Tipe</span>
                                    </Label>
                                    <Select
                                        value={filters.type}
                                        onValueChange={(value) =>
                                            applyFilters({ type: value, category_id: 'all' })
                                        }
                                    >
                                        <SelectTrigger className="h-9 w-full lg:w-[155px]" aria-label="Filter tipe transaksi">
                                            <SelectValue placeholder="Semua Tipe" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua Tipe</SelectItem>
                                            <SelectItem value="expense">Pengeluaran</SelectItem>
                                            <SelectItem value="income">Pemasukan</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs text-slate-500">Kategori</Label>
                                    <Select
                                        value={filters.category_id}
                                        onValueChange={(value) => applyFilters({ category_id: value })}
                                    >
                                        <SelectTrigger className="h-9 w-full lg:w-[185px]" aria-label="Filter kategori">
                                            <SelectValue placeholder="Semua Kategori" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">Semua Kategori</SelectItem>
                                            {filterableCategories.map((cat) => (
                                                <SelectItem key={cat.id} value={String(cat.id)}>
                                                    {cat.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                </div>

                                {(filters.preset !== 'month' ||
                                    filters.type !== 'all' ||
                                    filters.category_id !== 'all') && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        onClick={handleResetFilters}
                                        className="h-9"
                                    >
                                        <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                                        <span>Reset</span>
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardContent>
                </Card>

                <AnimatePresence mode="wait">
                    <motion.div
                        key={periodKey}
                        initial={{ opacity: 0, y: 8 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -6 }}
                        transition={{ duration: 0.22, ease: 'easeOut' }}
                        className="space-y-6"
                    >
                        {/* KPI Cards */}
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                            <motion.div
                                initial={{ opacity: 0, y: 8 }}
                                animate={{ opacity: 1, y: 0 }}
                                transition={{ duration: 0.22, delay: 0.02 }}
                            >
                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                                        <CardDescription className="font-medium text-slate-600">
                                            Total Pemasukan
                                        </CardDescription>
                                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                                            <ArrowDownLeft className="h-4 w-4" aria-hidden="true" />
                                        </span>
                                    </CardHeader>
                                    <CardContent>
                                        <p className="text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                            {formatRupiah(kpi.income)}
                                        </p>
                                        <p className="mt-1 text-xs text-slate-500">
                                            Periode sebelumnya: {formatRupiah(kpi.prev_income)}
                                        </p>
                                    </CardContent>
                                </Card>
                            </motion.div>

                            <motion.div
                                initial={{ opacity: 0, y: 8 }}
                                animate={{ opacity: 1, y: 0 }}
                                transition={{ duration: 0.22, delay: 0.06 }}
                            >
                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                                        <CardDescription className="font-medium text-slate-600">
                                            Total Pengeluaran
                                        </CardDescription>
                                        <span className="flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-slate-50 text-slate-700">
                                            <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
                                        </span>
                                    </CardHeader>
                                    <CardContent>
                                        <p className="text-2xl font-bold tracking-tight text-slate-900 tabular-nums">
                                            {formatRupiah(kpi.expense)}
                                        </p>
                                        <p className="mt-1 text-xs text-slate-500">
                                            Periode sebelumnya: {formatRupiah(kpi.prev_expense)}
                                        </p>
                                    </CardContent>
                                </Card>
                            </motion.div>

                            <motion.div
                                initial={{ opacity: 0, y: 8 }}
                                animate={{ opacity: 1, y: 0 }}
                                transition={{ duration: 0.22, delay: 0.1 }}
                            >
                                <Card className="border-blue-100">
                                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                                        <CardDescription className="font-medium text-slate-600">
                                            Selisih Arus Kas
                                        </CardDescription>
                                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-600 text-white">
                                            <Scale className="h-4 w-4" aria-hidden="true" />
                                        </span>
                                    </CardHeader>
                                    <CardContent>
                                        <p
                                            className={`text-2xl font-bold tracking-tight tabular-nums ${
                                                kpi.balance < 0 ? 'text-red-600' : 'text-blue-600'
                                            }`}
                                        >
                                            {formatRupiah(kpi.balance)}
                                        </p>
                                        <p className="mt-1 text-xs text-slate-500">
                                            Total {kpi.count} transaksi pada rentang {rangeDays} hari
                                        </p>
                                    </CardContent>
                                </Card>
                            </motion.div>
                        </div>

                        {/* Recharts Visualizations */}
                        <CashflowCharts
                            dailyTrend={dailyTrend}
                            categoryBreakdown={categoryBreakdown}
                            periodLabel={periodLabel}
                            rangeDays={rangeDays}
                        />

                        {/* TanStack Data Table */}
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between border-b border-slate-100 pb-4">
                                <div className="flex items-center gap-2.5">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                                        <ReceiptText className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            Riwayat Transaksi
                                        </CardTitle>
                                        <CardDescription className="mt-0.5 text-xs">
                                            Klik judul kolom untuk mengurutkan data atau gunakan pencarian cepat.
                                        </CardDescription>
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="pt-5">
                                <TransactionsTable
                                    transactions={transactions}
                                    onEdit={handleOpenEdit}
                                    onDelete={(trx) => setDeletingTransaction(trx)}
                                />
                            </CardContent>
                        </Card>
                    </motion.div>
                </AnimatePresence>
            </div>

            {/* Modal Tambah / Edit Transaksi */}
            <TransactionFormModal
                open={formModalOpen}
                onOpenChange={setFormModalOpen}
                transaction={editingTransaction}
                categories={categories}
            />

            {/* Dialog Konfirmasi Hapus */}
            <Dialog
                open={Boolean(deletingTransaction)}
                onOpenChange={(open) => {
                    if (!open && !deleting) {
                        setDeletingTransaction(null);
                    }
                }}
            >
                <DialogContent aria-labelledby="delete-dialog-title">
                    <DialogHeader>
                        <DialogTitle id="delete-dialog-title" className="flex items-center gap-2">
                            <Trash2 className="h-5 w-5 text-red-600" aria-hidden="true" />
                            <span>Hapus Transaksi?</span>
                        </DialogTitle>
                        <DialogDescription>
                            Transaksi ini akan dihapus permanen dari pembukuan dan tidak dapat dikembalikan.
                        </DialogDescription>
                    </DialogHeader>

                    {deletingTransaction && (
                        <div className="rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-sm">
                            <p className="font-semibold text-slate-900">
                                {formatRupiah(deletingTransaction.amount)}
                            </p>
                            <p className="mt-1 text-slate-600">
                                {deletingTransaction.description}
                            </p>
                        </div>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            autoFocus
                            disabled={deleting}
                            onClick={() => setDeletingTransaction(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={deleting}
                            onClick={handleConfirmDelete}
                        >
                            {deleting && (
                                <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                            )}
                            <span>Ya, Hapus</span>
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
