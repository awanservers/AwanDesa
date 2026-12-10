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
export function AksiCepatBeranda({ izin }: { izin: IzinBeranda }) {
    if (!izin.penduduk_tambah && !izin.surat_tambah) {
        return null;
    }

    return (
        <div className="mt-6 flex flex-wrap items-center gap-3">
            {izin.penduduk_tambah && (
                <Button asChild size="lg">
                    <Link href="/admin/penduduk/tambah">Tambah Penduduk</Link>
                </Button>
            )}
            {izin.surat_tambah && (
                <Button asChild size="lg" variant="outline">
                    <Link href="/admin/surat/buat">Buat Surat</Link>
                </Button>
            )}
        </div>
    );
}
