import Dropdown from '@/Components/Dropdown';
import NavLink from '@/Components/NavLink';
import ResponsiveNavLink from '@/Components/ResponsiveNavLink';
import { Link, usePage } from '@inertiajs/react';
import { MotionConfig, motion } from 'motion/react';
import {
    BarChart3,
    ChevronDown,
    LogOut,
    Menu,
    ReceiptText,
    User as UserIcon,
    Users,
    Wallet,
    X,
} from 'lucide-react';
import { useState } from 'react';

export default function AuthenticatedLayout({ header, children }) {
    const page = usePage();
    const user = page.props.auth.user;

    const [showingNavigationDropdown, setShowingNavigationDropdown] = useState(false);

    return (
        <MotionConfig reducedMotion="user">
            <div className="min-h-screen bg-slate-50/50">
                <nav aria-label="Navigasi utama" className="border-b border-slate-200 bg-white">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="flex h-16 justify-between">
                            <div className="flex items-center">
                                <Link
                                    href={route('dashboard')}
                                    className="flex shrink-0 items-center gap-2.5 text-slate-900"
                                >
                                    <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-blue-600 text-white shadow-sm">
                                        <Wallet className="h-5 w-5" aria-hidden="true" />
                                    </span>
                                    <span className="text-base font-bold tracking-tight">
                                        SakuBot
                                    </span>
                                </Link>

                                <div className="hidden space-x-6 sm:-my-px sm:ms-10 sm:flex sm:h-16">
                                    <NavLink
                                        href={route('dashboard')}
                                        active={route().current('dashboard')}
                                    >
                                        <ReceiptText className="h-4 w-4" aria-hidden="true" />
                                        <span>Riwayat</span>
                                    </NavLink>
                                    <NavLink
                                        href={route('charts')}
                                        active={route().current('charts')}
                                    >
                                        <BarChart3 className="h-4 w-4" aria-hidden="true" />
                                        <span>Grafik</span>
                                    </NavLink>
                                    <NavLink
                                        href={route('bot-members.index')}
                                        active={route().current('bot-members.*')}
                                    >
                                        <Users className="h-4 w-4" aria-hidden="true" />
                                        <span>Akses Bot</span>
                                    </NavLink>
                                </div>
                            </div>

                            <div className="hidden sm:ms-6 sm:flex sm:items-center">
                                <div className="relative ms-3">
                                    <Dropdown>
                                        <Dropdown.Trigger>
                                            <span className="inline-flex rounded-md">
                                                <button
                                                    type="button"
                                                    className="inline-flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-sm font-medium text-slate-700 transition hover:bg-slate-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-600"
                                                >
                                                    <UserIcon className="h-4 w-4 text-blue-600" aria-hidden="true" />
                                                    <span>{user.name}</span>
                                                    <ChevronDown className="h-4 w-4 text-slate-400" aria-hidden="true" />
                                                </button>
                                            </span>
                                        </Dropdown.Trigger>

                                        <Dropdown.Content>
                                            <Dropdown.Link href={route('profile.edit')}>
                                                Profil Akun
                                            </Dropdown.Link>
                                            <Dropdown.Link
                                                href={route('logout')}
                                                method="post"
                                                as="button"
                                            >
                                                Keluar
                                            </Dropdown.Link>
                                        </Dropdown.Content>
                                    </Dropdown>
                                </div>
                            </div>

                            <div className="-me-2 flex items-center sm:hidden">
                                <button
                                    type="button"
                                    onClick={() => setShowingNavigationDropdown((prev) => !prev)}
                                    className="inline-flex items-center justify-center rounded-md p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-700 focus:outline-none"
                                    aria-label="Buka menu navigasi"
                                    aria-expanded={showingNavigationDropdown}
                                >
                                    {showingNavigationDropdown ? (
                                        <X className="h-6 w-6" aria-hidden="true" />
                                    ) : (
                                        <Menu className="h-6 w-6" aria-hidden="true" />
                                    )}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div className={(showingNavigationDropdown ? 'block' : 'hidden') + ' sm:hidden border-t border-slate-100 bg-white'}>
                        <div className="space-y-1 pb-3 pt-2">
                            <ResponsiveNavLink
                                href={route('dashboard')}
                                active={route().current('dashboard')}
                            >
                                <span className="inline-flex items-center gap-2">
                                    <ReceiptText className="h-4 w-4" aria-hidden="true" />
                                    Riwayat
                                </span>
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                href={route('charts')}
                                active={route().current('charts')}
                            >
                                <span className="inline-flex items-center gap-2">
                                    <BarChart3 className="h-4 w-4" aria-hidden="true" />
                                    Grafik
                                </span>
                            </ResponsiveNavLink>
                            <ResponsiveNavLink
                                href={route('bot-members.index')}
                                active={route().current('bot-members.*')}
                            >
                                <span className="inline-flex items-center gap-2">
                                    <Users className="h-4 w-4" aria-hidden="true" />
                                    Akses Bot
                                </span>
                            </ResponsiveNavLink>
                        </div>

                        <div className="border-t border-slate-200 pb-3 pt-3">
                            <div className="px-4">
                                <div className="text-sm font-semibold text-slate-800">{user.name}</div>
                                <div className="text-xs text-slate-500">@{user.username}</div>
                            </div>

                            <div className="mt-3 space-y-1">
                                <ResponsiveNavLink href={route('profile.edit')}>
                                    Profil Akun
                                </ResponsiveNavLink>
                                <ResponsiveNavLink
                                    method="post"
                                    href={route('logout')}
                                    as="button"
                                >
                                    <span className="inline-flex items-center gap-2">
                                        <LogOut className="h-4 w-4" aria-hidden="true" />
                                        Keluar
                                    </span>
                                </ResponsiveNavLink>
                            </div>
                        </div>
                    </div>
                </nav>

                {header && (
                    <header className="border-b border-slate-200/80 bg-white">
                        <div className="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                            {header}
                        </div>
                    </header>
                )}

                <main>
                    <motion.div
                        key={page.component}
                        initial={{ opacity: 0, y: 6 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.22, ease: 'easeOut' }}
                    >
                        {children}
                    </motion.div>
                </main>
            </div>
        </MotionConfig>
    );
}
