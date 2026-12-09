import { Link, router, usePage } from '@inertiajs/react';
import {
    ArchiveRestoreIcon,
    ChartColumnIcon,
    FileTextIcon,
    HouseIcon,
    IdCardIcon,
    LandmarkIcon,
    LogOutIcon,
    MapPinIcon,
    MenuIcon,
    MoonIcon,
    NewspaperIcon,
    PackageOpenIcon,
    TagsIcon,
    SunIcon,
    UserRoundIcon,
    UsersIcon,
    UsersRoundIcon,
    XIcon,
} from 'lucide-react';
import { useState, type ReactNode } from 'react';

import { Toaster } from '@/components/ui/toast';
import { bersihkanSemuaDraf } from '@/lib/draf';
import { useTheme } from '@/lib/theme';
import { cn } from '@/lib/utils';
import type { PropsBersama } from '@/types';

/*
 * Menu hanya memuat halaman yang rutenya benar-benar ada. Fitur yang
 * belum dibangun tidak ditampilkan sebagai menu mati; tambahkan entri
 * di sini bersamaan dengan rutenya pada task berikutnya.
 */
interface ItemMenu {
    label: string;
    href: string;
    ikon: typeof HouseIcon;
    /** Awalan URL yang menandai menu aktif, bila lebih luas dari href. */
    aktifPrefix?: string;
}

const menuDasar: ItemMenu[] = [
    { label: 'Beranda', href: '/admin', ikon: HouseIcon },
];

/** Menu hanya rute nyata, tampil sesuai izin pengguna. */
function useMenu() {
    const { auth } = usePage<PropsBersama>().props;
    const izin = auth?.user?.izin ?? [];
    const menu: ItemMenu[] = [...menuDasar];
    if (izin.includes('penduduk.lihat')) {
        menu.push({ label: 'Penduduk', href: '/admin/penduduk', ikon: UserRoundIcon });
    }
    if (izin.includes('keluarga.lihat')) {
        menu.push({ label: 'Keluarga', href: '/admin/keluarga', ikon: UsersRoundIcon });
    }
    if (izin.includes('perangkat.lihat')) {
        menu.push({
            label: 'Perangkat Desa',
            href: '/admin/perangkat',
            ikon: IdCardIcon,
        });
    }
    // Layanan Surat menuju arsip untuk pemegang surat.lihat (dari
    // sana dapat membuat surat dan mengelola jenis sesuai izin),
    // formulir buat untuk penerbit tanpa izin lihat, dan daftar
    // jenis untuk pengelola jenis saja.
    if (
        izin.includes('surat.lihat') ||
        izin.includes('surat.tambah') ||
        izin.includes('surat.ubah')
    ) {
        menu.push({
            label: 'Layanan Surat',
            href: izin.includes('surat.lihat')
                ? '/admin/surat'
                : izin.includes('surat.tambah')
                  ? '/admin/surat/buat'
                  : '/admin/surat/jenis',
            ikon: FileTextIcon,
            aktifPrefix: '/admin/surat',
        });
    }
    if (izin.includes('konten.lihat')) {
        menu.push({
            label: 'Konten',
            href: '/admin/konten/artikel',
            ikon: NewspaperIcon,
            aktifPrefix: '/admin/konten',
        });
    }
    if (izin.includes('statistik.lihat')) {
        menu.push({
            label: 'Statistik',
            href: '/admin/statistik',
            ikon: ChartColumnIcon,
        });
    }
    if (izin.includes('wilayah.lihat')) {
        menu.push({ label: 'Wilayah', href: '/admin/wilayah', ikon: MapPinIcon });
    }
    if (izin.includes('pengaturan.lihat')) {
        menu.push({
            label: 'Pengaturan Desa',
            href: '/admin/pengaturan/desa',
            ikon: LandmarkIcon,
        });
        menu.push({
            label: 'Kategori Master',
            href: '/admin/pengaturan/kategori',
            ikon: TagsIcon,
        });
    }
    if (auth?.user?.peran === 'admin') {
        menu.push({
            label: 'Akun Pengguna',
            href: '/admin/pengaturan/akun',
            ikon: UsersIcon,
        });
        menu.push({
            label: 'Backup & Restore',
            href: '/admin/pengaturan/backup',
            ikon: ArchiveRestoreIcon,
        });
        menu.push({
            label: 'Update Aplikasi',
            href: '/admin/pengaturan/update',
            ikon: PackageOpenIcon,
        });
    }
    return menu;
}

function TombolKeluar({ className }: { className?: string }) {
    return (
        <button
            type="button"
            onClick={() => {
                bersihkanSemuaDraf();
                router.post('/admin/logout');
            }}
            className={cn(
                'inline-flex min-h-11 items-center gap-2 rounded-md px-3 text-sm font-medium transition-colors',
                className,
            )}
        >
            <LogOutIcon className="size-5" aria-hidden="true" />
            <span>Keluar</span>
        </button>
    );
}

function TombolTema({ className }: { className?: string }) {
    const { tema, toggleTema } = useTheme();
    const gelap = tema === 'dark';

    return (
        <button
            type="button"
            onClick={toggleTema}
            aria-label={
                gelap ? 'Ganti ke tema terang' : 'Ganti ke tema gelap'
            }
            className={cn(
                'inline-flex min-h-11 items-center gap-2 rounded-md border border-input bg-background px-3 text-sm font-medium text-foreground transition-colors hover:bg-accent hover:text-accent-foreground active:bg-accent/80',
                className,
            )}
        >
            {gelap ? (
                <SunIcon className="size-5" aria-hidden="true" />
            ) : (
                <MoonIcon className="size-5" aria-hidden="true" />
            )}
            <span>{gelap ? 'Tema terang' : 'Tema gelap'}</span>
        </button>
    );
}

