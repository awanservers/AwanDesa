import { Link } from '@inertiajs/react';

import { Button } from '@/components/ui/button';

export interface IzinBeranda {
    penduduk_tambah: boolean;
    surat_tambah: boolean;
    surat_lihat: boolean;
}

/*
 * Aksi cepat beranda: dua pekerjaan yang paling sering dibuka
 * operator, ditampilkan hanya bila izinnya ada. Tombol berukuran
 * wajar mengikuti teksnya dalam satu baris ringkas. Arsip surat
 * diakses dari menu Layanan Surat, bukan kartu angka di beranda.
 */
export function AksiCepatBeranda({
    izin,
    ringkas = false,
}: {
    izin: IzinBeranda;
    ringkas?: boolean;
}) {
    if (!izin.penduduk_tambah && !izin.surat_tambah) {
        return null;
    }

    return (
        <div
            className={
                ringkas
                    ? 'flex flex-wrap items-center gap-2'
                    : 'mt-6 flex flex-wrap items-center gap-3'
            }
        >
            {izin.penduduk_tambah && (
                <Button asChild size={ringkas ? 'sm' : 'lg'}>
                    <Link href="/admin/penduduk/tambah">Tambah Penduduk</Link>
                </Button>
            )}
            {izin.surat_tambah && (
                <Button asChild size={ringkas ? 'sm' : 'lg'} variant="outline">
                    <Link href="/admin/surat/buat">Buat Surat</Link>
                </Button>
            )}
        </div>
    );
}
