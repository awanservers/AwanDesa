import { Head } from '@inertiajs/react';

import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AdminLayout from '@/layouts/AdminLayout';

export default function Beranda() {
    return (
        <AdminLayout judul="Beranda">
            <Head title="Beranda" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Beranda
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Selamat datang di AwanDesa, Sistem Informasi Desa untuk satu
                desa. Fondasi tampilan dan tema aplikasi sudah siap; menu
                layanan dan data desa akan muncul di bilah samping seiring
                fiturnya selesai dibangun.
            </p>

            <Card className="mt-6 max-w-2xl">
                <CardHeader>
                    <CardTitle>
                        <h2 className="text-lg font-semibold">
                            Yang sudah bisa dipakai
                        </h2>
                    </CardTitle>
                    <CardDescription>
                        Pengaturan tampilan pada tahap pembangunan ini.
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <p className="leading-relaxed text-muted-foreground">
                        Tombol tema di bagian atas mengganti tampilan terang
                        dan gelap. Pilihan tema tersimpan di peramban ini,
                        dan untuk pengguna yang masuk, pilihan yang sama
                        tersimpan di akunnya.
                    </p>
                </CardContent>
            </Card>
        </AdminLayout>
    );
}
