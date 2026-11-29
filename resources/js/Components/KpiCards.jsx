import { motion } from 'motion/react';
import { ArrowDownLeft, ArrowUpRight, Scale } from 'lucide-react';
import { Card, CardContent, CardDescription, CardHeader } from '@/Components/ui/card';
import { formatRupiah } from '@/lib/formatters';

export default function KpiCards({ kpi, rangeDays }) {
    return (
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
    );
}
