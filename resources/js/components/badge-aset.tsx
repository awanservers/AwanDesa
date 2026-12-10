import { Badge } from '@/components/ui/badge';

/*
 * Badge kondisi dan status aset inventaris, aturan warna sama di
 * daftar dan detail: Baik/Aktif sukses, Rusak ringan netral,
 * Rusak berat dan Dihapuskan menonjol destructive. Label selalu
 * dari server, bukan ditebak di sini. Lebar minimum sama untuk
 * kedua badge agar kolom kondisi/status di daftar terlihat
 * sejajar rapi, teksnya di tengah.
 */
const KELAS_BADGE_ASET = 'min-w-[76px] px-1.5 sm:min-w-[92px] sm:px-2.5 justify-center text-center';

export function BadgeKondisiAset({
    kondisi,
    label,
}: {
    kondisi: string;
    label: string;
}) {
    return (
        <Badge
            className={KELAS_BADGE_ASET}
            variant={
                kondisi === 'baik'
                    ? 'sukses'
                    : kondisi === 'rusak_berat'
                      ? 'destructive'
                      : 'secondary'
            }
        >
            {label}
        </Badge>
    );
}

export function BadgeStatusAset({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return (
        <Badge
            className={KELAS_BADGE_ASET}
            variant={
                status === 'aktif'
                    ? 'sukses'
                    : status === 'dipinjam'
                      ? 'default'
                      : 'destructive'
            }
        >
            {label}
        </Badge>
    );
}

/** Badge peminjaman terlambat melewati rencana kembali. */
export function BadgeTerlambat() {
    return (
        <Badge className={KELAS_BADGE_ASET} variant="destructive">
            Terlambat
        </Badge>
    );
}
