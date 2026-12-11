import { Link } from '@inertiajs/react';
import {
    BoxesIcon,
    FileTextIcon,
    LandmarkIcon,
    MapPinIcon,
    MessageSquareWarningIcon,
    NewspaperIcon,
    UserRoundIcon,
    UsersRoundIcon,
    type LucideIcon,
} from 'lucide-react';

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
    penduduk: { aktif: number; laki_laki: number; perempuan: number } | null;
    keluarga: { total: number; tanpa_kepala: number } | null;
    perangkat: { aktif: number; masa_lewat: number; total: number } | null;
    surat: {
        terbit_bulan_ini: number;
        total_terbit: number;
        dibatalkan: number;
    } | null;
    konten: {
        artikel_terbit: number;
        artikel_draf: number;
        agenda_mendatang: number;
        pengumuman_aktif: number;
    } | null;
    wilayah: { dusun: number; rw: number; rt: number } | null;
    pengaduan: { baru: number; diproses: number; selesai: number } | null;
    inventaris: {
        total_aset: number;
        total_unit: number;
        dipinjam: number;
        terlambat: number;
    } | null;
}

interface KartuModul {
    kunci: keyof RingkasanModul;
    judul: string;
    keterangan: string;
    href: string;
    labelTombol: string;
    ikon: LucideIcon;
    angka: { label: string; nilai: number; sorot?: boolean }[];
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
        <div className="min-w-0">
            <p
                className={
                    sorot && nilai > 0
                        ? 'text-2xl font-bold text-primary tabular-nums'
                        : 'text-2xl font-bold tabular-nums'
                }
            >
                {angka(nilai)}
            </p>
            <p className="mt-0.5 text-xs leading-snug text-muted-foreground">
                {label}
            </p>
        </div>
    );
}

/*
 * Statistik ringkas tiap modul di Beranda sesuai izin: operator
 * langsung melihat angka pekerjaannya dan jalan masuk ke
 * menunya. Modul tanpa izin tidak tampil sama sekali. Dashboard
 * statistik menyembunyikan penduduk/keluarga/wilayah karena
 * sudah jadi kartu ringkasan di atasnya.
 */
