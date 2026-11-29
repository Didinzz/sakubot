import { useEffect, useMemo, useRef, useState } from 'react';
import { flexRender } from '@tanstack/react-table';
import {
    getCoreRowModel,
    getFilteredRowModel,
    getPaginationRowModel,
    getSortedRowModel,
    useLegacyTable as useReactTable,
} from '@tanstack/react-table/legacy';
import { AnimatePresence, motion } from 'motion/react';
import {
    ArrowDown,
    ArrowDownLeft,
    ArrowUp,
    ArrowUpDown,
    ArrowUpRight,
    Bot,
    CheckSquare,
    ChevronLeft,
    ChevronRight,
    Globe,
    Pencil,
    RotateCcw,
    Search,
    Trash2,
    X,
} from 'lucide-react';
import { Badge } from '@/Components/ui/badge';
import { Button } from '@/Components/ui/button';
import { Input } from '@/Components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/Components/ui/table';
import {
    formatHariIndonesia,
    formatRupiah,
    formatTanggalIndonesia,
} from '@/lib/formatters';

function SortIcon({ direction }) {
    if (direction === 'asc') {
        return <ArrowUp className="h-3.5 w-3.5 text-blue-600" aria-hidden="true" />;
    }
    if (direction === 'desc') {
        return <ArrowDown className="h-3.5 w-3.5 text-blue-600" aria-hidden="true" />;
    }

    return <ArrowUpDown className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />;
}

function SelectionCheckbox({ checked, indeterminate, onChange, label }) {
    const ref = useRef(null);

    useEffect(() => {
        if (ref.current) {
            ref.current.indeterminate = Boolean(indeterminate);
        }
    }, [indeterminate]);

    return (
        <input
            ref={ref}
            type="checkbox"
            checked={Boolean(checked)}
            onChange={onChange}
            aria-label={label}
            className="h-4 w-4 cursor-pointer rounded border-slate-300 text-blue-600 focus:ring-2 focus:ring-blue-600 focus:ring-offset-1"
        />
    );
}

