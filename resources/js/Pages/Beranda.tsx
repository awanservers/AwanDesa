import { Head } from '@inertiajs/react';

import {
    AksiCepatBeranda,
    type IzinBeranda,
} from '@/components/aksi-cepat-beranda';
import AdminLayout from '@/layouts/AdminLayout';

interface BerandaProps {
    izin: IzinBeranda;
    surat_terbit: number | null;
}

export default function Beranda({ izin, surat_terbit }: BerandaProps) {
    const adaAksi =
        izin.penduduk_tambah || izin.surat_tambah || surat_terbit !== null;

    return (
        <AdminLayout judul="Beranda">
            <Head title="Beranda" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Beranda
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Selamat datang di AwanDesa, Sistem Informasi Desa untuk satu
                desa. Menu di bilah samping membuka data penduduk, keluarga,
                wilayah, dan layanan surat sesuai izin akun Anda.
            </p>

            <AksiCepatBeranda izin={izin} suratTerbit={surat_terbit} />

            {!adaAksi && (
                <p className="mt-6 max-w-2xl rounded-md border border-border bg-muted px-3 py-2 text-sm">
                    Akun Anda belum memiliki izin untuk menambah penduduk
                    atau membuat surat. Hubungi admin desa bila izin itu
                    seharusnya ada.
                </p>
            )}
        </AdminLayout>
    );
}
