import { motion } from 'motion/react';
import { CalendarRange, Filter, RotateCcw } from 'lucide-react';
import { Button } from '@/Components/ui/button';
import { Card, CardContent } from '@/Components/ui/card';
import { Input } from '@/Components/ui/input';
import { Label } from '@/Components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/Components/ui/select';

function toLocalYmd(date) {
    const year = date.getFullYear();
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

export function getPresetRange(preset) {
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

export default function DateRangeFilter({
    filters,
    onApply,
    onReset,
    showTypeFilter = false,
    layoutIdPrefix = 'date-preset',
}) {
    const isDirty =
        filters.preset !== 'month' || (showTypeFilter && filters.type !== 'all');

    return (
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
                                    onClick={() => {
                                        const range = getPresetRange(item.id);
                                        onApply({ ...range, preset: item.id });
                                    }}
                                    className={`relative rounded-md px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 ${
                                        isActive
                                            ? 'text-white'
                                            : 'text-slate-600 hover:text-slate-900'
                                    }`}
                                >
                                    {isActive && (
                                        <motion.span
                                            layoutId={`${layoutIdPrefix}-pill`}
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
                                        onApply({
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
                                        onApply({
                                            end_date: e.target.value,
                                            preset: 'custom',
                                        });
                                    }
                                }}
                                className="h-9 w-full lg:w-[165px]"
                            />
                        </div>
                    </div>

                    <div className="flex flex-wrap items-end gap-3">
                        {showTypeFilter && (
                            <div className="space-y-1.5">
                                <Label className="flex items-center gap-1.5 text-xs text-slate-500">
                                    <Filter className="h-3 w-3 text-blue-600" aria-hidden="true" />
                                    <span>Tipe Transaksi</span>
                                </Label>
                                <Select
                                    value={filters.type}
                                    onValueChange={(value) => onApply({ type: value })}
                                >
                                    <SelectTrigger className="h-9 w-full sm:w-[170px]" aria-label="Filter tipe transaksi">
                                        <SelectValue placeholder="Semua Tipe" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Tipe</SelectItem>
                                        <SelectItem value="expense">Pengeluaran</SelectItem>
                                        <SelectItem value="income">Pemasukan</SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                        )}

                        {isDirty && (
                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                onClick={onReset}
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
    );
}
