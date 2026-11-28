import { useEffect, useMemo } from 'react';
import { useForm } from '@inertiajs/react';
import { ArrowDownLeft, ArrowUpRight, Loader2 } from 'lucide-react';
import { Button } from '@/Components/ui/button';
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

export default function TransactionFormModal({
    open,
    onOpenChange,
    transaction,
    categories,
}) {
    const isEditing = Boolean(transaction);

    const { data, setData, post, put, processing, errors, reset, clearErrors } = useForm({
        type: 'expense',
        amount: '',
        category_id: '',
        transaction_date: new Date().toISOString().slice(0, 10),
        description: '',
    });

    const filteredCategories = useMemo(
        () => categories.filter((c) => c.type === data.type),
        [categories, data.type],
    );

    useEffect(() => {
        if (!open) {
            return;
        }

        clearErrors();

        if (transaction) {
            setData({
                type: transaction.type,
                amount: String(transaction.amount ?? ''),
                category_id: transaction.category_id ? String(transaction.category_id) : '',
                transaction_date: transaction.transaction_date || new Date().toISOString().slice(0, 10),
                description: transaction.description || '',
            });
        } else {
            const defaultExpense = categories.find((c) => c.type === 'expense');
            setData({
                type: 'expense',
                amount: '',
                category_id: defaultExpense ? String(defaultExpense.id) : '',
                transaction_date: new Date().toISOString().slice(0, 10),
                description: '',
            });
        }
    }, [open, transaction]);

    const handleTypeChange = (nextType) => {
        const matchingCategory = categories.find((c) => c.type === nextType);
        setData((prev) => ({
            ...prev,
            type: nextType,
            category_id: matchingCategory ? String(matchingCategory.id) : '',
        }));
    };

    const handleSubmit = (e) => {
        e.preventDefault();

        const options = {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onOpenChange(false);
            },
        };

        if (isEditing) {
            put(route('transactions.update', transaction.id), options);
        } else {
            post(route('transactions.store'), options);
        }
    };

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent aria-labelledby="trx-modal-title">
                <DialogHeader>
                    <DialogTitle id="trx-modal-title">
                        {isEditing ? 'Edit Transaksi' : 'Catat Transaksi Baru'}
                    </DialogTitle>
                    <DialogDescription>
                        {isEditing
                            ? 'Perbarui rincian transaksi pada pembukuan.'
                            : 'Tambahkan catatan pemasukan atau pengeluaran secara manual.'}
                    </DialogDescription>
                </DialogHeader>

                <form onSubmit={handleSubmit} className="space-y-4">
                    <div className="space-y-2">
                        <Label>Tipe Transaksi</Label>
                        <div className="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                onClick={() => handleTypeChange('expense')}
                                className={`flex h-10 items-center justify-center gap-2 rounded-md border text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ${
                                    data.type === 'expense'
                                        ? 'border-blue-600 bg-blue-50 text-blue-700'
                                        : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                                }`}
                            >
                                <ArrowUpRight className="h-4 w-4" aria-hidden="true" />
                                <span>Pengeluaran</span>
                            </button>
                            <button
                                type="button"
                                onClick={() => handleTypeChange('income')}
                                className={`flex h-10 items-center justify-center gap-2 rounded-md border text-sm font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ${
                                    data.type === 'income'
                                        ? 'border-blue-600 bg-blue-50 text-blue-700'
                                        : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                                }`}
                            >
                                <ArrowDownLeft className="h-4 w-4" aria-hidden="true" />
                                <span>Pemasukan</span>
                            </button>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="trx-amount">Nominal (Rp)</Label>
                            <Input
                                id="trx-amount"
                                name="amount"
                                type="text"
                                inputMode="numeric"
                                required
                                autoFocus
                                value={data.amount}
                                onChange={(e) =>
                                    setData('amount', e.target.value.replace(/\D/g, ''))
                                }
                                placeholder="Contoh: 150000"
                                aria-invalid={Boolean(errors.amount)}
                                aria-describedby={errors.amount ? 'trx-amount-error' : undefined}
                            />
                            {errors.amount && (
                                <p id="trx-amount-error" className="text-xs text-red-600">
                                    {errors.amount}
                                </p>
                            )}
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="trx-date">Tanggal</Label>
                            <Input
                                id="trx-date"
                                name="transaction_date"
                                type="date"
                                required
                                value={data.transaction_date}
                                onChange={(e) => setData('transaction_date', e.target.value)}
                                aria-invalid={Boolean(errors.transaction_date)}
                                aria-describedby={errors.transaction_date ? 'trx-date-error' : undefined}
                            />
                            {errors.transaction_date && (
                                <p id="trx-date-error" className="text-xs text-red-600">
                                    {errors.transaction_date}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="trx-category">Kategori</Label>
                        <Select
                            value={data.category_id}
                            onValueChange={(val) => setData('category_id', val)}
                        >
                            <SelectTrigger id="trx-category">
                                <SelectValue placeholder="Pilih kategori" />
                            </SelectTrigger>
                            <SelectContent>
                                {filteredCategories.map((cat) => (
                                    <SelectItem key={cat.id} value={String(cat.id)}>
                                        {cat.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        {errors.category_id && (
                            <p className="text-xs text-red-600">{errors.category_id}</p>
                        )}
                    </div>

                    <div className="space-y-2">
                        <Label htmlFor="trx-description">Deskripsi / Catatan</Label>
                        <textarea
                            id="trx-description"
                            name="description"
                            rows={3}
                            required
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            placeholder="Contoh: Beli tepung terigu 10 sak dari Toko Makmur Jaya Nota #045"
                            aria-invalid={Boolean(errors.description)}
                            aria-describedby={errors.description ? 'trx-desc-error' : undefined}
                            className="flex w-full rounded-md border border-slate-200 bg-white px-3 py-2 text-base text-slate-900 shadow-sm placeholder:text-slate-400 focus-visible:border-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600/20 sm:text-sm"
                        />
                        {errors.description && (
                            <p id="trx-desc-error" className="text-xs text-red-600">
                                {errors.description}
                            </p>
                        )}
                    </div>

                    <DialogFooter className="pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => onOpenChange(false)}
                        >
                            Batal
                        </Button>
                        <Button type="submit" disabled={processing}>
                            {processing && (
                                <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                            )}
                            <span>{isEditing ? 'Simpan Perubahan' : 'Simpan Transaksi'}</span>
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