export default function TransactionsTable({
    transactions,
    isTrashed = false,
    onEdit,
    onDelete,
    onRestore,
    onForceDelete,
    onBulkDelete,
    onBulkRestore,
}) {
    const [sorting, setSorting] = useState([{ id: 'transaction_date', desc: true }]);
    const [globalFilter, setGlobalFilter] = useState('');
    const [rowSelection, setRowSelection] = useState({});
    const [sortAnnouncement, setSortAnnouncement] = useState('');

    useEffect(() => {
        setRowSelection({});
    }, [transactions, isTrashed]);

    const columns = useMemo(
        () => [
            {
                id: 'select',
                enableSorting: false,
                header: ({ table }) => (
                    <div className="flex items-center justify-center">
                        <SelectionCheckbox
                            checked={table.getIsAllPageRowsSelected()}
                            indeterminate={table.getIsSomePageRowsSelected()}
                            onChange={table.getToggleAllPageRowsSelectedHandler()}
                            label="Pilih semua transaksi di halaman ini"
                        />
                    </div>
                ),
                cell: ({ row }) => (
                    <div className="flex items-center justify-center pt-0.5">
                        <SelectionCheckbox
                            checked={row.getIsSelected()}
                            indeterminate={row.getIsSomeSelected()}
                            onChange={row.getToggleSelectedHandler()}
                            label={`Pilih transaksi ${row.original.description}`}
                        />
                    </div>
                ),
            },
            {
                id: 'row_number',
                header: 'No',
                enableSorting: false,
                cell: ({ row, table: cellTable }) => {
                    const pagination = cellTable.store?.state?.pagination ??
                        cellTable.state?.pagination ?? { pageIndex: 0, pageSize: 10 };
                    const visibleIndex = cellTable
                        .getRowModel()
                        .rows.findIndex((r) => r.id === row.id);

                    return (
                        <span className="text-xs font-medium text-slate-400 tabular-nums">
                            {pagination.pageIndex * pagination.pageSize + Math.max(0, visibleIndex) + 1}
                        </span>
                    );
                },
            },
            {
                accessorKey: 'transaction_date',
                header: 'Hari & Tanggal',
                cell: ({ row }) => (
                    <div className="whitespace-nowrap">
                        <p className="text-sm font-semibold text-slate-800">
                            {formatHariIndonesia(row.original.transaction_date)}
                        </p>
                        <p className="text-xs text-slate-500">
                            {formatTanggalIndonesia(row.original.transaction_date)}
                        </p>
                    </div>
                ),
            },
            {
                accessorKey: 'description',
                header: 'Deskripsi',
                cell: ({ row }) => (
                    <div className="min-w-[220px] max-w-lg space-y-1">
                        <p className="whitespace-normal break-words text-sm leading-relaxed text-slate-800">
                            {row.original.description}
                        </p>
                        <div className="flex flex-wrap items-center gap-2 text-xs text-slate-400">
                            <span className="inline-flex items-center gap-1">
                                {row.original.source === 'telegram' ? (
                                    <>
                                        <Bot className="h-3.5 w-3.5 text-blue-500" aria-hidden="true" />
                                        <span>Via Telegram</span>
                                    </>
                                ) : (
                                    <>
                                        <Globe className="h-3.5 w-3.5 text-slate-400" aria-hidden="true" />
                                        <span>Via Web</span>
                                    </>
                                )}
                            </span>
                            {row.original.recorded_by_name && (
                                <span className="text-slate-500">
                                    • Oleh {row.original.recorded_by_name}
                                </span>
                            )}
                            {isTrashed && row.original.deleted_at && (
                                <span className="text-red-500">
                                    • Dihapus {row.original.deleted_at}
                                </span>
                            )}
                        </div>
                    </div>
                ),
            },
            {
                accessorKey: 'type',
                header: 'Tipe',
                cell: ({ row }) => {
                    const isIncome = row.original.type === 'income';
                    return (
                        <Badge variant={isIncome ? 'income' : 'expense'}>
                            {isIncome ? (
                                <ArrowDownLeft className="h-3 w-3 text-blue-600" aria-hidden="true" />
                            ) : (
                                <ArrowUpRight className="h-3 w-3 text-slate-500" aria-hidden="true" />
                            )}
                            <span>{isIncome ? 'Pemasukan' : 'Pengeluaran'}</span>
                        </Badge>
                    );
                },
            },
            {
                accessorKey: 'amount',
                header: 'Nominal',
                cell: ({ row }) => {
                    const isIncome = row.original.type === 'income';
                    return (
                        <span
                            className={`whitespace-nowrap font-semibold tabular-nums ${
                                isIncome ? 'text-blue-600' : 'text-slate-900'
                            }`}
                        >
                            {isIncome ? '+ ' : '- '}
                            {formatRupiah(row.original.amount)}
                        </span>
                    );
                },
            },
            {
                id: 'actions',
                header: 'Aksi',
                enableSorting: false,
                cell: ({ row }) =>
                    isTrashed ? (
                        <div className="flex items-center justify-end gap-1">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                onClick={() => onRestore(row.original)}
                                className="h-8 gap-1 text-xs"
                            >
                                <RotateCcw className="h-3.5 w-3.5 text-blue-600" aria-hidden="true" />
                                <span>Pulihkan</span>
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={() => onForceDelete(row.original)}
                                aria-label={`Hapus permanen transaksi ${row.original.description}`}
                                title="Hapus Permanen"
                                className="text-slate-500 hover:bg-red-50 hover:text-red-600"
                            >
                                <Trash2 className="h-4 w-4" aria-hidden="true" />
                            </Button>
                        </div>
                    ) : (
                        <div className="flex items-center justify-end gap-1">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={() => onEdit(row.original)}
                                aria-label={`Edit transaksi ${row.original.description}`}
                                title="Edit"
                            >
                                <Pencil className="h-4 w-4" aria-hidden="true" />
                            </Button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                onClick={() => onDelete(row.original)}
                                aria-label={`Hapus transaksi ${row.original.description}`}
                                title="Pindahkan ke Sampah"
                                className="text-slate-500 hover:bg-red-50 hover:text-red-600"
                            >
                                <Trash2 className="h-4 w-4" aria-hidden="true" />
                            </Button>
                        </div>
                    ),
            },
        ],
        [isTrashed, onEdit, onDelete, onRestore, onForceDelete],
    );

    const table = useReactTable({
        data: transactions,
        columns,
        getRowId: (row) => String(row.id),
        enableRowSelection: true,
        state: {
            sorting,
            globalFilter,
            rowSelection,
        },
        onSortingChange: (updater) => {
            const next = typeof updater === 'function' ? updater(sorting) : updater;
            setSorting(next);

            if (next.length > 0) {
                const { id, desc } = next[0];
                setSortAnnouncement(`Tabel diurutkan berdasarkan ${id} (${desc ? 'menurun' : 'menaik'}).`);
            }
        },
        onGlobalFilterChange: setGlobalFilter,
        onRowSelectionChange: setRowSelection,
        getCoreRowModel: getCoreRowModel(),
        getSortedRowModel: getSortedRowModel(),
        getFilteredRowModel: getFilteredRowModel(),
        getPaginationRowModel: getPaginationRowModel(),
        initialState: {
            pagination: {
                pageSize: 10,
            },
        },
    });

    const filteredCount = table.getFilteredRowModel().rows.length;
    const { pageIndex, pageSize } = table.getState().pagination;
    const pageCount = Math.max(1, table.getPageCount());
    const startRow = filteredCount === 0 ? 0 : pageIndex * pageSize + 1;
    const endRow = Math.min(filteredCount, (pageIndex + 1) * pageSize);

    const selectedRows = table.getSelectedRowModel().rows.map((r) => r.original);
    const selectedIds = selectedRows.map((r) => r.id);

    return (
        <div className="space-y-4">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <search className="relative w-full sm:max-w-sm">
                    <label htmlFor="table-quick-search" className="sr-only">
                        Cari cepat di tabel transaksi
                    </label>
                    <Search
                        className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400"
                        aria-hidden="true"
                    />
                    <Input
                        id="table-quick-search"
                        type="search"
                        value={globalFilter}
                        onChange={(e) => setGlobalFilter(e.target.value)}
                        placeholder="Cari cepat deskripsi transaksi..."
                        className="pl-9"
                    />
                </search>

                <div className="flex items-center justify-between gap-3 sm:justify-end">
                    <span className="text-xs text-slate-500">
                        {filteredCount} transaksi
                    </span>
                    <div className="flex items-center gap-2">
                        <span className="text-xs text-slate-500">Baris:</span>
                        <Select
                            value={String(pageSize)}
                            onValueChange={(val) => table.setPageSize(Number(val))}
                        >
                            <SelectTrigger className="h-8 w-[72px] text-xs" aria-label="Jumlah baris per halaman">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="5">5</SelectItem>
                                <SelectItem value="10">10</SelectItem>
                                <SelectItem value="25">25</SelectItem>
                                <SelectItem value="50">50</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
            </div>

            <AnimatePresence>
                {selectedIds.length > 0 && (
                    <motion.div
                        initial={{ opacity: 0, y: -6 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: -6 }}
                        transition={{ duration: 0.16 }}
                        className="flex flex-col gap-2 rounded-lg border border-blue-200 bg-blue-50/70 px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between"
                    >
                        <div className="flex items-center gap-2 text-sm font-medium text-blue-800">
                            <CheckSquare className="h-4 w-4 text-blue-600" aria-hidden="true" />
                            <span>{selectedIds.length} transaksi dipilih</span>
                        </div>

                        <div className="flex items-center gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={() => setRowSelection({})}
                                className="h-8 text-xs text-slate-600"
                            >
                                <X className="h-3.5 w-3.5" aria-hidden="true" />
                                <span>Batal Pilih</span>
                            </Button>
                            {isTrashed ? (
                                <Button
                                    type="button"
                                    size="sm"
                                    onClick={() => onBulkRestore(selectedIds)}
                                    className="h-8 text-xs"
                                >
                                    <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Pulihkan Terpilih</span>
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    variant="destructive"
                                    size="sm"
                                    onClick={() => onBulkDelete(selectedIds)}
                                    className="h-8 text-xs"
                                >
                                    <Trash2 className="h-3.5 w-3.5" aria-hidden="true" />
                                    <span>Hapus Terpilih</span>
                                </Button>
                            )}
                        </div>
                    </motion.div>
                )}
            </AnimatePresence>

            <div role="status" className="sr-only">
                {sortAnnouncement}
            </div>

            <div
                tabIndex={0}
                role="region"
                aria-labelledby="transactions-table-title"
                className="overflow-x-auto rounded-lg border border-slate-200 bg-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
            >
                <Table className="min-w-[760px]">
                    <caption id="transactions-table-title" className="sr-only">
                        Daftar Riwayat Transaksi Keuangan
                    </caption>
                    <TableHeader>
                        {table.getHeaderGroups().map((headerGroup) => (
                            <TableRow key={headerGroup.id} className="hover:bg-transparent">
                                {headerGroup.headers.map((header) => {
                                    const canSort = header.column.getCanSort();
                                    const sorted = header.column.getIsSorted();
                                    const isActions = header.id === 'actions';
                                    const isAmount = header.id === 'amount';
                                    const isSelect = header.id === 'select';
                                    const isRowNumber = header.id === 'row_number';

                                    return (
                                        <TableHead
                                            key={header.id}
                                            scope="col"
                                            aria-sort={
                                                canSort && sorted
                                                    ? sorted === 'asc'
                                                        ? 'ascending'
                                                        : 'descending'
                                                    : undefined
                                            }
                                            className={
                                                isSelect
                                                    ? 'w-11 px-3 text-center'
                                                    : isRowNumber
                                                      ? 'w-12 px-3'
                                                      : isActions
                                                        ? 'text-right'
                                                        : isAmount
                                                          ? 'text-right'
                                                          : undefined
                                            }
                                        >
                                            {canSort ? (
                                                <button
                                                    type="button"
                                                    onClick={header.column.getToggleSortingHandler()}
                                                    className={`flex h-11 w-full items-center gap-1.5 px-4 text-xs font-semibold uppercase tracking-wider text-slate-500 transition-colors hover:text-blue-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-blue-600 ${
                                                        isAmount ? 'justify-end' : 'justify-start'
                                                    }`}
                                                >
                                                    <span>
                                                        {flexRender(
                                                            header.column.columnDef.header,
                                                            header.getContext(),
                                                        )}
                                                    </span>
                                                    <SortIcon direction={sorted} />
                                                </button>
                                            ) : (
                                                flexRender(
                                                    header.column.columnDef.header,
                                                    header.getContext(),
                                                )
                                            )}
                                        </TableHead>
                                    );
                                })}
                            </TableRow>
                        ))}
                    </TableHeader>
                    <TableBody>
                        {table.getRowModel().rows.length > 0 ? (
                            table.getRowModel().rows.map((row) => (
                                <TableRow
                                    key={row.id}
                                    className={row.getIsSelected() ? 'bg-blue-50/40' : undefined}
                                >
                                    {row.getVisibleCells().map((cell) => {
                                        const isActions = cell.column.id === 'actions';
                                        const isAmount = cell.column.id === 'amount';
                                        const isSelect = cell.column.id === 'select';
                                        const isRowNumber = cell.column.id === 'row_number';

                                        return (
                                            <TableCell
                                                key={cell.id}
                                                className={
                                                    isSelect
                                                        ? 'px-3 text-center'
                                                        : isRowNumber
                                                          ? 'px-3'
                                                          : isActions || isAmount
                                                            ? 'text-right'
                                                            : undefined
                                                }
                                            >
                                                {flexRender(
                                                    cell.column.columnDef.cell,
                                                    cell.getContext(),
                                                )}
                                            </TableCell>
                                        );
                                    })}
                                </TableRow>
                            ))
                        ) : (
                            <TableRow className="hover:bg-transparent">
                                <TableCell
                                    colSpan={columns.length}
                                    className="h-32 text-center text-sm text-slate-400"
                                >
                                    {isTrashed
                                        ? 'Tidak ada transaksi di folder sampah.'
                                        : 'Belum ada transaksi pada periode atau filter ini.'}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
            </div>

            <div className="flex flex-col gap-3 border-t border-slate-100 pt-3 sm:flex-row sm:items-center sm:justify-between">
                <p className="text-xs text-slate-500">
                    Menampilkan <span className="font-medium text-slate-700">{startRow}–{endRow}</span> dari{' '}
                    <span className="font-medium text-slate-700">{filteredCount}</span> transaksi • Halaman{' '}
                    <span className="font-medium text-slate-700">{pageIndex + 1}</span> dari{' '}
                    <span className="font-medium text-slate-700">{pageCount}</span>
                </p>
                <div className="flex items-center gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => table.previousPage()}
                        disabled={!table.getCanPreviousPage()}
                    >
                        <ChevronLeft className="h-4 w-4" aria-hidden="true" />
                        <span>Sebelumnya</span>
                    </Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => table.nextPage()}
                        disabled={!table.getCanNextPage()}
                    >
                        <span>Berikutnya</span>
                        <ChevronRight className="h-4 w-4" aria-hidden="true" />
                    </Button>
                </div>
            </div>
        </div>
    );
}
