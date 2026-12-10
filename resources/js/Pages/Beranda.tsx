import { Head } from '@inertiajs/react';

import {
    AksiCepatBeranda,
    type IzinBeranda,
} from '@/components/aksi-cepat-beranda';
import {
    RingkasanModulBeranda,
    type RingkasanModul,
} from '@/components/ringkasan-modul-beranda';
import AdminLayout from '@/layouts/AdminLayout';

interface BerandaProps {
    izin: IzinBeranda & {
        pengaduan_lihat?: boolean;
        inventaris_lihat?: boolean;
    };
    modul?: RingkasanModul | null;
}

export default function Beranda({ izin, modul }: BerandaProps) {
    const adaAksi = izin.penduduk_tambah || izin.surat_tambah;
    const adaModul = Boolean(modul?.pengaduan || modul?.inventaris);

    return (
        <AdminLayout judul="Beranda">
            <Head title="Beranda" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Beranda
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Selamat datang di AwanDesa, Sistem Informasi Desa untuk satu
                desa. Pekerjaan sesuai izin akun Anda diringkas di bawah;
                menu lengkap ada di bilah samping.
            </p>

            <AksiCepatBeranda izin={izin} />

            <RingkasanModulBeranda modul={modul} />

            {!adaAksi && !adaModul && (
                <p className="mt-6 max-w-2xl rounded-md border border-border bg-muted px-3 py-2 text-sm">
                    Akun Anda belum memiliki izin membuka modul apa pun.
                    Hubungi admin desa bila izin itu seharusnya ada.
                </p>
            )}
        </AdminLayout>
    );
}
