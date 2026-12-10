import { usePage } from '@inertiajs/react';
import { MapPinOffIcon } from 'lucide-react';

import { HalamanKesalahan } from '@/components/halaman-kesalahan';
import type { PropsBersama } from '@/types';

/** 404: alamat atau data yang dituju tidak ada. */
export default function TidakDitemukan({
    sudah_login,
}: {
    sudah_login?: boolean;
}) {
    const { auth } = usePage<PropsBersama>().props;

    return (
        <HalamanKesalahan
            kode="404"
            judul="Halaman tidak ditemukan"
            keterangan="Alamat yang Anda tuju tidak ada atau datanya sudah tidak tersedia. Periksa kembali alamatnya, atau kembali lewat tombol di bawah."
            ikon={MapPinOffIcon}
            sudahLogin={sudah_login ?? auth?.user != null}
        />
    );
}
