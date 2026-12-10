import { Badge } from '@/components/ui/badge';

/*
 * Badge status pengaduan, aturan warna sama di daftar dan detail:
 * Baru menonjol (primary) karena belum ditangani, Diproses netral,
 * Selesai sukses. Label selalu dari server, bukan ditebak di sini.
 */
export function BadgeStatusPengaduan({
    status,
    label,
}: {
    status: string;
    label: string;
}) {
    return (
        <Badge
            variant={
                status === 'selesai'
                    ? 'sukses'
                    : status === 'diproses'
                      ? 'secondary'
                      : 'default'
            }
        >
            {label}
        </Badge>
    );
}
