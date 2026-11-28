import { useMemo, useState } from 'react';
import { flexRender } from '@tanstack/react-table';
import {
    getCoreRowModel,
    getFilteredRowModel,
    getPaginationRowModel,
    getSortedRowModel,
    useLegacyTable as useReactTable,
} from '@tanstack/react-table/legacy';
import {
    ArrowDown,
    ArrowDownLeft,
    ArrowUp,
    ArrowUpDown,
    ArrowUpRight,
    Bot,
    ChevronLeft,
    ChevronRight,
    Globe,
    Pencil,
    Search,
    Trash2,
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
    CategoryIcon,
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

export default function TransactionsTable({ transactions, onEdit, onDelete }) {
    const [sorting, setSorting] = useState([{ id: 'transaction_date', desc: true }]);
    const [globalFilter, setGlobalFilter] = useState('');
    const [sortAnnouncement, setSortAnnouncement] = useState('');

    const columns = useMemo(
        () => [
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
                    <div className="min-w-[220px] max-w-md space-y-1">
                        <p className="whitespace-normal break-words text-sm leading-relaxed text-slate-800">
                            {row.original.description}
                        </p>
                        <div className="flex items-center gap-1.5 text-xs text-slate-400">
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
                        </div>
                    </div>
                ),
            },
            {
                id: 'category_name',
                accessorFn: (row) => row.category?.name ?? 'Lainnya',
                header: 'Kategori',
                cell: ({ row }) => {
                    const cat = row.original.category;
                    return (
                        <div className="inline-flex items-center gap-2 whitespace-nowrap text-sm text-slate-700">
                            <span className="flex h-7 w-7 items-center justify-center rounded-md border border-slate-200 bg-slate-50 text-blue-600">
                                <CategoryIcon name={cat?.icon} className="h-3.5 w-3.5" />
                            </span>
                            <span>{cat?.name ?? 'Lainnya'}</span>
                        </div>
                    );
                },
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
                cell: ({ row }) => (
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
                            title="Hapus"
                            className="text-slate-500 hover:bg-red-50 hover:text-red-600"
                        >
                            <Trash2 className="h-4 w-4" aria-hidden="true" />
                        </Button>
                    </div>
                ),
            },
        ],
        [onEdit, onDelete],
    );

    const table = useReactTable({
        data: transactions,
        columns,
        state: {
            sorting,
            globalFilter,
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
                        placeholder="Cari cepat deskripsi atau kategori..."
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
                                            className={isActions ? 'text-right' : isAmount ? 'text-right' : undefined}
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
                                <TableRow key={row.id}>
                                    {row.getVisibleCells().map((cell) => {
                                        const isActions = cell.column.id === 'actions';
                                        const isAmount = cell.column.id === 'amount';
                                        return (
                                            <TableCell
                                                key={cell.id}
                                                className={
                                                    isActions || isAmount ? 'text-right' : undefined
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
                                    Belum ada transaksi pada periode atau filter ini.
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
