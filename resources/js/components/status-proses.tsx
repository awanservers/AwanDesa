import { LoaderCircleIcon } from 'lucide-react';

interface StatusProsesProps {
    /** Teks tahap yang sedang berjalan, mis. "Mengunggah paket… 40%". */
    tahap: string;
    /** Persen unggahan 0–100; null saat server yang bekerja (tak terukur). */
    persen: number | null;
    className?: string;
}

/**
 * Indikator proses berjalan untuk unggahan besar (update/restore):
 * spinner + teks tahap + bilah kemajuan. Saat persen belum/tidak
 * diketahui bilahnya berdenyut tanpa angka, bukan berhenti di 0%.
 */
export function StatusProses({ tahap, persen, className }: StatusProsesProps) {
    return (
        <div
            role="status"
            aria-live="polite"
            className={`rounded-md border border-border bg-muted px-3 py-3 text-sm ${className ?? ''}`}
        >
            <p className="flex items-center gap-2 font-medium">
                <LoaderCircleIcon
                    aria-hidden
                    className="size-4 shrink-0 animate-spin"
                />
                {tahap}
            </p>
            <div
                className="mt-2 h-2 overflow-hidden rounded bg-background"
                role="progressbar"
                aria-label={tahap}
                aria-valuemin={0}
                aria-valuemax={100}
                {...(persen !== null ? { 'aria-valuenow': persen } : {})}
            >
                <div
                    className={
                        persen !== null
                            ? 'h-full bg-primary transition-[width]'
                            : 'h-full w-full animate-pulse bg-primary'
                    }
                    style={
                        persen !== null ? { width: `${persen}%` } : undefined
                    }
                />
            </div>
            <p className="mt-2 text-muted-foreground">
                Jangan tutup atau muat ulang halaman ini sampai proses
                selesai.
            </p>
        </div>
    );
}
