import { Link } from '@inertiajs/react';

import { cn } from '@/lib/utils';

const TAUTAN = [
    { label: 'Artikel', href: '/admin/konten/artikel' },
    { label: 'Kategori', href: '/admin/konten/kategori' },
    { label: 'Galeri', href: '/admin/konten/galeri' },
    { label: 'Agenda', href: '/admin/konten/agenda' },
    { label: 'Pengumuman', href: '/admin/konten/pengumuman' },
    { label: 'Sambutan & Sampul', href: '/admin/konten/sambutan' },
] as const;

export type BagianKonten = (typeof TAUTAN)[number]['href'];

/**
 * Navigasi antar-bagian menu Konten. Satu baris tautan di bawah
 * judul halaman; bagian aktif ditandai garis bawah aksen, bukan
 * tombol gradien, agar hierarki halaman tetap jelas.
 */
export function KontenNav({ aktif }: { aktif: BagianKonten }) {
    return (
        <nav
            aria-label="Bagian konten website publik"
            className="mt-5 flex flex-wrap gap-x-1 gap-y-1 border-b border-border"
        >
            {TAUTAN.map((tautan) => {
                const iniAktif = tautan.href === aktif;
                return (
                    <Link
                        key={tautan.href}
                        href={tautan.href}
                        aria-current={iniAktif ? 'page' : undefined}
                        className={cn(
                            'inline-flex min-h-11 items-center border-b-2 px-3 text-sm font-medium transition-colors',
                            iniAktif
                                ? 'border-primary text-foreground'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {tautan.label}
                    </Link>
                );
            })}
        </nav>
    );
}
