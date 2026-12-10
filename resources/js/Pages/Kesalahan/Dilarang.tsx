import { usePage } from '@inertiajs/react';
import { ShieldAlertIcon } from 'lucide-react';

import { HalamanKesalahan } from '@/components/halaman-kesalahan';
import type { PropsBersama } from '@/types';

/** 403: akun tidak punya izin membuka halaman ini. */
export default function Dilarang({
    sudah_login,
}: {
    sudah_login?: boolean;
}) {
    const { auth } = usePage<PropsBersama>().props;

    return (
        <HalamanKesalahan
            kode="403"
            judul="Tidak punya izin"
            keterangan="Akun Anda tidak memiliki izin membuka halaman ini. Bila menurut Anda izin itu seharusnya ada, hubungi admin desa."
            ikon={ShieldAlertIcon}
            sudahLogin={sudah_login ?? auth?.user != null}
        />
    );
}
