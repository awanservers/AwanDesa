import { useEffect, useRef, useState } from 'react';

interface TurnstileApi {
    render: (
        wadah: HTMLElement,
        opsi: Record<string, unknown>,
    ) => string;
    remove: (id: string) => void;
}

declare global {
    interface Window {
        turnstile?: TurnstileApi;
    }
}

let janjiSkrip: Promise<void> | null = null;

/** Muat skrip resmi Turnstile sekali saja untuk semua widget. */
function muatSkrip(): Promise<void> {
    if (window.turnstile) {
        return Promise.resolve();
    }
    janjiSkrip ??= new Promise((selesai, gagal) => {
        const skrip = document.createElement('script');
        skrip.src =
            'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
        skrip.async = true;
        skrip.defer = true;
        skrip.onload = () => selesai();
        skrip.onerror = () => {
            janjiSkrip = null;
            gagal(new Error('Skrip Turnstile gagal dimuat'));
        };
        document.head.appendChild(skrip);
    });
    return janjiSkrip;
}

interface TurnstileProps {
    siteKey: string;
    /** Nama aksi untuk dashboard Cloudflare, mis. "login"/"pengaduan". */
    aksi?: string;
    onToken: (token: string) => void;
}

/**
 * Widget captcha Cloudflare Turnstile. Token dikirim ke form induk
 * lewat onToken; token kedaluwarsa/gagal mengosongkannya lagi agar
 * server tidak menerima token basi. Pasang ulang komponen (key baru)
 * untuk me-reset widget setelah kiriman ditolak, karena token
 * Turnstile sekali pakai.
 */
export default function Turnstile({ siteKey, aksi, onToken }: TurnstileProps) {
    const wadahRef = useRef<HTMLDivElement>(null);
    const onTokenRef = useRef(onToken);
    onTokenRef.current = onToken;
    const [gagalMuat, setGagalMuat] = useState(false);

    useEffect(() => {
        let dibatalkan = false;
        let idWidget: string | null = null;

        muatSkrip()
            .then(() => {
                if (dibatalkan || !wadahRef.current || !window.turnstile) {
                    return;
                }
                idWidget = window.turnstile.render(wadahRef.current, {
                    sitekey: siteKey,
                    action: aksi,
                    language: 'id',
                    theme: 'auto',
                    size: 'flexible',
                    callback: (token: string) => onTokenRef.current(token),
                    'expired-callback': () => onTokenRef.current(''),
                    'error-callback': () => onTokenRef.current(''),
                });
            })
            .catch(() => {
                if (!dibatalkan) {
                    setGagalMuat(true);
                }
            });

        return () => {
            dibatalkan = true;
            if (idWidget !== null) {
                window.turnstile?.remove(idWidget);
            }
        };
    }, [siteKey, aksi]);

    if (gagalMuat) {
        return (
            <p role="alert" className="text-sm text-destructive">
                Kotak captcha gagal dimuat. Periksa koneksi internet Anda,
                lalu muat ulang halaman ini.
            </p>
        );
    }

    return <div ref={wadahRef} className="min-h-[65px] w-full" />;
}