export function RingkasanModulBeranda({
    modul,
    sembunyikan = [],
}: {
    modul?: RingkasanModul | null;
    sembunyikan?: (keyof RingkasanModul)[];
}) {
    if (!modul) {
        return null;
    }

    const kartu: KartuModul[] = [];
    if (modul.penduduk) {
        kartu.push({
            kunci: 'penduduk',
            judul: 'Penduduk',
            keterangan: 'Penduduk aktif yang tercatat.',
            href: '/admin/penduduk',
            labelTombol: 'Buka Penduduk',
            ikon: UserRoundIcon,
            angka: [
                { label: 'Aktif', nilai: modul.penduduk.aktif },
                { label: 'Laki-laki', nilai: modul.penduduk.laki_laki },
                { label: 'Perempuan', nilai: modul.penduduk.perempuan },
            ],
        });
    }
    if (modul.keluarga) {
        kartu.push({
            kunci: 'keluarga',
            judul: 'Keluarga',
            keterangan:
                modul.keluarga.tanpa_kepala > 0
                    ? 'Ada keluarga yang belum berkepala keluarga.'
                    : 'Semua keluarga berkepala keluarga.',
            href: '/admin/keluarga',
            labelTombol: 'Buka Keluarga',
            ikon: UsersRoundIcon,
            angka: [
                { label: 'Keluarga', nilai: modul.keluarga.total },
                {
                    label: 'Tanpa kepala',
                    nilai: modul.keluarga.tanpa_kepala,
                    sorot: true,
                },
            ],
        });
    }
    if (modul.perangkat) {
        kartu.push({
            kunci: 'perangkat',
            judul: 'Perangkat Desa',
            keterangan:
                modul.perangkat.masa_lewat > 0
                    ? 'Ada perangkat yang masa jabatannya sudah lewat dan perlu diperpanjang atau dinonaktifkan.'
                    : 'Aktif dihitung dari yang masa jabatannya belum lewat.',
            href: '/admin/perangkat',
            labelTombol: 'Buka Perangkat',
            ikon: LandmarkIcon,
            angka: [
                { label: 'Masih menjabat', nilai: modul.perangkat.aktif },
                {
                    label: 'Masa jabatan lewat',
                    nilai: modul.perangkat.masa_lewat,
                    sorot: true,
                },
                { label: 'Total tercatat', nilai: modul.perangkat.total },
            ],
        });
    }
    if (modul.surat) {
        kartu.push({
            kunci: 'surat',
            judul: 'Layanan Surat',
            keterangan: 'Surat yang diterbitkan bulan ini dan arsipnya.',
            href: '/admin/surat',
            labelTombol: 'Buka Surat',
            ikon: FileTextIcon,
            angka: [
                { label: 'Terbit bulan ini', nilai: modul.surat.terbit_bulan_ini },
                { label: 'Total terbit', nilai: modul.surat.total_terbit },
                { label: 'Dibatalkan', nilai: modul.surat.dibatalkan },
            ],
        });
    }
    if (modul.konten) {
        kartu.push({
            kunci: 'konten',
            judul: 'Konten Website',
            keterangan: 'Artikel, agenda, dan pengumuman publik.',
            href: '/admin/konten/artikel',
            labelTombol: 'Buka Konten',
            ikon: NewspaperIcon,
            angka: [
                { label: 'Artikel terbit', nilai: modul.konten.artikel_terbit },
                { label: 'Draf', nilai: modul.konten.artikel_draf },
                { label: 'Agenda mendatang', nilai: modul.konten.agenda_mendatang },
                { label: 'Pengumuman aktif', nilai: modul.konten.pengumuman_aktif },
            ],
        });
    }
    if (modul.wilayah) {
        kartu.push({
            kunci: 'wilayah',
            judul: 'Wilayah',
            keterangan: 'Dusun, RW, dan RT yang tercatat.',
            href: '/admin/wilayah',
            labelTombol: 'Buka Wilayah',
            ikon: MapPinIcon,
            angka: [
                { label: 'Dusun', nilai: modul.wilayah.dusun },
                { label: 'RW', nilai: modul.wilayah.rw },
                { label: 'RT', nilai: modul.wilayah.rt },
            ],
        });
    }
    if (modul.pengaduan) {
        kartu.push({
            kunci: 'pengaduan',
            judul: 'Pengaduan warga',
            keterangan:
                modul.pengaduan.baru > 0
                    ? 'Ada pengaduan baru yang menunggu ditindaklanjuti.'
                    : 'Tidak ada pengaduan baru yang menunggu.',
            href: '/admin/pengaduan',
            labelTombol: 'Buka Pengaduan',
            ikon: MessageSquareWarningIcon,
            angka: [
                { label: 'Baru', nilai: modul.pengaduan.baru, sorot: true },
                { label: 'Diproses', nilai: modul.pengaduan.diproses },
                { label: 'Selesai', nilai: modul.pengaduan.selesai },
            ],
        });
    }
    if (modul.inventaris) {
        kartu.push({
            kunci: 'inventaris',
            judul: 'Inventaris aset',
            keterangan:
                modul.inventaris.terlambat > 0
                    ? 'Ada aset yang terlambat kembali dari peminjaman.'
                    : 'Aset desa yang tercatat dan sedang dipinjam warga.',
            href: '/admin/inventaris',
            labelTombol: 'Buka Inventaris',
            ikon: BoxesIcon,
            angka: [
                { label: 'Aset tercatat', nilai: modul.inventaris.total_aset },
                { label: 'Total unit', nilai: modul.inventaris.total_unit },
                { label: 'Sedang dipinjam', nilai: modul.inventaris.dipinjam },
                {
                    label: 'Terlambat kembali',
                    nilai: modul.inventaris.terlambat,
                    sorot: true,
                },
            ],
        });
    }

    const tampil = kartu.filter((satu) => !sembunyikan.includes(satu.kunci));
    if (tampil.length === 0) {
        return null;
    }

    return (
        <div className="mt-6 grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-3">
            {tampil.map((satu) => (
                <Card key={satu.kunci} className="flex flex-col">
                    <CardHeader className="pb-2">
                        <CardTitle>
                            <h2 className="flex items-center gap-2 text-base font-semibold">
                                <satu.ikon
                                    aria-hidden="true"
                                    className="size-5 shrink-0 text-primary"
                                />
                                {satu.judul}
                            </h2>
                        </CardTitle>
                        <CardDescription>{satu.keterangan}</CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-1 flex-col">
                        <div
                            className={
                                satu.angka.length > 3
                                    ? 'grid grid-cols-2 gap-4 sm:grid-cols-4'
                                    : 'grid grid-cols-3 gap-4'
                            }
                        >
                            {satu.angka.map((item) => (
                                <Angka key={item.label} {...item} />
                            ))}
                        </div>
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="mt-5 self-start"
                        >
                            <Link href={satu.href}>{satu.labelTombol}</Link>
                        </Button>
                    </CardContent>
                </Card>
            ))}
        </div>
    );
}
