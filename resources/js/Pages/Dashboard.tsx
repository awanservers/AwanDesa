import { Head, Link } from '@inertiajs/react';
import {
    CalendarClockIcon,
    ChartColumnIcon,
    ClipboardListIcon,
    MapPinIcon,
    TriangleAlertIcon,
    UserRoundIcon,
    UsersRoundIcon,
    type LucideIcon,
} from 'lucide-react';

import {
    AksiCepatBeranda,
    type IzinBeranda,
} from '@/components/aksi-cepat-beranda';
import { JamBeranda } from '@/components/jam-beranda';
import {
    DaftarJumlah,
    GrafikKategori,
    angka,
    type RingkasanStatistik,
} from '@/components/grafik-statistik';
import {
    RingkasanModulBeranda,
    type RingkasanModul,
} from '@/components/ringkasan-modul-beranda';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { DataState } from '@/components/ui/data-state';
import AdminLayout from '@/layouts/AdminLayout';

interface DashboardProps {
    ringkasan: RingkasanStatistik;
    nama_desa: string | null;
    izin: IzinBeranda & {
        keluarga_lihat: boolean;
        penduduk_lihat: boolean;
    };
    modul?: RingkasanModul | null;
    waktu_server?: string;
}

interface KartuRingkas {
    kunci: string;
    label: string;
    nilai: string;
    keterangan?: string;
    ikon: LucideIcon;
    sorot?: boolean;
}

/**
 * Beranda dashboard ringkas modern: sambutan singkat, kartu
 * ringkasan seimbang, aksi cepat secukupnya, grafik dan
 * peristiwa ringkas. Tanpa teks penjelasan panjang dan tanpa
 * kartu kosong; bagian yang datanya nol tidak ditampilkan.
 */
