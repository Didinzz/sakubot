import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { AnimatePresence, motion } from 'motion/react';
import { Loader2, Plus, ReceiptText, Trash2 } from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import DateRangeFilter, { getPresetRange } from '@/Components/DateRangeFilter';
import KpiCards from '@/Components/KpiCards';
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
import { formatRupiah } from '@/lib/formatters';

export default function Dashboard({
    filters,
    periodLabel,
    rangeDays,
    kpi,
    transactions,
    trashedCount,
}) {
    const [formModalOpen, setFormModalOpen] = useState(false);
    const [editingTransaction, setEditingTransaction] = useState(null);
    const [deletingTransaction, setDeletingTransaction] = useState(null);
    const [forceDeletingTransaction, setForceDeletingTransaction] = useState(null);
    const [bulkDeleteIds, setBulkDeleteIds] = useState([]);
    const [processingAction, setProcessingAction] = useState(false);

    const isTrashedView = filters.status === 'trashed';

    const applyFilters = (nextValues) => {
        router.get(
            route('dashboard'),
            {
                start_date: nextValues.start_date ?? filters.start_date,
                end_date: nextValues.end_date ?? filters.end_date,
                preset: nextValues.preset ?? filters.preset,
                type: nextValues.type ?? filters.type,
                status: nextValues.status ?? filters.status,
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
            type: 'all',
            status: filters.status,
        });
    };

    const handleConfirmSoftDelete = () => {
        if (!deletingTransaction) {
            return;
        }

        setProcessingAction(true);
        router.delete(route('transactions.destroy', deletingTransaction.id), {
            preserveScroll: true,
            onFinish: () => {
                setProcessingAction(false);
                setDeletingTransaction(null);
            },
        });
    };

    const handleConfirmBulkDelete = () => {
        if (bulkDeleteIds.length === 0) {
            return;
        }

        setProcessingAction(true);
        router.delete(route('transactions.bulk-destroy'), {
            data: { ids: bulkDeleteIds },
            preserveScroll: true,
            onFinish: () => {
                setProcessingAction(false);
                setBulkDeleteIds([]);
            },
        });
    };

    const handleRestore = (trx) => {
        router.post(
            route('transactions.restore', trx.id),
            {},
            { preserveScroll: true },
        );
    };

    const handleBulkRestore = (ids) => {
        router.post(
            route('transactions.bulk-restore'),
            { ids },
            { preserveScroll: true },
        );
    };

    const handleConfirmForceDelete = () => {
        if (!forceDeletingTransaction) {
            return;
        }

        setProcessingAction(true);
        router.delete(route('transactions.force-delete', forceDeletingTransaction.id), {
            preserveScroll: true,
            onFinish: () => {
                setProcessingAction(false);
                setForceDeletingTransaction(null);
            },
        });
    };

    const periodKey = `${filters.start_date}_${filters.end_date}_${filters.type}_${filters.status}`;

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight text-slate-900">
                            Riwayat Pembukuan
                        </h1>
                        <p className="mt-0.5 text-sm text-slate-500">
                            Ringkasan total dan daftar transaksi periode {periodLabel}.
                        </p>
                    </div>
                    <Button
                        type="button"
                        onClick={() => {
                            setEditingTransaction(null);
                            setFormModalOpen(true);
                        }}
                    >
                        <Plus className="h-4 w-4" aria-hidden="true" />
                        <span>Catat Transaksi</span>
                    </Button>
                </div>
            }
        >
            <Head title="Riwayat Pembukuan" />

            <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <DateRangeFilter
                    filters={filters}
                    onApply={applyFilters}
                    onReset={handleResetFilters}
                    showTypeFilter
                    layoutIdPrefix="history-preset"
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

                        <Card>
                            <CardHeader className="flex flex-col gap-4 border-b border-slate-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex items-center gap-2.5">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                                        <ReceiptText className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <CardTitle className="text-base">
                                            {isTrashedView ? 'Sampah Transaksi' : 'Daftar Transaksi'}
                                        </CardTitle>
                                        <CardDescription className="mt-0.5 text-xs">
                                            {isTrashedView
                                                ? 'Transaksi yang dihapus sementara masih bisa dipulihkan kembali.'
                                                : 'Centang baris untuk memilih banyak data atau klik kolom untuk mengurutkan.'}
                                        </CardDescription>
                                    </div>
                                </div>

                                <div
                                    role="tablist"
                                    aria-label="Status data transaksi"
                                    className="inline-flex rounded-lg border border-slate-200 bg-slate-50/70 p-1"
                                >
                                    <button
                                        type="button"
                                        role="tab"
                                        aria-selected={!isTrashedView}
                                        onClick={() => applyFilters({ status: 'active' })}
                                        className={`relative rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ${
                                            !isTrashedView
                                                ? 'text-white'
                                                : 'text-slate-600 hover:text-slate-900'
                                        }`}
                                    >
                                        {!isTrashedView && (
                                            <motion.span
                                                layoutId="history-status-pill"
                                                transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                                className="absolute inset-0 rounded-md bg-blue-600"
                                            />
                                        )}
                                        <span className="relative z-10">Aktif</span>
                                    </button>
                                    <button
                                        type="button"
                                        role="tab"
                                        aria-selected={isTrashedView}
                                        onClick={() => applyFilters({ status: 'trashed' })}
                                        className={`relative rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ${
                                            isTrashedView
                                                ? 'text-white'
                                                : 'text-slate-600 hover:text-slate-900'
                                        }`}
                                    >
                                        {isTrashedView && (
                                            <motion.span
                                                layoutId="history-status-pill"
                                                transition={{ type: 'spring', stiffness: 420, damping: 32 }}
                                                className="absolute inset-0 rounded-md bg-blue-600"
                                            />
                                        )}
                                        <span className="relative z-10">
                                            Sampah {trashedCount > 0 ? `(${trashedCount})` : ''}
                                        </span>
                                    </button>
                                </div>
                            </CardHeader>
                            <CardContent className="pt-5">
                                <TransactionsTable
                                    transactions={transactions}
                                    isTrashed={isTrashedView}
                                    onEdit={(trx) => {
                                        setEditingTransaction(trx);
                                        setFormModalOpen(true);
                                    }}
                                    onDelete={(trx) => setDeletingTransaction(trx)}
                                    onRestore={handleRestore}
                                    onForceDelete={(trx) => setForceDeletingTransaction(trx)}
                                    onBulkDelete={(ids) => setBulkDeleteIds(ids)}
                                    onBulkRestore={handleBulkRestore}
                                />
                            </CardContent>
                        </Card>
                    </motion.div>
                </AnimatePresence>
            </div>

            <TransactionFormModal
                open={formModalOpen}
                onOpenChange={setFormModalOpen}
                transaction={editingTransaction}
            />

            {/* Konfirmasi Soft Delete Satuan */}
            <Dialog
                open={Boolean(deletingTransaction)}
                onOpenChange={(open) => {
                    if (!open && !processingAction) {
                        setDeletingTransaction(null);
                    }
                }}
            >
                <DialogContent aria-labelledby="delete-dialog-title">
                    <DialogHeader>
                        <DialogTitle id="delete-dialog-title" className="flex items-center gap-2">
                            <Trash2 className="h-5 w-5 text-red-600" aria-hidden="true" />
                            <span>Pindahkan ke Sampah?</span>
                        </DialogTitle>
                        <DialogDescription>
                            Transaksi akan dipindahkan ke folder Sampah dan masih bisa dipulihkan nanti.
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
                            disabled={processingAction}
                            onClick={() => setDeletingTransaction(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={processingAction}
                            onClick={handleConfirmSoftDelete}
                        >
                            {processingAction && (
                                <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                            )}
                            <span>Ya, Hapus</span>
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Konfirmasi Bulk Soft Delete */}
            <Dialog
                open={bulkDeleteIds.length > 0}
                onOpenChange={(open) => {
                    if (!open && !processingAction) {
                        setBulkDeleteIds([]);
                    }
                }}
            >
                <DialogContent aria-labelledby="bulk-delete-title">
                    <DialogHeader>
                        <DialogTitle id="bulk-delete-title" className="flex items-center gap-2">
                            <Trash2 className="h-5 w-5 text-red-600" aria-hidden="true" />
                            <span>Hapus {bulkDeleteIds.length} Transaksi Terpilih?</span>
                        </DialogTitle>
                        <DialogDescription>
                            Semua transaksi yang dipilih akan dipindahkan ke folder Sampah dan masih dapat dipulihkan.
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            autoFocus
                            disabled={processingAction}
                            onClick={() => setBulkDeleteIds([])}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={processingAction}
                            onClick={handleConfirmBulkDelete}
                        >
                            {processingAction && (
                                <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                            )}
                            <span>Ya, Pindahkan ke Sampah</span>
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Konfirmasi Hapus Permanen */}
            <Dialog
                open={Boolean(forceDeletingTransaction)}
                onOpenChange={(open) => {
                    if (!open && !processingAction) {
                        setForceDeletingTransaction(null);
                    }
                }}
            >
                <DialogContent aria-labelledby="force-delete-title">
                    <DialogHeader>
                        <DialogTitle id="force-delete-title" className="flex items-center gap-2">
                            <Trash2 className="h-5 w-5 text-red-600" aria-hidden="true" />
                            <span>Hapus Permanen?</span>
                        </DialogTitle>
                        <DialogDescription>
                            Tindakan ini menghapus data secara permanen dari database dan tidak dapat dikembalikan.
                        </DialogDescription>
                    </DialogHeader>

                    {forceDeletingTransaction && (
                        <div className="rounded-lg border border-slate-200 bg-slate-50 p-3.5 text-sm">
                            <p className="font-semibold text-slate-900">
                                {formatRupiah(forceDeletingTransaction.amount)}
                            </p>
                            <p className="mt-1 text-slate-600">
                                {forceDeletingTransaction.description}
                            </p>
                        </div>
                    )}

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            autoFocus
                            disabled={processingAction}
                            onClick={() => setForceDeletingTransaction(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={processingAction}
                            onClick={handleConfirmForceDelete}
                        >
                            {processingAction && (
                                <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                            )}
                            <span>Hapus Permanen</span>
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AuthenticatedLayout>
    );
}
