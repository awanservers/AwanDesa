import { Link, router, usePage } from '@inertiajs/react';
import {
    ArchiveRestoreIcon,
    BellIcon,
    BoxesIcon,
    ChartColumnIcon,
    EllipsisIcon,
    FileTextIcon,
    HouseIcon,
    IdCardIcon,
    LandmarkIcon,
    LogOutIcon,
    MapPinIcon,
    MessageSquareWarningIcon,
    MoonIcon,
    NewspaperIcon,
    PackageOpenIcon,
    ScrollTextIcon,
    TagsIcon,
    SunIcon,
    UserRoundIcon,
    UsersIcon,
    UsersRoundIcon,
    XIcon,
} from 'lucide-react';
import { useEffect, useRef, useState, type ReactNode } from 'react';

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
    /** Label singkat untuk navigasi bawah HP. */
    labelPendek?: string;
    /** Menu utama navigasi bawah HP; sisanya masuk lembar Lainnya. */
    utama?: boolean;
    /** Angka badge menu (mis. pengaduan baru); kosong/0 tidak tampil. */
    badge?: number;
    /** Keterangan badge untuk pembaca layar, mis. "3 pengaduan baru". */
    badgeLabel?: string;
}

/** Badge angka menu: hitungan nyata dari server, bukan hiasan. */
function BadgeMenu({ item }: { item: ItemMenu }) {
    if (!item.badge) {
        return null;
    }
    return (
        <span
            aria-label={item.badgeLabel}
            className="ml-auto inline-flex min-w-6 items-center justify-center rounded-full bg-sidebar-primary px-1.5 py-0.5 text-xs font-bold text-sidebar-primary-foreground tabular-nums"
        >
            {item.badge > 99 ? '99+' : item.badge}
        </span>
    );
}

