import { InboxIcon, LoaderCircleIcon, TriangleAlertIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

export type KeadaanData = 'kosong' | 'memuat' | 'galat';

interface DataStateProps {
    keadaan: KeadaanData;
    judul?: string;
    keterangan?: string;
    /** Aksi nyata untuk keadaan kosong, misalnya tombol tambah data. */
    aksi?: ReactNode;
    /** Bila diisi, keadaan galat menampilkan tombol "Coba lagi". */
    onCobaLagi?: () => void;
    className?: string;
}

const bawaan: Record<
    KeadaanData,
    { judul: string; keterangan: string }
> = {
    kosong: {
        judul: 'Belum ada data',
        keterangan: 'Data yang ditambahkan akan tampil di sini.',
    },
    memuat: {
        judul: 'Memuat data',
        keterangan: 'Mohon tunggu sebentar.',
    },
    galat: {
        judul: 'Data gagal dimuat',
        keterangan: 'Terjadi gangguan saat mengambil data. Silakan coba lagi.',
    },
};

/*
 * Keadaan kosong, memuat, dan galat untuk layar data. Setiap layar yang
 * menampilkan data memakai komponen ini agar tiga keadaan itu tidak
 * pernah terlewat.
 */
function DataState({
    keadaan,
    judul,
    keterangan,
    aksi,
    onCobaLagi,
    className,
}: DataStateProps) {
    const teks = bawaan[keadaan];

    return (
        <div
            data-slot="data-state"
            data-keadaan={keadaan}
            role={keadaan === 'galat' ? 'alert' : 'status'}
            aria-busy={keadaan === 'memuat'}
            className={cn(
                'flex flex-col items-center justify-center gap-2 px-6 py-12 text-center',
                className,
            )}
        >
            {keadaan === 'kosong' && (
                <InboxIcon
                    className="size-10 text-muted-foreground"
                    aria-hidden="true"
                />
            )}
            {keadaan === 'memuat' && (
                <LoaderCircleIcon
                    className="size-10 animate-spin text-primary"
                    aria-hidden="true"
                />
            )}
            {keadaan === 'galat' && (
                <TriangleAlertIcon
                    className="size-10 text-destructive"
                    aria-hidden="true"
                />
            )}
            <p className="text-base font-semibold">{judul ?? teks.judul}</p>
            <p className="max-w-md text-sm text-muted-foreground">
                {keterangan ?? teks.keterangan}
            </p>
            {keadaan === 'galat' && onCobaLagi && (
                <Button
                    type="button"
                    variant="outline"
                    onClick={onCobaLagi}
                    className="mt-2"
                >
                    Coba lagi
                </Button>
            )}
            {keadaan === 'kosong' && aksi}
        </div>
    );
}

export { DataState };
