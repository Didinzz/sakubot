import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import {
    Bot,
    Check,
    Clock,
    Copy,
    Loader2,
    ShieldCheck,
    Trash2,
    UserCheck,
    UserPlus,
    UserX,
    Users,
} from 'lucide-react';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout';
import { Badge } from '@/Components/ui/badge';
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

export default function BotMembers({ members, botUsername, ownerTelegramId }) {
    const [copiedId, setCopiedId] = useState(null);
    const [deletingMember, setDeletingMember] = useState(null);
    const [processingDelete, setProcessingDelete] = useState(false);

    const { data, setData, post, processing, errors, reset } = useForm({
        name: '',
    });

    const pendingInvites = members.filter((m) => m.is_pending);
    const joinedMembers = members.filter((m) => !m.is_pending);

    const handleCreateInvite = (e) => {
        e.preventDefault();
        post(route('bot-members.store'), {
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    const handleCopy = async (id, url) => {
        if (!url) {
            return;
        }

        try {
            await navigator.clipboard.writeText(url);
            setCopiedId(id);
            setTimeout(() => setCopiedId(null), 2000);
        } catch {
            setCopiedId(null);
        }
    };

    const handleToggle = (member) => {
        router.patch(
            route('bot-members.toggle', member.id),
            {},
            { preserveScroll: true },
        );
    };

    const handleConfirmDelete = () => {
        if (!deletingMember) {
            return;
        }

        setProcessingDelete(true);
        router.delete(route('bot-members.destroy', deletingMember.id), {
            preserveScroll: true,
            onFinish: () => {
                setProcessingDelete(false);
                setDeletingMember(null);
            },
        });
    };

    return (
        <AuthenticatedLayout
            header={
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-xl font-semibold tracking-tight text-slate-900">
                            Akses Bot Telegram
                        </h1>
                        <p className="mt-0.5 text-sm text-slate-500">
                            Hanya pemilik akun dan orang yang Anda undang yang bisa mencatat transaksi lewat bot.
                        </p>
                    </div>
                    {botUsername && (
                        <Badge variant="outline" className="w-fit px-3 py-1 text-xs">
                            <Bot className="h-3.5 w-3.5 text-blue-600" aria-hidden="true" />
                            <span>@{botUsername}</span>
                        </Badge>
                    )}
                </div>
            }
        >
            <Head title="Akses Bot Telegram" />

            <div className="mx-auto max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8">
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    {/* Form Buat Undangan */}
                    <Card className="lg:col-span-5">
                        <CardHeader>
                            <div className="flex items-center gap-2.5">
                                <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                                    <UserPlus className="h-4 w-4" aria-hidden="true" />
                                </span>
                                <div>
                                    <CardTitle className="text-base">
                                        Undang Anggota Baru
                                    </CardTitle>
                                    <CardDescription className="mt-0.5 text-xs">
                                        Buat link sekali pakai (berlaku 24 jam) untuk dikirim ke Papa atau tim Anda.
                                    </CardDescription>
                                </div>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <form onSubmit={handleCreateInvite} className="space-y-4">
                                <div className="space-y-2">
                                    <Label htmlFor="member-name">Nama / Label Penginput</Label>
                                    <Input
                                        id="member-name"
                                        name="name"
                                        type="text"
                                        required
                                        value={data.name}
                                        onChange={(e) => setData('name', e.target.value)}
                                        placeholder="Contoh: Papa, Kasir Toko"
                                        aria-invalid={Boolean(errors.name)}
                                        aria-describedby={errors.name ? 'member-name-error' : undefined}
                                    />
                                    {errors.name && (
                                        <p id="member-name-error" className="text-xs text-red-600">
                                            {errors.name}
                                        </p>
                                    )}
                                </div>

                                <Button type="submit" disabled={processing} className="w-full">
                                    {processing ? (
                                        <Loader2 className="h-4 w-4 animate-spin" aria-hidden="true" />
                                    ) : (
                                        <UserPlus className="h-4 w-4" aria-hidden="true" />
                                    )}
                                    <span>Buat Link Undangan</span>
                                </Button>
                            </form>

                            <div className="rounded-lg border border-slate-200 bg-slate-50/70 p-3.5 text-xs text-slate-600">
                                <p className="font-semibold text-slate-800">
                                    Shortcut dari Telegram:
                                </p>
                                <p className="mt-1">
                                    Anda juga bisa langsung kirim perintah{' '}
                                    <code className="rounded bg-white px-1.5 py-0.5 text-blue-700 border border-slate-200">
                                        /undang Papa
                                    </code>{' '}
                                    ke bot untuk membuat link undangan tanpa membuka web.
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Daftar Undangan Menunggu & Anggota Terdaftar */}
                    <div className="space-y-6 lg:col-span-7">
                        {/* Pemilik */}
                        <Card className="border-blue-100">
                            <CardContent className="flex items-center justify-between p-4 sm:p-5">
                                <div className="flex items-center gap-3">
                                    <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-600 text-white">
                                        <ShieldCheck className="h-4 w-4" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <p className="text-sm font-semibold text-slate-900">
                                            Pemilik Pembukuan (Admin)
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            {ownerTelegramId
                                                ? `Telegram ID: ${ownerTelegramId}`
                                                : 'Belum tertaut — kirim /start ke bot Telegram Anda'}
                                        </p>
                                    </div>
                                </div>
                                <Badge>Akses Penuh</Badge>
                            </CardContent>
                        </Card>

                        {/* Undangan Pending */}
                        {pendingInvites.length > 0 && (
                            <Card>
                                <CardHeader className="pb-3">
                                    <div className="flex items-center gap-2">
                                        <Clock className="h-4 w-4 text-blue-600" aria-hidden="true" />
                                        <CardTitle className="text-base">
                                            Link Undangan Menunggu ({pendingInvites.length})
                                        </CardTitle>
                                    </div>
                                    <CardDescription className="text-xs">
                                        Salin link dan kirimkan ke orang yang diundang agar mereka tekan Start di Telegram.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {pendingInvites.map((invite) => (
                                        <div
                                            key={invite.id}
                                            className="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-3.5 sm:flex-row sm:items-center sm:justify-between"
                                        >
                                            <div className="min-w-0 space-y-1">
                                                <div className="flex items-center gap-2">
                                                    <span className="text-sm font-semibold text-slate-900">
                                                        {invite.name}
                                                    </span>
                                                    <Badge variant={invite.is_expired ? 'expense' : 'default'}>
                                                        {invite.is_expired ? 'Kedaluwarsa' : 'Menunggu'}
                                                    </Badge>
                                                </div>
                                                {invite.invite_url ? (
                                                    <p className="truncate text-xs text-slate-500">
                                                        {invite.invite_url}
                                                    </p>
                                                ) : (
                                                    <p className="text-xs text-red-600">
                                                        Username bot belum terdeteksi — pastikan token bot valid.
                                                    </p>
                                                )}
                                                {invite.invite_expires_at && (
                                                    <p className="text-[11px] text-slate-400">
                                                        Berlaku sampai: {invite.invite_expires_at}
                                                    </p>
                                                )}
                                            </div>

                                            <div className="flex shrink-0 items-center gap-2">
                                                {invite.invite_url && !invite.is_expired && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            handleCopy(invite.id, invite.invite_url)
                                                        }
                                                    >
                                                        {copiedId === invite.id ? (
                                                            <>
                                                                <Check
                                                                    className="h-3.5 w-3.5 text-blue-600"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>Tersalin</span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Copy
                                                                    className="h-3.5 w-3.5"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>Salin Link</span>
                                                            </>
                                                        )}
                                                    </Button>
                                                )}
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() => setDeletingMember(invite)}
                                                    aria-label={`Batalkan undangan ${invite.name}`}
                                                    className="text-slate-500 hover:bg-red-50 hover:text-red-600"
                                                >
                                                    <Trash2 className="h-4 w-4" aria-hidden="true" />
                                                </Button>
                                            </div>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* Anggota Terdaftar */}
                        <Card>
                            <CardHeader className="pb-3">
                                <div className="flex items-center gap-2">
                                    <Users className="h-4 w-4 text-blue-600" aria-hidden="true" />
                                    <CardTitle className="text-base">
                                        Anggota Terdaftar ({joinedMembers.length})
                                    </CardTitle>
                                </div>
                                <CardDescription className="text-xs">
                                    Anggota aktif bisa mencatat pemasukan/pengeluaran dan melihat rekap via bot.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                {joinedMembers.length > 0 ? (
                                    <div className="space-y-3">
                                        {joinedMembers.map((member) => (
                                            <div
                                                key={member.id}
                                                className="flex flex-col gap-3 rounded-lg border border-slate-200 bg-white p-3.5 sm:flex-row sm:items-center sm:justify-between"
                                            >
                                                <div className="space-y-1">
                                                    <div className="flex items-center gap-2">
                                                        <span className="text-sm font-semibold text-slate-900">
                                                            {member.name}
                                                        </span>
                                                        <Badge variant={member.is_active ? 'income' : 'expense'}>
                                                            {member.is_active ? 'Aktif' : 'Nonaktif'}
                                                        </Badge>
                                                    </div>
                                                    <p className="text-xs text-slate-500">
                                                        {member.telegram_username
                                                            ? `@${member.telegram_username} • `
                                                            : ''}
                                                        ID: {member.telegram_id}
                                                        {member.joined_at
                                                            ? ` • Gabung ${member.joined_at}`
                                                            : ''}
                                                    </p>
                                                </div>

                                                <div className="flex shrink-0 items-center gap-2">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => handleToggle(member)}
                                                    >
                                                        {member.is_active ? (
                                                            <>
                                                                <UserX
                                                                    className="h-3.5 w-3.5 text-slate-500"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>Nonaktifkan</span>
                                                            </>
                                                        ) : (
                                                            <>
                                                                <UserCheck
                                                                    className="h-3.5 w-3.5 text-blue-600"
                                                                    aria-hidden="true"
                                                                />
                                                                <span>Aktifkan</span>
                                                            </>
                                                        )}
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="ghost"
                                                        size="icon"
                                                        onClick={() => setDeletingMember(member)}
                                                        aria-label={`Hapus akses ${member.name}`}
                                                        className="text-slate-500 hover:bg-red-50 hover:text-red-600"
                                                    >
                                                        <Trash2 className="h-4 w-4" aria-hidden="true" />
                                                    </Button>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-slate-200 bg-slate-50/40 py-10 text-center">
                                        <Users className="h-8 w-8 text-slate-300" aria-hidden="true" />
                                        <p className="mt-2 text-sm font-medium text-slate-500">
                                            Belum ada anggota lain
                                        </p>
                                        <p className="mt-0.5 text-xs text-slate-400">
                                            Buat link undangan di sebelah kiri atau ketik /undang Nama di Telegram.
                                        </p>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>

            <Dialog
                open={Boolean(deletingMember)}
                onOpenChange={(open) => {
                    if (!open && !processingDelete) {
                        setDeletingMember(null);
                    }
                }}
            >
                <DialogContent aria-labelledby="delete-member-title">
                    <DialogHeader>
                        <DialogTitle id="delete-member-title" className="flex items-center gap-2">
                            <Trash2 className="h-5 w-5 text-red-600" aria-hidden="true" />
                            <span>Hapus Akses Anggota?</span>
                        </DialogTitle>
                        <DialogDescription>
                            {deletingMember?.is_pending
                                ? `Link undangan untuk "${deletingMember?.name}" akan dibatalkan dan tidak bisa dipakai lagi.`
                                : `"${deletingMember?.name}" tidak akan bisa mengirim catatan ke bot Telegram lagi. Transaksi yang sudah dicatat sebelumnya tetap aman.`}
                        </DialogDescription>
                    </DialogHeader>

                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            autoFocus
                            disabled={processingDelete}
                            onClick={() => setDeletingMember(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={processingDelete}
                            onClick={handleConfirmDelete}
                        >
                            {processingDelete && (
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
