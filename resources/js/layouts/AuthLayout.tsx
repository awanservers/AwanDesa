import { MoonIcon, SunIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Toaster } from '@/components/ui/toast';
import { useTheme } from '@/lib/theme';

interface AuthLayoutProps {
    judul: string;
    keterangan: string;
    children: ReactNode;
}

/**
 * Kerangka halaman tamu (login, pemulihan admin). Toaster dipasang di
 * sini karena AdminLayout hanya dipakai halaman setelah login.
 */
export default function AuthLayout({
    judul,
    keterangan,
    children,
}: AuthLayoutProps) {
    const { tema, toggleTema } = useTheme();
    const gelap = tema === 'dark';

    return (
        <div className="flex min-h-screen flex-col bg-background text-foreground">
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
                    <CardHeader>
                        <CardTitle>
                            <h1 className="text-xl font-bold">{judul}</h1>
                        </CardTitle>
                        <CardDescription>{keterangan}</CardDescription>
                    </CardHeader>
                    <CardContent>{children}</CardContent>
                </Card>
            </main>

            <Toaster />
        </div>
    );
}
