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
            {adaAksi && (
                <div className="flex flex-wrap items-center gap-2">
                    {izin.penduduk_tambah && (
                        <Button asChild className="min-h-11">
                            <Link href="/penduduk/tambah">
                                Tambah Penduduk
                            </Link>
                        </Button>
                    )}
                    {izin.surat_tambah && (
                        <Button asChild variant="outline" className="min-h-11">
                            <Link href="/surat/buat">Buat Surat</Link>
                        </Button>
                    )}
                </div>
            )}
            {suratTerbit !== null && (
                <div className="flex items-center gap-4 rounded-xl border bg-card px-5 py-3 text-card-foreground">
                    <div>
                        <p className="text-sm text-muted-foreground">
                            Surat terbit
                        </p>
                        <p className="text-2xl leading-tight font-bold tabular-nums">
                            {angka(suratTerbit)}
                        </p>
                    </div>
                    {izin.surat_lihat && (
                        <Button asChild variant="link" className="min-h-11 px-0">
                            <Link href="/surat">Lihat arsip surat</Link>
                        </Button>
                    )}
                </div>
            )}
        </div>
    );
}
