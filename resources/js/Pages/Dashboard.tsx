import { Head, Link } from '@inertiajs/react';

import {
    AksiCepatBeranda,
    type IzinBeranda,
} from '@/components/aksi-cepat-beranda';
import {
    DaftarJumlah,
    GrafikKategori,
    angka,
    tanggalIndonesia,
    type RingkasanStatistik,
} from '@/components/grafik-statistik';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    RingkasanModulBeranda,
    type RingkasanModul,
} from '@/components/ringkasan-modul-beranda';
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
}

export default function Dashboard({
    ringkasan,
    nama_desa,
    izin,
    modul,
}: DashboardProps) {
    const kosong =
        ringkasan.total_aktif === 0 && ringkasan.total_keluarga === 0;
    const adaPeristiwa = ringkasan.peristiwa_bulan_ini.some(
        (satu) => satu.jumlah > 0,
    );

    const ringkas = [
        { kunci: 'total', label: 'Penduduk aktif', nilai: ringkasan.total_aktif },
        { kunci: 'laki-laki', label: 'Laki-laki', nilai: ringkasan.laki_laki },
        { kunci: 'perempuan', label: 'Perempuan', nilai: ringkasan.perempuan },
        { kunci: 'keluarga', label: 'Keluarga', nilai: ringkasan.total_keluarga },
        {
            kunci: 'tanpa-kepala',
            label: 'Keluarga tanpa kepala',
            nilai: ringkasan.keluarga_tanpa_kepala,
        },
    ];

    return (
        <AdminLayout judul="Dashboard">
            <Head title="Dashboard" />
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        {nama_desa ? `Desa ${nama_desa}` : 'Dashboard desa'}
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Status penduduk terkini. Umur dan peristiwa
                        dihitung per{' '}
                        {tanggalIndonesia(ringkasan.tanggal_acuan)}; penduduk
                        yang meninggal atau pindah keluar tidak dihitung,
                        kecuali pada peristiwa bulan ini.
                    </p>
                </div>
                <Button asChild variant="outline">
                    <Link href="/admin/statistik">Lihat statistik lengkap</Link>
                </Button>
            </div>

            <AksiCepatBeranda izin={izin} />

            <RingkasanModulBeranda modul={modul} />

            {kosong ? (
                <Card className="mt-6">
                    <CardContent>
                        <DataState
                            keadaan="kosong"
                            judul="Data desa belum diisi"
                            keterangan="Dashboard menampilkan angka setelah penduduk dan keluarga dicatat. Mulai dari menambah penduduk pertama."
                        />
                    </CardContent>
                </Card>
            ) : (
                <>
                    <dl className="mt-6 grid grid-cols-2 overflow-hidden rounded-xl border bg-card sm:grid-cols-3 lg:grid-cols-5">
                        {ringkas.map((satu) => (
                            <div
                                key={satu.kunci}
                                className="border-b px-5 py-4 last:border-b-0 sm:border-r sm:last:border-r-0 lg:border-b-0"
                            >
                                <dt className="text-sm text-muted-foreground">
                                    {satu.label}
                                </dt>
                                <dd className="mt-1 text-3xl font-bold tabular-nums">
                                    {angka(satu.nilai)}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    <p className="mt-3 text-sm text-muted-foreground">
                        Wilayah tercatat: {angka(ringkasan.jumlah_dusun)}{' '}
                        dusun, {angka(ringkasan.jumlah_rw)} RW,{' '}
                        {angka(ringkasan.jumlah_rt)} RT.
                    </p>

                    {/* items-start: kartu dusun setinggi isinya,
                        tidak meregang mengikuti dua kartu kanan. */}
                    <div className="mt-6 grid items-start gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>
                                    <h2 className="text-lg font-semibold">
                                        Penduduk aktif per dusun
                                    </h2>
                                </CardTitle>
                                <CardDescription>
                                    Sebaran penduduk aktif menurut dusun
                                    tempat tinggalnya.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <GrafikKategori
                                    judul="penduduk aktif per dusun"
                                    baris={ringkasan.kategori.wilayah ?? []}
                                    total={ringkasan.total_aktif}
                                />
                            </CardContent>
                        </Card>

                        <div className="space-y-6">
                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        <h2 className="text-lg font-semibold">
                                            Peristiwa bulan ini
                                        </h2>
                                    </CardTitle>
                                    <CardDescription>
                                        Kejadian yang dicatat bulan ini,
                                        termasuk penduduk yang kini tidak
                                        aktif lagi.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <DaftarJumlah
                                        baris={ringkasan.peristiwa_bulan_ini}
                                    />
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle>
                                        <h2 className="text-lg font-semibold">
                                            Data belum lengkap
                                        </h2>
                                    </CardTitle>
                                    <CardDescription>
                                        Penduduk aktif yang datanya masih perlu
                                        dilengkapi.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <DaftarJumlah
                                        baris={ringkasan.data_belum_lengkap}
                                    />
                                    {ringkasan.keluarga_tanpa_kepala > 0 &&
                                        izin.keluarga_lihat && (
                                            <Button
                                                asChild
                                                variant="link"
                                                className="mt-2 px-0"
                                            >
                                                <Link href="/admin/keluarga">
                                                    Periksa keluarga tanpa
                                                    kepala
                                                </Link>
                                            </Button>
                                        )}
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                </>
            )}

            {kosong && adaPeristiwa && (
                <Card className="mt-6">
                    <CardHeader>
                        <CardTitle>
                            <h2 className="text-lg font-semibold">
                                Peristiwa bulan ini
                            </h2>
                        </CardTitle>
                        <CardDescription>
                            Kejadian yang dicatat bulan ini, termasuk penduduk
                            yang kini tidak aktif lagi.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <DaftarJumlah baris={ringkasan.peristiwa_bulan_ini} />
                    </CardContent>
                </Card>
            )}
        </AdminLayout>
    );
}
