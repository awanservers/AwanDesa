import { Link } from '@inertiajs/react';
import { BoxesIcon, MessageSquareWarningIcon } from 'lucide-react';

import { angka } from '@/components/grafik-statistik';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';

export interface RingkasanModul {
    pengaduan: { baru: number; diproses: number; selesai: number } | null;
    inventaris: {
        total_aset: number;
        total_unit: number;
        dipinjam: number;
        terlambat: number;
    } | null;
}

function Angka({
    label,
    nilai,
    sorot = false,
}: {
    label: string;
    nilai: number;
    sorot?: boolean;
}) {
    return (
        <div>
            <p
                className={
                    sorot && nilai > 0
                        ? 'text-3xl font-bold text-primary tabular-nums'
                        : 'text-3xl font-bold tabular-nums'
                }
            >
                {angka(nilai)}
            </p>
            <p className="mt-1 text-sm text-muted-foreground">{label}</p>
        </div>
    );
}

/**
 * Ringkasan modul di beranda sesuai izin: operator Pengaduan dan
 * Inventaris langsung melihat angka pekerjaannya dan jalan masuk
 * ke menunya. Modul tanpa izin tidak tampil sama sekali.
 */
export function RingkasanModulBeranda({
    modul,
}: {
    modul?: RingkasanModul | null;
}) {
    if (!modul || (!modul.pengaduan && !modul.inventaris)) {
        return null;
    }

    return (
        <div className="mt-6 grid items-start gap-6 lg:grid-cols-2">
            {modul.pengaduan && (
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <h2 className="flex items-center gap-2 text-lg font-semibold">
                                <MessageSquareWarningIcon
                                    aria-hidden="true"
                                    className="size-5 text-primary"
                                />
                                Pengaduan warga
                            </h2>
                        </CardTitle>
                        <CardDescription>
                            {modul.pengaduan.baru > 0
                                ? 'Ada pengaduan baru yang menunggu ditindaklanjuti.'
                                : 'Tidak ada pengaduan baru yang menunggu.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid grid-cols-3 gap-4">
                            <Angka
                                label="Baru"
                                nilai={modul.pengaduan.baru}
                                sorot
                            />
                            <Angka
                                label="Diproses"
                                nilai={modul.pengaduan.diproses}
                            />
                            <Angka
                                label="Selesai"
                                nilai={modul.pengaduan.selesai}
                            />
                        </div>
                        <Button asChild variant="outline" className="mt-5">
                            <Link href="/admin/pengaduan">
                                Buka Pengaduan
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            )}

            {modul.inventaris && (
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <h2 className="flex items-center gap-2 text-lg font-semibold">
                                <BoxesIcon
                                    aria-hidden="true"
                                    className="size-5 text-primary"
                                />
                                Inventaris aset
                            </h2>
                        </CardTitle>
                        <CardDescription>
                            {modul.inventaris.terlambat > 0
                                ? 'Ada aset yang terlambat kembali dari peminjaman.'
                                : 'Aset desa yang tercatat dan sedang dipinjam warga.'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                            <Angka
                                label="Aset tercatat"
                                nilai={modul.inventaris.total_aset}
                            />
                            <Angka
                                label="Total unit"
                                nilai={modul.inventaris.total_unit}
                            />
                            <Angka
                                label="Sedang dipinjam"
                                nilai={modul.inventaris.dipinjam}
                            />
                            <Angka
                                label="Terlambat kembali"
                                nilai={modul.inventaris.terlambat}
                                sorot
                            />
                        </div>
                        <Button asChild variant="outline" className="mt-5">
                            <Link href="/admin/inventaris">
                                Buka Inventaris
                            </Link>
                        </Button>
                    </CardContent>
                </Card>
            )}
        </div>
    );
}
