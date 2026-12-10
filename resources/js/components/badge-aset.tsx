import { Badge } from '@/components/ui/badge';

/*
 * Badge kondisi dan status aset inventaris, aturan warna sama di
 * daftar dan detail: Baik/Aktif sukses, Rusak ringan netral,
 * Rusak berat dan Dihapuskan menonjol destructive. Label selalu
 * dari server, bukan ditebak di sini.
 */
export function BadgeKondisiAset({
    kondisi,
    label,
}: {
    kondisi: string;
    label: string;
}) {
    return (
        <Badge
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
        <Badge variant={status === 'aktif' ? 'sukses' : 'destructive'}>
            {label}
        </Badge>
    );
}
