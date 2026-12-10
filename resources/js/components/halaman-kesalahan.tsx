import { Head, Link, router } from '@inertiajs/react';
import {
    HouseIcon,
    LogOutIcon,
    MoonIcon,
    SunIcon,
    type LucideIcon,
} from 'lucide-react';

import { Button, buttonVariants } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Toaster } from '@/components/ui/toast';
import { bersihkanSemuaDraf } from '@/lib/draf';
import { useTheme } from '@/lib/theme';

interface HalamanKesalahanProps {
    kode: string;
    judul: string;
    keterangan: string;
    ikon: LucideIcon;
    sudahLogin: boolean;
}

/**
 * Halaman kesalahan panel (403/404) modern bermerek AwanDesa:
 * ikon dalam lingkaran aksen, judul bahasa manusia, kode kecil
 * saja, dan jalan keluar yang jelas. Bila sudah login ada tombol
 * kembali ke Beranda panel dan Keluar; tamu kembali ke beranda
 * publik. Tema terang/gelap mengikuti pilihan pengguna.
 */
export function HalamanKesalahan({
    kode,
    judul,
    keterangan,
    ikon: Ikon,
    sudahLogin,
}: HalamanKesalahanProps) {
    const { tema, toggleTema } = useTheme();
    const gelap = tema === 'dark';

    return (
        <div className="flex min-h-screen flex-col bg-background text-foreground">
            <Head title={judul} />
            <header className="flex min-h-16 items-center justify-between px-4 sm:px-6">
                <p className="text-xl font-extrabold tracking-tight">
                    Awan<span className="text-primary">Desa</span>
                </p>
                <Button
                    type="button"
                    variant="outline"
                    onClick={toggleTema}
                    aria-label={
                        gelap ? 'Ganti ke tema terang' : 'Ganti ke tema gelap'
                    }
                    title={gelap ? 'Tema terang' : 'Tema gelap'}
                    size="icon"
                >
                    {gelap ? (
                        <SunIcon aria-hidden="true" />
                    ) : (
                        <MoonIcon aria-hidden="true" />
                    )}
                </Button>
            </header>

            <main className="flex flex-1 items-start justify-center px-4 py-10 sm:items-center">
                <Card className="w-full max-w-md">
                    <CardContent className="flex flex-col items-center px-6 py-8 text-center">
                        <span
                            aria-hidden="true"
                            className="inline-flex size-16 items-center justify-center rounded-full bg-primary/10 text-primary ring-1 ring-primary/20"
                        >
                            <Ikon className="size-8" />
                        </span>
                        <p className="mt-5 text-xs font-semibold tracking-widest text-muted-foreground uppercase">
                            Kesalahan {kode}
                        </p>
                        <h1 className="mt-2 text-2xl font-bold tracking-tight">
                            {judul}
                        </h1>
                        <p className="mt-2 leading-relaxed text-muted-foreground">
                            {keterangan}
                        </p>
                        <div className="mt-7 flex flex-wrap justify-center gap-3">
                            {sudahLogin ? (
                                <>
                                    <Link
                                        href="/admin"
                                        className={buttonVariants()}
                                    >
                                        <HouseIcon aria-hidden="true" />
                                        Kembali ke Beranda
                                    </Link>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => {
                                            bersihkanSemuaDraf();
                                            router.post('/admin/logout');
                                        }}
                                    >
                                        <LogOutIcon aria-hidden="true" />
                                        Keluar
                                    </Button>
                                </>
                            ) : (
                                <Link href="/" className={buttonVariants()}>
                                    <HouseIcon aria-hidden="true" />
                                    Kembali ke Beranda
                                </Link>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </main>

            <Toaster />
        </div>
    );
}
