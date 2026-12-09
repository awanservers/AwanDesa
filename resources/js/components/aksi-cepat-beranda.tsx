import { Link } from '@inertiajs/react';

import { angka } from '@/components/grafik-statistik';
import { Button } from '@/components/ui/button';

export interface IzinBeranda {
    penduduk_tambah: boolean;
    surat_tambah: boolean;
    surat_lihat: boolean;
}

/*
 * Aksi cepat beranda: dua pekerjaan yang paling sering dibuka
 * operator, ditampilkan hanya bila izinnya ada. Kartu surat
 * terbit memakai angka nyata dari server (null bila tanpa izin
 * surat.lihat, kartunya tidak ditampilkan sama sekali).
 *
 * Tombol dan kartu surat terbit satu baris sama tinggi dan sama
 * lebar (flex-1), mengisi penuh lebar konten; di layar sempit
 * bertumpuk selebar layar. Jumlah petak mengikuti izin, jadi
 * lebarnya selalu proporsional tanpa ruang kosong di kanan.
 */
export function AksiCepatBeranda({
    izin,
    suratTerbit,
}: {
    izin: IzinBeranda;
    suratTerbit: number | null;
}) {
    const adaAksi = izin.penduduk_tambah || izin.surat_tambah;
    if (!adaAksi && suratTerbit === null) {
        return null;
    }

    return (
        <div className="mt-6 flex flex-wrap items-stretch gap-3">
            {izin.penduduk_tambah && (
                <Button
                    asChild
                    className="min-h-20 flex-1 basis-52 rounded-xl px-5 text-base"
                >
                    <Link href="/penduduk/tambah">Tambah Penduduk</Link>
                </Button>
            )}
            {izin.surat_tambah && (
                <Button
                    asChild
                    variant="outline"
                    className="min-h-20 flex-1 basis-52 rounded-xl px-5 text-base"
                >
                    <Link href="/surat/buat">Buat Surat</Link>
                </Button>
            )}
            {suratTerbit !== null && (
                <div className="flex min-h-20 flex-1 basis-52 items-center justify-between gap-4 rounded-xl border bg-card px-5 py-3 text-card-foreground">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Surat terbit
                        </p>
                        <p className="text-3xl leading-tight font-bold tabular-nums">
                            {angka(suratTerbit)}
                        </p>
                    </div>
                    {izin.surat_lihat && (
                        <Button
                            asChild
                            variant="link"
                            className="shrink-0 px-0 font-medium underline underline-offset-4"
                        >
                            <Link href="/surat">Lihat arsip surat</Link>
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
