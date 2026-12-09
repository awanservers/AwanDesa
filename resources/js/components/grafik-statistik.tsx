import { DataState } from '@/components/ui/data-state';
import {
    Table,
    TableBody,
    TableCaption,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

export interface BarisStatistik {
    id: number | string;
    label: string;
    jumlah: number;
    persen: number;
}

export interface RingkasanStatistik {
    tanggal_acuan: string;
    total_aktif: number;
    laki_laki: number;
    perempuan: number;
    total_keluarga: number;
    keluarga_tanpa_kepala: number;
    jumlah_dusun: number;
    jumlah_rw: number;
    jumlah_rt: number;
    kategori: Record<string, BarisStatistik[]>;
    peristiwa_bulan_ini: {
        kunci: string;
        jenis: string;
        label: string;
        jumlah: number;
    }[];
    data_belum_lengkap: { kunci: string; label: string; jumlah: number }[];
}

const formatAngka = new Intl.NumberFormat('id-ID');

export function angka(nilai: number): string {
    return formatAngka.format(nilai);
}

export function persen(nilai: number): string {
    return `${nilai.toFixed(1).replace('.', ',')}%`;
}

export function bulanIndonesia(iso: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${iso}T00:00:00Z`));
}

export function tanggalIndonesia(iso: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        timeZone: 'UTC',
    }).format(new Date(`${iso}T00:00:00Z`));
}

/*
 * Grafik batang CSS dari angka yang sama dengan tabel pendampingnya.
 * Batang hanya untuk perbandingan cepat; nilai persis selalu terbaca
 * sebagai teks dan di tabel, sehingga tidak bergantung pada warna
 * atau panjang batang saja.
 */
export function GrafikKategori({
    judul,
    baris,
    total,
}: {
    judul: string;
    baris: BarisStatistik[];
    total: number;
}) {
    if (total === 0) {
        return (
            <DataState
                keadaan="kosong"
                judul="Belum ada penduduk aktif"
                keterangan="Statistik tampil setelah data penduduk aktif diisi. Tidak ada angka contoh di halaman ini."
            />
        );
    }

    const terbesar = Math.max(...baris.map((satu) => satu.jumlah), 1);
    const tampil = baris.filter((satu) => satu.jumlah > 0);

    return (
        <div>
            <ul className="space-y-3" aria-label={`Grafik ${judul}`}>
                {tampil.map((satu) => (
                    <li
                        key={satu.id}
                        className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-3 gap-y-1"
                    >
                        <span className="min-w-0 truncate text-sm">
                            {satu.label}
                        </span>
                        <span className="text-sm font-semibold tabular-nums">
                            {angka(satu.jumlah)}{' '}
                            <span className="font-normal text-muted-foreground">
                                ({persen(satu.persen)})
                            </span>
                        </span>
                        <span
                            aria-hidden="true"
                            className="col-span-2 block h-2.5 overflow-hidden rounded-full bg-muted"
                        >
                            <span
                                className="block h-full rounded-full bg-primary"
                                style={{
                                    width: `${Math.max((satu.jumlah / terbesar) * 100, 2)}%`,
                                }}
                            />
                        </span>
                    </li>
                ))}
            </ul>

            <div className="mt-5">
                <Table>
                    <TableCaption className="sr-only">
                        Tabel {judul}, penduduk aktif
                    </TableCaption>
                    <TableHeader>
                        <TableRow>
                            <TableHead scope="col">Kategori</TableHead>
                            <TableHead scope="col" className="text-right">
                                Jumlah
                            </TableHead>
                            <TableHead scope="col" className="text-right">
                                Persen
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {baris.map((satu) => (
                            <TableRow key={satu.id}>
                                <TableCell className="whitespace-normal">
                                    {satu.label}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {angka(satu.jumlah)}
                                </TableCell>
                                <TableCell className="text-right tabular-nums">
                                    {persen(satu.persen)}
                                </TableCell>
                            </TableRow>
                        ))}
                        <TableRow className="font-semibold">
                            <TableCell>Total penduduk aktif</TableCell>
                            <TableCell className="text-right tabular-nums">
                                {angka(total)}
                            </TableCell>
                            <TableCell className="text-right tabular-nums">
                                {persen(100)}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </div>
    );
}

/** Daftar label dan jumlah sederhana, misalnya peristiwa bulan ini. */
export function DaftarJumlah({
    baris,
}: {
    baris: { kunci?: string; label: string; jumlah: number }[];
}) {
    return (
        <dl className="divide-y">
            {baris.map((satu) => (
                <div
                    key={satu.kunci ?? satu.label}
                    className="flex min-h-11 items-center justify-between gap-3 py-2"
                >
                    <dt className="text-sm">{satu.label}</dt>
                    <dd className="text-sm font-semibold tabular-nums">
                        {angka(satu.jumlah)}
                    </dd>
                </div>
            ))}
        </dl>
    );
}