export default function Dashboard({
    ringkasan,
    nama_desa,
    izin,
    modul,
    waktu_server,
}: DashboardProps) {
    const kosong =
        ringkasan.total_aktif === 0 && ringkasan.total_keluarga === 0;
    const peristiwa = ringkasan.peristiwa_bulan_ini.filter(
        (satu) => satu.jumlah > 0,
    );
    const belumLengkap = ringkasan.data_belum_lengkap.filter(
        (satu) => satu.jumlah > 0,
    );
    const perDusun = (ringkasan.kategori.wilayah ?? []).filter(
        (satu) => satu.jumlah > 0,
    );
    const totalPeristiwa = peristiwa.reduce(
        (jumlah, satu) => jumlah + satu.jumlah,
        0,
    );

    const kartu: KartuRingkas[] = [
        {
            kunci: 'penduduk',
            label: 'Penduduk aktif',
            nilai: angka(ringkasan.total_aktif),
            keterangan: `${angka(ringkasan.laki_laki)} laki-laki · ${angka(ringkasan.perempuan)} perempuan`,
            ikon: UserRoundIcon,
        },
        {
            kunci: 'keluarga',
            label: 'Keluarga',
            nilai: angka(ringkasan.total_keluarga),
            keterangan:
                ringkasan.keluarga_tanpa_kepala > 0
                    ? `${angka(ringkasan.keluarga_tanpa_kepala)} tanpa kepala`
                    : 'Semua berkepala keluarga',
            ikon: UsersRoundIcon,
            sorot: ringkasan.keluarga_tanpa_kepala > 0,
        },
        {
            kunci: 'wilayah',
            label: 'Wilayah',
            nilai: `${angka(ringkasan.jumlah_dusun)} dusun`,
            keterangan: `${angka(ringkasan.jumlah_rw)} RW · ${angka(ringkasan.jumlah_rt)} RT`,
            ikon: MapPinIcon,
        },
        {
            kunci: 'peristiwa',
            label: 'Peristiwa bulan ini',
            nilai: angka(totalPeristiwa),
            keterangan:
                totalPeristiwa > 0
                    ? 'Kelahiran, kematian, pindah, dan perubahan data'
                    : 'Belum ada peristiwa tercatat',
            ikon: CalendarClockIcon,
        },
    ];

    return (
        <AdminLayout judul="Beranda">
            <Head title="Beranda" />

            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        {nama_desa ? `Desa ${nama_desa}` : 'Beranda'}
                    </h1>
                    <JamBeranda waktuServer={waktu_server} />
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <AksiCepatBeranda izin={izin} ringkas />
                    <Button asChild variant="ghost" size="sm">
                        <Link href="/admin/statistik">
                            <ChartColumnIcon aria-hidden="true" />
                            Statistik
                        </Link>
                    </Button>
                </div>
            </div>

            {kosong ? (
                <Card className="mt-6">
                    <CardContent>
                        <DataState
                            keadaan="kosong"
                            judul="Data desa belum diisi"
                            keterangan="Mulai dari menambah penduduk pertama."
                        />
                    </CardContent>
                </Card>
            ) : (
                <>
                    <dl className="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
                        {kartu.map((satu) => (
                            <div
                                key={satu.kunci}
                                className="rounded-xl border bg-card px-4 py-4"
                            >
                                <dt className="flex items-center gap-1.5 text-sm text-muted-foreground">
                                    <satu.ikon
                                        aria-hidden="true"
                                        className="size-4 text-primary"
                                    />
                                    {satu.label}
                                </dt>
                                <dd
                                    className={
                                        satu.sorot
                                            ? 'mt-1.5 text-2xl font-bold text-destructive tabular-nums sm:text-3xl'
                                            : 'mt-1.5 text-2xl font-bold tabular-nums sm:text-3xl'
                                    }
                                >
                                    {satu.nilai}
                                </dd>
                                {satu.keterangan && (
                                    <dd className="mt-1 text-xs text-muted-foreground">
                                        {satu.keterangan}
                                    </dd>
                                )}
                            </div>
                        ))}
                    </dl>

                    <RingkasanModulBeranda
                        modul={modul}
                        sembunyikan={['penduduk', 'keluarga', 'wilayah']}
                    />

                    {perDusun.length > 0 && (
                        <div className="mt-6 grid items-start gap-4 lg:grid-cols-2">
                            <Card>
                                <CardHeader className="pb-2">
                                    <CardTitle>
                                        <h2 className="text-base font-semibold">
                                            Penduduk per dusun
                                        </h2>
                                    </CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <GrafikKategori
                                        judul="penduduk aktif per dusun"
baris={perDusun}
                                        total={ringkasan.total_aktif}
                                    />
                                </CardContent>
                            </Card>

                            {(peristiwa.length > 0 ||
                                belumLengkap.length > 0) && (
                                <div className="space-y-4">
                                    {peristiwa.length > 0 && (
                                        <Card>
                                            <CardHeader className="pb-2">
                                                <CardTitle>
                                                    <h2 className="flex items-center gap-2 text-base font-semibold">
                                                        <ClipboardListIcon
                                                            aria-hidden="true"
                                                            className="size-4 text-primary"
                                                        />
                                                        Peristiwa bulan ini
                                                    </h2>
                                                </CardTitle>
                                            </CardHeader>
                                            <CardContent>
                                                <DaftarJumlah
                                                    baris={peristiwa}
                                                />
                                            </CardContent>
                                        </Card>
                                    )}

                                    {belumLengkap.length > 0 && (
                                        <Card>
                                            <CardHeader className="pb-2">
                                                <CardTitle>
                                                    <h2 className="flex items-center gap-2 text-base font-semibold">
                                                        <TriangleAlertIcon
                                                            aria-hidden="true"
                                                            className="size-4 text-primary"
                                                        />
                                                        Data belum lengkap
                                                    </h2>
                                                </CardTitle>
                                            </CardHeader>
                                            <CardContent>
                                                <DaftarJumlah
                                                    baris={belumLengkap}
                                                />
                                                {ringkasan.keluarga_tanpa_kepala >
                                                    0 &&
                                                    izin.keluarga_lihat && (
                                                        <Button
                                                            asChild
                                                            variant="link"
                                                            className="mt-1 px-0"
                                                        >
                                                            <Link href="/admin/keluarga">
                                                                Periksa keluarga
                                                                tanpa kepala
                                                            </Link>
                                                        </Button>
                                                    )}
                                            </CardContent>
                                        </Card>
                                    )}
                                </div>
                            )}
                        </div>
                    )}
                </>
            )}
        </AdminLayout>
    );
}
