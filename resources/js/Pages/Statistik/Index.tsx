import { Head, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import {
    bulanIndonesia,
    DaftarJumlah,
    GrafikKategori,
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
import { InputTanggal } from '@/components/input-tanggal';
import { Label } from '@/components/ui/label';
import AdminLayout from '@/layouts/AdminLayout';
import { cn } from '@/lib/utils';

const KATEGORI = [
    { kunci: 'wilayah', label: 'Wilayah (dusun)' },
    { kunci: 'jenis_kelamin', label: 'Jenis kelamin' },
    { kunci: 'umur', label: 'Umur' },
    { kunci: 'agama', label: 'Agama' },
    { kunci: 'pendidikan', label: 'Pendidikan' },
    { kunci: 'pekerjaan', label: 'Pekerjaan' },
    { kunci: 'status_perkawinan', label: 'Status perkawinan' },
] as const;

type KunciKategori = (typeof KATEGORI)[number]['kunci'];

export default function StatistikIndex({
    ringkasan,
}: {
    ringkasan: RingkasanStatistik;
}) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [kategori, setKategori] = useState<KunciKategori>('wilayah');
    const [tanggal, setTanggal] = useState(ringkasan.tanggal_acuan);
    const terpilih = KATEGORI.find((satu) => satu.kunci === kategori);

    function terapkan(event: FormEvent) {
        event.preventDefault();
        router.get(
            '/admin/statistik',
            tanggal ? { tanggal } : {},
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <AdminLayout judul="Statistik">
            <Head title="Statistik" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Statistik penduduk
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-pretty text-muted-foreground">
                Status penduduk adalah data terkini, bukan potret pada
                tanggal acuan. Tanggal acuan (
                {tanggalIndonesia(ringkasan.tanggal_acuan)}) hanya menentukan
                kelompok umur dan bulan peristiwa. Semua sebaran hanya
                menghitung penduduk aktif; peristiwa adalah pengecualian,
                kejadian meninggal dan pindah keluar ikut tercatat di sana.
            </p>

            <form
                onSubmit={terapkan}
                className="mt-6 flex flex-wrap items-end gap-3"
            >
                <div className="space-y-2">
                    <Label htmlFor="tanggal-acuan">Tanggal acuan</Label>
                    <InputTanggal
                        id="tanggal-acuan"
                        value={tanggal}
                        min="1900-01-01"
                        max="2100-12-31"
                        onChange={setTanggal}
                        aria-invalid={errors.tanggal ? true : undefined}
                        aria-describedby={
                            errors.tanggal ? 'galat-tanggal' : undefined
                        }
                        className="w-48"
                    />
                </div>
                <Button type="submit" variant="outline">
                    Terapkan tanggal
                </Button>
                {errors.tanggal && (
                    <p
                        id="galat-tanggal"
                        role="alert"
                        className="w-full text-sm text-destructive"
                    >
                        {errors.tanggal}
                    </p>
                )}
            </form>

            <div
                className="mt-6 flex flex-wrap gap-2"
                role="group"
                aria-label="Pilih kategori statistik"
            >
                {KATEGORI.map((satu) => (
                    <Button
                        key={satu.kunci}
                        type="button"
                        variant={
                            kategori === satu.kunci ? 'default' : 'outline'
                        }
                        aria-pressed={kategori === satu.kunci}
                        onClick={() => setKategori(satu.kunci)}
                        className={cn(kategori !== satu.kunci && 'bg-card')}
                    >
                        {satu.label}
                    </Button>
                ))}
            </div>

            <Card className="mt-4">
                <CardHeader>
                    <CardTitle>
                        <h2 className="text-lg font-semibold">
                            Penduduk aktif menurut {terpilih?.label.toLowerCase()}
                        </h2>
                    </CardTitle>
                    <CardDescription>
                        {kategori === 'umur'
                            ? 'Kelompok umur lima tahunan dihitung dari tanggal lahir terhadap tanggal acuan. Panjang batang adalah persen dari total penduduk aktif; kelompok tanpa penduduk tampil dengan jumlah nol di grafik dan tabel.'
                            : 'Kategori mengikuti data master yang dapat disesuaikan admin. Panjang batang adalah persen dari total penduduk aktif; kategori tanpa penduduk tampil dengan jumlah nol di grafik dan tabel.'}
                    </CardDescription>
                </CardHeader>
                <CardContent>
                    <GrafikKategori
                        judul={`penduduk aktif menurut ${terpilih?.label.toLowerCase()}`}
                        baris={ringkasan.kategori[kategori] ?? []}
                        total={ringkasan.total_aktif}
                    />
                </CardContent>
            </Card>

            {/* items-start: tiap kartu setinggi isinya, kartu yang
                daftarnya lebih pendek tidak meregang kosong separuh. */}
            <div className="mt-6 grid items-start gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader>
                        <CardTitle>
                            <h2 className="text-lg font-semibold">
                                Peristiwa pada{' '}
                                {bulanIndonesia(ringkasan.tanggal_acuan)}
                            </h2>
                        </CardTitle>
                        <CardDescription>
                            Kejadian pada bulan tanggal acuan, termasuk
                            penduduk yang kini tidak aktif lagi. Peristiwa
                            yang dibatalkan tidak dihitung.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <DaftarJumlah baris={ringkasan.peristiwa_bulan_ini} />
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>
                            <h2 className="text-lg font-semibold">
                                Kelengkapan data
                            </h2>
                        </CardTitle>
                        <CardDescription>
                            Penduduk aktif yang datanya masih perlu dilengkapi,
                            dan keluarga yang belum punya kepala aktif.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <DaftarJumlah
                            baris={[
                                {
                                    kunci: 'keluarga-tanpa-kepala',
                                    label: 'Keluarga tanpa kepala aktif',
                                    jumlah: ringkasan.keluarga_tanpa_kepala,
                                },
                                ...ringkasan.data_belum_lengkap,
                            ]}
                        />
                    </CardContent>
                </Card>
            </div>
        </AdminLayout>
    );
}