function Merek() {
    return (
        <Link
            href="/admin"
            className="inline-flex min-h-11 items-center rounded-md px-1 text-xl font-extrabold tracking-tight text-sidebar-foreground"
        >
            Awan<span className="text-sidebar-primary">Desa</span>
        </Link>
    );
}

function Navigasi({ onPindah }: { onPindah?: () => void }) {
    const { url } = usePage();
    const menu = useMenu();

    return (
        <nav aria-label="Menu utama">
            <ul className="flex flex-col gap-1">
                {menu.map((item) => {
                    const aktif =
                        item.href === '/admin'
                            ? url === '/admin'
                            : url.startsWith(item.aktifPrefix ?? item.href);
                    const Ikon = item.ikon;

                    return (
                        <li key={item.href}>
                            <Link
                                href={item.href}
                                onClick={onPindah}
                                aria-current={aktif ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-11 items-center gap-3 rounded-md px-3 text-sm font-medium transition-colors',
                                    aktif
                                        ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                                        : 'text-sidebar-muted-foreground hover:bg-sidebar-accent/60 hover:text-sidebar-foreground',
                                )}
                            >
                                <Ikon
                                    className={cn(
                                        'size-5 shrink-0',
                                        aktif && 'text-sidebar-primary',
                                    )}
                                    aria-hidden="true"
                                />
                                {item.label}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

interface AdminLayoutProps {
    judul: string;
    children: ReactNode;
}

export default function AdminLayout({ judul, children }: AdminLayoutProps) {
    const { auth, versi_app } = usePage<PropsBersama>().props;
    const [menuTerbuka, setMenuTerbuka] = useState(false);

    return (
        <div className="min-h-screen bg-background text-foreground">
            <a
                href="#isi"
                className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-[60] focus:flex focus:min-h-11 focus:items-center focus:rounded-md focus:bg-primary focus:px-4 focus:text-primary-foreground"
            >
                Lewati ke isi
            </a>

            {/* Bilah atas HP: merek, tombol menu, dan toggle tema. */}
            <header className="sticky top-0 z-40 bg-sidebar text-sidebar-foreground lg:hidden">
                <div className="flex min-h-16 items-center justify-between gap-2 px-4">
                    <Merek />
                    <div className="flex items-center gap-2">
                        <TombolTema className="border-sidebar-border bg-transparent text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground" />
                        <button
                            type="button"
                            onClick={() => setMenuTerbuka((v) => !v)}
                            aria-expanded={menuTerbuka}
                            aria-controls="menu-ponsel"
                            aria-label={
                                menuTerbuka ? 'Tutup menu' : 'Buka menu'
                            }
                            className="flex size-11 items-center justify-center rounded-md transition-colors hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                        >
                            {menuTerbuka ? (
                                <XIcon className="size-6" aria-hidden="true" />
                            ) : (
                                <MenuIcon
                                    className="size-6"
                                    aria-hidden="true"
                                />
                            )}
                        </button>
                    </div>
                </div>
                {menuTerbuka && (
                    <div
                        id="menu-ponsel"
                        className="border-t border-sidebar-border px-4 py-3"
                    >
                        <Navigasi onPindah={() => setMenuTerbuka(false)} />
                        {auth?.user && (
                            <div className="mt-2 flex items-center justify-between gap-2 border-t border-sidebar-border pt-2">
                                <p className="min-w-0 truncate text-sm">
                                    {auth.user.name}
                                    <span className="block truncate text-sidebar-muted-foreground">
                                        {auth.user.username}
                                    </span>
                                </p>
                                <TombolKeluar className="shrink-0 text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground" />
                            </div>
                        )}
                        <p className="mt-2 px-1 text-xs text-sidebar-muted-foreground">
                            AwanDesa versi {versi_app}
                        </p>
                    </div>
                )}
            </header>

            {/* Sidebar deep navy untuk layar lebar, sama di kedua tema. */}
            <aside className="fixed inset-y-0 left-0 z-40 hidden w-64 flex-col bg-sidebar text-sidebar-foreground lg:flex">
                <div className="px-5 pt-5 pb-2">
                    <Merek />
                    <p className="px-1 text-sm text-sidebar-muted-foreground">
                        Sistem Informasi Desa
                    </p>
                </div>
                <div className="flex-1 overflow-y-auto px-3 py-4">
                    <Navigasi />
                </div>
                {auth?.user && (
                    <div className="border-t border-sidebar-border px-5 py-4">
                        <p className="truncate text-sm font-semibold">
                            {auth.user.name}
                        </p>
                        <p className="truncate text-sm text-sidebar-muted-foreground">
                            {auth.user.username}
                        </p>
                        <TombolKeluar className="-ml-3 mt-1 text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground" />
                        <p className="mt-2 text-xs text-sidebar-muted-foreground">
                            AwanDesa versi {versi_app}
                        </p>
                    </div>
                )}
            </aside>

            <div className="lg:pl-64">
                <header className="sticky top-0 z-30 hidden min-h-16 items-center justify-between gap-4 border-b bg-background px-6 shadow-sm lg:flex">
                    <p className="text-base font-semibold">{judul}</p>
                    <TombolTema />
                </header>
                <main id="isi" className="mx-auto w-full max-w-[88rem] px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                    {children}
                </main>
            </div>

            <Toaster />
        </div>
    );
}
