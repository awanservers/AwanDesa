import { Head } from '@inertiajs/react';

import {
    AksiCepatBeranda,
    type IzinBeranda,
} from '@/components/aksi-cepat-beranda';
import { JamBeranda } from '@/components/jam-beranda';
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
    waktu_server?: string;
}

export default function Beranda({ izin, modul, waktu_server }: BerandaProps) {
    const adaAksi = izin.penduduk_tambah || izin.surat_tambah;
    const adaModul = Boolean(
        modul && Object.values(modul).some((nilai) => nilai !== null),
    );

    return (
        <AdminLayout judul="Beranda">
            <Head title="Beranda" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Beranda
            </h1>
            <JamBeranda waktuServer={waktu_server} />
            <p className="mt-1 text-sm text-muted-foreground">
                Selamat datang. Ringkasan pekerjaan Anda ada di bawah.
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
