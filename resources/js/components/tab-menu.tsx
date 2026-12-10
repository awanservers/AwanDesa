import { cn } from '@/lib/utils';

export interface ItemTabMenu {
    nilai: string;
    label: string;
    /** Angka kecil sesudah label, misalnya jumlah data. */
    jumlah?: number;
    /** Titik penanda: galat validasi atau draf belum disimpan. */
    penanda?: 'galat' | 'draf';
}

/**
 * Ganti tab aktif di URL query (?tab=...) tanpa memuat ulang, agar
 * tab bisa ditautkan dan tombol kembali tidak dipenuhi riwayat.
 * Tab bawaan tidak ditulis ke URL.
 */
export function tulisTabKeUrl(nilai: string, bawaan: string) {
    const url = new URL(window.location.href);
    if (nilai === bawaan) {
        url.searchParams.delete('tab');
    } else {
        url.searchParams.set('tab', nilai);
    }
    window.history.replaceState(null, '', url);
}

/**
 * Tab antar-bagian satu menu, pola yang sama dengan navigasi Konten
 * dan tab Backup/Restore: satu baris di bawah judul, bagian aktif
 * bergaris bawah aksen. Di HP barisnya digeser menyamping.
 */
export function TabMenu({
    label,
    items,
    aktif,
    onPilih,
}: {
    label: string;
    items: ItemTabMenu[];
    aktif: string;
    onPilih: (nilai: string) => void;
}) {
    return (
        <nav
            aria-label={label}
            className="mt-5 flex gap-x-1 overflow-x-auto border-b border-border"
        >
            {items.map((item) => {
                const iniAktif = item.nilai === aktif;
                return (
                    <button
                        key={item.nilai}
                        type="button"
                        aria-current={iniAktif ? 'page' : undefined}
                        onClick={() => onPilih(item.nilai)}
                        className={cn(
                            'inline-flex min-h-11 shrink-0 items-center gap-1.5 border-b-2 px-3 text-sm font-medium whitespace-nowrap transition-colors',
                            iniAktif
                                ? 'border-primary text-foreground'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {item.label}
                        {item.jumlah !== undefined && (
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {item.jumlah}
                            </span>
                        )}
                        {item.penanda && (
                            <span
                                role="img"
                                aria-label={
                                    item.penanda === 'galat'
                                        ? 'ada galat di tab ini'
                                        : 'ada draf belum disimpan di tab ini'
                                }
                                className={cn(
                                    'size-2 rounded-full',
                                    item.penanda === 'galat'
                                        ? 'bg-destructive'
                                        : 'bg-amber-500',
                                )}
                            />
                        )}
                    </button>
                );
            })}
        </nav>
    );
}
