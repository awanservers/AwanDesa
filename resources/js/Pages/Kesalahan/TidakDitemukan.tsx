import { Head, Link, usePage } from '@inertiajs/react';
import { HouseIcon } from 'lucide-react';

import { buttonVariants } from '@/components/ui/button';
import AuthLayout from '@/layouts/AuthLayout';
import type { PropsBersama } from '@/types';

/**
 * Halaman 404 bermerek AwanDesa. Memakai AuthLayout agar merek, tema
 * terang/gelap, dan toggle tema sama dengan halaman tamu lain; jalan
 * pulang ke beranda panel bila sudah login, ke beranda publik bila
 * belum (akar kini halaman publik, panel di /admin).
 */
export default function TidakDitemukan({
    sudah_login,
}: {
    sudah_login?: boolean;
}) {
    const { auth } = usePage<PropsBersama>().props;
    const sudahLogin = sudah_login ?? auth?.user != null;

    return (
        <AuthLayout
            judul="Halaman tidak ditemukan"
            keterangan="Alamat yang Anda tuju tidak ada atau datanya sudah tidak tersedia. Periksa kembali alamatnya, atau kembali lewat tombol di bawah."
        >
            <Head title="Halaman tidak ditemukan" />
            <p
                aria-hidden="true"
                className="text-5xl font-extrabold tracking-tight text-primary"
            >
                404
            </p>
            <div className="mt-6">
                {sudahLogin ? (
                    <Link href="/admin" className={buttonVariants()}>
                        <HouseIcon aria-hidden="true" />
                        Kembali ke Beranda Panel
                    </Link>
                ) : (
                    <Link href="/" className={buttonVariants()}>
                        <HouseIcon aria-hidden="true" />
                        Kembali ke Beranda
                    </Link>
                )}
            </div>
        </AuthLayout>
    );
}
