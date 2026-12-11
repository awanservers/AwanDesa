import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useSyncExternalStore } from 'react';
import { toast } from 'sonner';

import type { PropsBersama, Tema } from '@/types';

export type { Tema };

const KUNCI_PENYIMPANAN = 'awandesa-tema';

/*
 * Satu sumber kebenaran tema untuk seluruh aplikasi. Nilai awal dibaca
 * dari kelas html yang sudah ditetapkan skrip inline di app.blade.php
 * (preferensi akun bila login, lalu localStorage, lalu light), sehingga
 * tidak ada kedipan tema salah saat halaman dimuat.
 */
let temaSaatIni: Tema = 'light';
let sudahDiinisialisasi = false;
const pendengar = new Set<() => void>();

function temaDariDokumen(): Tema {
    if (typeof document === 'undefined') {
        return 'light';
    }
    return document.documentElement.classList.contains('dark')
        ? 'dark'
        : 'light';
}

function terapkanKeDokumen(tema: Tema): void {
    if (typeof document === 'undefined') {
        return;
    }
    document.documentElement.classList.toggle('dark', tema === 'dark');
    document.documentElement.style.colorScheme = tema;
}

function simpanKePenyimpanan(tema: Tema): void {
    try {
        window.localStorage.setItem(KUNCI_PENYIMPANAN, tema);
    } catch {
        // Penyimpanan browser bisa tidak tersedia (mode privat); tema
        // tetap berlaku selama sesi ini dan tersimpan di akun bila login.
    }
}

function aturTema(tema: Tema): void {
    temaSaatIni = tema;
    terapkanKeDokumen(tema);
    simpanKePenyimpanan(tema);
    pendengar.forEach((fn) => fn());
}

function berlangganan(fn: () => void): () => void {
    pendengar.add(fn);
    return () => {
        pendengar.delete(fn);
    };
}

function ambilSnapshot(): Tema {
    if (!sudahDiinisialisasi) {
        temaSaatIni = temaDariDokumen();
        sudahDiinisialisasi = true;
    }
    return temaSaatIni;
}

export interface HasilUseTheme {
    tema: Tema;
    /** Ganti tema: langsung diterapkan, disimpan ke browser, dan ke akun bila login. */
    setTema: (tema: Tema) => void;
    toggleTema: () => void;
}

export function useTheme(): HasilUseTheme {
    const { auth } = usePage<PropsBersama>().props;
    const temaAkun = auth?.user?.tema ?? null;
    const tema = useSyncExternalStore(
        berlangganan,
        ambilSnapshot,
        (): Tema => 'light',
    );

    /*
     * Preferensi akun menang atas localStorage: bila pengguna login dan
     * tema akunnya berbeda dari yang tampil (misalnya baru login di
     * perangkat lain), samakan tampilan dengan akunnya.
     */
    useEffect(() => {
        if (temaAkun !== null && temaAkun !== ambilSnapshot()) {
            aturTema(temaAkun);
        }
    }, [temaAkun]);

    const setTema = useCallback(
        (temaBaru: Tema) => {
            const temaSebelumnya = ambilSnapshot();
            aturTema(temaBaru);
            if (auth?.user) {
                router.patch(
                    '/admin/pengaturan/tema',
                    { tema: temaBaru },
                    {
                        preserveScroll: true,
                        preserveState: true,
                        onError: () => {
                            aturTema(temaSebelumnya);
                            toast.error('Tema gagal disimpan', {
                                description:
                                    'Pilihan tema dikembalikan seperti semula. Silakan coba lagi.',
                            });
                        },
                    },
                );
            }
        },
        [auth?.user],
    );

    const toggleTema = useCallback(() => {
        setTema(ambilSnapshot() === 'dark' ? 'light' : 'dark');
    }, [setTema]);

    return { tema, setTema, toggleTema };
}
