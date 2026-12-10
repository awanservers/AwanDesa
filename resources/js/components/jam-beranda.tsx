import { useEffect, useState } from 'react';

/*
 * Tanggal dan jam berjalan Beranda dalam Asia/Jakarta, apa pun
 * zona waktu perangkat operator. Waktu awal dari server agar
 * tampilan pertama langsung benar, lalu diperbarui tiap detik.
 */
export function JamBeranda({ waktuServer }: { waktuServer?: string }) {
    const [sekarang, setSekarang] = useState(() =>
        waktuServer ? new Date(waktuServer) : new Date(),
    );

    useEffect(() => {
        const awal = waktuServer
            ? new Date(waktuServer).getTime()
            : Date.now();
        const mulai = Date.now();
        const penanda = window.setInterval(() => {
            setSekarang(new Date(awal + (Date.now() - mulai)));
        }, 1000);

        return () => window.clearInterval(penanda);
    }, [waktuServer]);

    const tanggal = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(sekarang);
    const jam = new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    })
        .format(sekarang)
        .replaceAll(':', '.');

    return (
        <p className="mt-1 text-sm text-muted-foreground tabular-nums">
            {tanggal} · {jam} WIB
        </p>
    );
}