function itemAktif(item: ItemMenu, url: string): boolean {
    const path = url.split(/[?#]/)[0] ?? '';
    if (item.href === '/admin') {
        return path === '/admin';
    }
    const prefix = item.aktifPrefix ?? item.href;
    // Cocok per segmen path, bukan awalan teks bebas: hanya menu
    // yang segmennya sama yang menyala (mis. Inventaris tidak
    // ikut menyalakan menu lain).
    return path === prefix || path.startsWith(`${prefix}/`);
}

const menuDasar: ItemMenu[] = [
    { label: 'Beranda', href: '/admin', ikon: HouseIcon, utama: true },
];

/** Menu hanya rute nyata, tampil sesuai izin pengguna. */
function useMenu() {
    const { auth, pengaduan_baru } = usePage<PropsBersama>().props;
    const izin = auth?.user?.izin ?? [];
    const menu: ItemMenu[] = [...menuDasar];
    if (izin.includes('penduduk.lihat')) {
        menu.push({
            label: 'Penduduk',
            href: '/admin/penduduk',
            ikon: UserRoundIcon,
            utama: true,
        });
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
            labelPendek: 'Surat',
            utama: true,
        });
    }
    if (izin.includes('konten.lihat')) {
        menu.push({
            label: 'Konten',
            href: '/admin/konten/artikel',
            ikon: NewspaperIcon,
            aktifPrefix: '/admin/konten',
            utama: true,
        });
    }
    // Pengaduan warga: menu berizin pengaduan.lihat dengan badge
    // jumlah baru. Di HP masuk lembar Lainnya (bukan menu utama
    // bawah), badge tetap terlihat di tombol Lainnya.
    if (izin.includes('pengaduan.lihat')) {
        menu.push({
            label: 'Pengaduan',
            href: '/admin/pengaduan',
            ikon: MessageSquareWarningIcon,
            badge: pengaduan_baru ?? 0,
            badgeLabel: `${pengaduan_baru ?? 0} pengaduan baru`,
        });
    }
    // Inventaris aset desa: menu berizin inventaris.lihat. Di HP
    // masuk lembar Lainnya (bukan menu utama bawah), sama seperti
    // pengaduan.
    if (izin.includes('inventaris.lihat')) {
        menu.push({
            label: 'Inventaris',
            href: '/admin/inventaris',
            ikon: BoxesIcon,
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
    }
    // Kategori Master izinnya tersendiri (kategori.lihat), bukan
    // pengaturan.lihat: Operator Website tidak melihat menu ini.
    if (izin.includes('kategori.lihat')) {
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
        // Log aktivitas sengaja di urutan terakhir kelompok
        // pengaturan admin, bukan menu utama; di HP masuk lembar
        // Lainnya.
        menu.push({
            label: 'Log Aktivitas',
            href: '/admin/pengaturan/log-aktivitas',
            ikon: ScrollTextIcon,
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
            aria-label="Keluar"
            title="Keluar"
            className={cn(
                'inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-md transition-colors',
                className,
            )}
        >
            <LogOutIcon className="size-5" aria-hidden="true" />
        </button>
    );
}

/**
 * Blok akun ringkas bawah sidebar dan lembar Lainnya HP:
 * avatar inisial lingkaran, nama dan username satu baris,
 * Keluar ikon saja, versi kecil samar di bawahnya.
 */
function ProfilAkun() {
    const { auth, versi_app } = usePage<PropsBersama>().props;
    if (!auth?.user) return null;
    const inisial = auth.user.name
        .split(/\s+/)
        .slice(0, 2)
        .map((kata) => kata[0]?.toUpperCase() ?? '')
        .join('');
    return (
        <div>
            <div className="flex items-center gap-2.5">
                <span
                    aria-hidden="true"
                    className="inline-flex size-9 shrink-0 items-center justify-center rounded-full bg-sidebar-primary/20 text-xs font-bold text-sidebar-primary"
                >
                    {inisial}
                </span>
                <p className="min-w-0 flex-1 truncate text-sm">
                    <span className="font-semibold">{auth.user.name}</span>
                    {auth.user.username && (
                        <span className="text-sidebar-muted-foreground">
                            {' · @'}{auth.user.username}
                        </span>
                    )}
                </p>
                <TombolKeluar className="text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground" />
            </div>
            <p className="mt-1.5 text-[11px] text-sidebar-muted-foreground/70">
                {`AwanDesa versi ${versi_app}`}
            </p>
        </div>
    );
}

function TombolTema({
    className,
}: {
    className?: string;
}) {
    const { tema, toggleTema } = useTheme();
    const gelap = tema === 'dark';

    return (
        <button
            type="button"
            onClick={toggleTema}
            aria-label={
                gelap ? 'Ganti ke tema terang' : 'Ganti ke tema gelap'
            }
            title={gelap ? 'Tema terang' : 'Tema gelap'}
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
        </button>
    );
}

/**
 * Lonceng notifikasi bar atas: angka total hal yang perlu
 * ditindaklanjuti (pengaduan baru, aset terlambat, update
 * tersedia), klik membuka daftar tautan ke menu terkait.
 * Tanpa isi tampil keadaan kosong jujur, bukan angka hiasan.
 */
function LoncengNotifikasi({ className }: { className?: string }) {
    const { notifikasi } = usePage<PropsBersama>().props;
    const [terbuka, setTerbuka] = useState(false);
    const wadah = useRef<HTMLDivElement>(null);
    const total = notifikasi?.total ?? 0;
    const items = notifikasi?.items ?? [];

    useEffect(() => {
        if (!terbuka) return;
        function klikLuar(event: MouseEvent) {
            if (!wadah.current?.contains(event.target as Node)) {
                setTerbuka(false);
            }
        }
        function esc(event: KeyboardEvent) {
            if (event.key === 'Escape') setTerbuka(false);
        }
        document.addEventListener('mousedown', klikLuar);
        document.addEventListener('keydown', esc);
        return () => {
            document.removeEventListener('mousedown', klikLuar);
            document.removeEventListener('keydown', esc);
        };
    }, [terbuka]);

    return (
        <div ref={wadah} className="relative">
            <button
                type="button"
                onClick={() => setTerbuka((v) => !v)}
                aria-label={
                    total > 0
                        ? `Notifikasi, ${total} perlu ditindaklanjuti`
                        : 'Notifikasi, tidak ada yang perlu ditindaklanjuti'
                }
                aria-expanded={terbuka}
                title="Notifikasi"
                className={cn(
                    'relative inline-flex min-h-11 min-w-11 items-center justify-center rounded-md border border-input bg-background text-foreground transition-colors hover:bg-accent hover:text-accent-foreground',
                    className,
                )}
            >
                <BellIcon className="size-5" aria-hidden="true" />
                {total > 0 && (
                    <span className="absolute -top-1.5 -right-1.5 inline-flex min-h-5 min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-[11px] font-bold text-destructive-foreground">
                        {total > 99 ? '99+' : total}
                    </span>
                )}
            </button>
            {terbuka && (
                <div className="absolute right-0 z-50 mt-2 w-80 max-w-[calc(100vw-2rem)] rounded-lg border border-border bg-card text-card-foreground shadow-lg">
                    <p className="border-b border-border px-4 py-3 text-sm font-semibold">
                        Notifikasi
                    </p>
                    {items.length === 0 ? (
                        <p className="px-4 py-4 text-sm text-muted-foreground">
                            Tidak ada notifikasi. Pengaduan baru, aset
                            terlambat kembali, dan update tersedia akan
                            tampil di sini.
                        </p>
                    ) : (
                        <ul className="divide-y divide-border">
                            {items.map((item) => (
                                <li key={item.jenis}>
                                    <Link
                                        href={item.href}
                                        onClick={() => setTerbuka(false)}
                                        className="block px-4 py-3 transition-colors hover:bg-accent hover:text-accent-foreground"
                                    >
                                        <span className="block text-sm font-medium">
                                            {item.judul}
                                        </span>
                                        <span className="mt-0.5 block text-sm text-muted-foreground">
                                            {item.keterangan}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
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
                    const aktif = itemAktif(item, url);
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
                                <BadgeMenu item={item} />
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}

/**
 * Navigasi bawah HP ala aplikasi: menu utama sesuai izin plus
 * Lainnya yang membuka lembar berisi menu sisanya, akun, dan Keluar.
 * Sidebar hanya tampil di layar lebar.
 */
function NavigasiBawah() {
    const { url, props } = usePage<PropsBersama>();
    const { auth, versi_app } = props;
    const menu = useMenu();
    const utama = menu.filter((item) => item.utama);
    const lainnya = menu.filter((item) => !item.utama);
    const lainnyaAktif = lainnya.some((item) => itemAktif(item, url));
    // Badge menu di lembar Lainnya (mis. pengaduan baru) ikut
    // terlihat di tombol Lainnya agar tidak terlewat di HP.
    const badgeLainnya = lainnya.reduce(
        (total, item) => total + (item.badge ?? 0),
        0,
    );
    const [lembarTerbuka, setLembarTerbuka] = useState(false);

    useEffect(() => {
        setLembarTerbuka(false);
    }, [url]);

    useEffect(() => {
        if (!lembarTerbuka) {
            return;
        }
        const onTombol = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setLembarTerbuka(false);
            }
        };
        document.addEventListener('keydown', onTombol);
        return () => document.removeEventListener('keydown', onTombol);
    }, [lembarTerbuka]);

    const kelasItem = (aktif: boolean) =>
        cn(
            'flex min-h-14 flex-1 flex-col items-center justify-center gap-0.5 rounded-xl px-1 py-1.5 text-[11px] leading-tight font-medium transition-colors',
            aktif
                ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                : 'text-sidebar-muted-foreground active:bg-sidebar-accent/60',
        );

    return (
        <div className="print:hidden lg:hidden">
            {lembarTerbuka && (
                <>
                    <button
                        type="button"
                        aria-label="Tutup menu lainnya"
                        onClick={() => setLembarTerbuka(false)}
                        className="fixed inset-0 z-40 bg-black/50"
                    />
                    <div
                        id="lembar-lainnya-panel"
                        role="dialog"
                        aria-label="Menu lainnya"
                        className="fixed inset-x-3 bottom-[calc(5.25rem+env(safe-area-inset-bottom))] z-50 max-h-[70dvh] overflow-y-auto rounded-2xl border border-sidebar-border bg-sidebar p-3 text-sidebar-foreground shadow-2xl"
                    >
                        <div className="flex items-center justify-between px-1 pb-2">
                            <p className="text-sm font-semibold">Menu lainnya</p>
                            <button
                                type="button"
                                onClick={() => setLembarTerbuka(false)}
                                aria-label="Tutup menu lainnya"
                                className="flex size-10 items-center justify-center rounded-md transition-colors hover:bg-sidebar-accent"
                            >
                                <XIcon className="size-5" aria-hidden="true" />
                            </button>
                        </div>
                        {lainnya.length > 0 ? (
                            <nav aria-label="Menu lainnya">
                                <ul className="grid grid-cols-2 gap-1.5">
                                    {lainnya.map((item) => {
                                        const aktif = itemAktif(item, url);
                                        const Ikon = item.ikon;
                                        return (
                                            <li key={item.href}>
                                                <Link
                                                    href={item.href}
                                                    onClick={() =>
                                                        setLembarTerbuka(false)
                                                    }
                                                    aria-current={
                                                        aktif
                                                            ? 'page'
                                                            : undefined
                                                    }
                                                    className={cn(
                                                        'flex min-h-12 items-center gap-2.5 rounded-xl px-3 text-sm font-medium transition-colors',
                                                        aktif
                                                            ? 'bg-sidebar-accent text-sidebar-accent-foreground'
                                                            : 'text-sidebar-muted-foreground hover:bg-sidebar-accent/60 hover:text-sidebar-foreground',
                                                    )}
                                                >
                                                    <Ikon
                                                        className={cn(
                                                            'size-5 shrink-0',
                                                            aktif &&
                                                                'text-sidebar-primary',
                                                        )}
                                                        aria-hidden="true"
                                                    />
                                                    {item.label}
                                                    <BadgeMenu item={item} />
                                                </Link>
                                            </li>
                                        );
                                    })}
                                </ul>
                            </nav>
                        ) : (
                            <p className="px-1 py-2 text-sm text-sidebar-muted-foreground">
                                Tidak ada menu tambahan untuk akun ini.
                            </p>
                        )}
                        <div className="mt-3 border-t border-sidebar-border px-1 pt-3">
                            <ProfilAkun />
                        </div>
                    </div>
                </>
            )}

            <nav
                aria-label="Menu utama"
                className="fixed inset-x-0 bottom-0 z-50 border-t border-sidebar-border bg-sidebar/95 pb-[env(safe-area-inset-bottom)] text-sidebar-foreground shadow-[0_-4px_24px_rgba(0,0,0,0.25)] backdrop-blur"
            >
                <ul className="mx-auto flex max-w-xl items-stretch gap-1 px-2 py-1.5">
                    {utama.map((item) => {
                        const aktif = itemAktif(item, url) && !lembarTerbuka;
                        const Ikon = item.ikon;
                        return (
                            <li key={item.href} className="flex flex-1">
                                <Link
                                    href={item.href}
                                    aria-current={aktif ? 'page' : undefined}
                                    className={kelasItem(aktif)}
                                >
                                    <Ikon
                                        className={cn(
                                            'size-5 shrink-0',
                                            aktif && 'text-sidebar-primary',
                                        )}
                                        aria-hidden="true"
                                    />
                                    {item.labelPendek ?? item.label}
                                </Link>
                            </li>
                        );
                    })}
                    <li className="flex flex-1">
                        <button
                            type="button"
                            onClick={() => setLembarTerbuka((v) => !v)}
                            aria-expanded={lembarTerbuka}
                            aria-controls="lembar-lainnya-panel"
                            aria-current={
                                lainnyaAktif && !lembarTerbuka
                                    ? 'page'
                                    : undefined
                            }
                            aria-label={
                                badgeLainnya > 0
                                    ? `Lainnya, ${badgeLainnya} pengaduan baru`
                                    : undefined
                            }
                            className={kelasItem(lainnyaAktif || lembarTerbuka)}
                        >
                            <span className="relative">
                                <EllipsisIcon
                                    className={cn(
                                        'size-5 shrink-0',
                                        (lainnyaAktif || lembarTerbuka) &&
                                            'text-sidebar-primary',
                                    )}
                                    aria-hidden="true"
                                />
                                {badgeLainnya > 0 && (
                                    <span
                                        aria-hidden="true"
                                        className="absolute -top-2 -right-4 inline-flex min-w-5 items-center justify-center rounded-full bg-sidebar-primary px-1 py-px text-[10px] leading-tight font-bold text-sidebar-primary-foreground tabular-nums"
                                    >
                                        {badgeLainnya > 99
                                            ? '99+'
                                            : badgeLainnya}
                                    </span>
                                )}
                            </span>
                            Lainnya
                        </button>
                    </li>
                </ul>
            </nav>
        </div>
    );
}

interface AdminLayoutProps {
    judul: string;
    children: ReactNode;
}

export default function AdminLayout({ judul, children }: AdminLayoutProps) {
    const { auth, versi_app } = usePage<PropsBersama>().props;

    return (
        <div className="min-h-screen bg-background text-foreground">
            <a
                href="#isi"
                className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-[60] focus:flex focus:min-h-11 focus:items-center focus:rounded-md focus:bg-primary focus:px-4 focus:text-primary-foreground"
            >
                Lewati ke isi
            </a>

            {/* Bilah atas HP ringkas: merek, judul halaman, tema.
                Navigasi pindah ke bar bawah ala aplikasi. */}
            <header className="sticky top-0 z-40 bg-sidebar text-sidebar-foreground print:hidden lg:hidden">
                <div className="flex min-h-14 items-center justify-between gap-2 px-4">
                    <Merek />
                    <p className="min-w-0 flex-1 truncate text-right text-sm font-medium text-sidebar-muted-foreground">
                        {judul}
                    </p>
                    <LoncengNotifikasi className="shrink-0 border-sidebar-border bg-transparent text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground" />
                    <TombolTema
                        className="shrink-0 border-sidebar-border bg-transparent px-2.5 text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                    />
                </div>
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
                <div className="border-t border-sidebar-border px-5 py-4">
                    <ProfilAkun />
                </div>
            </aside>

            <div className="lg:pl-64">
                <header className="sticky top-0 z-30 hidden min-h-16 items-center justify-between gap-4 border-b bg-background px-6 shadow-sm lg:flex">
                    <p className="text-base font-semibold">{judul}</p>
                    <div className="flex items-center gap-2">
                        <LoncengNotifikasi />
                        <TombolTema />
                    </div>
                </header>
                <main id="isi" className="mx-auto w-full max-w-[88rem] px-4 pt-6 pb-[calc(6.5rem+env(safe-area-inset-bottom))] sm:px-6 lg:px-8 lg:py-8 print:pb-6">
                    {children}
                </main>
            </div>

            <NavigasiBawah />

            <Toaster />
        </div>
    );
}
