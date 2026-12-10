import { Head, Link, router, usePage } from '@inertiajs/react';
import { EyeIcon, PrinterIcon } from 'lucide-react';
import { useState } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';

import {
    apakahTanggalIsoSah,
    InputTanggal,
} from '@/components/input-tanggal';
import {
    FilterBar,
    FilterCari,
    FilterPilih,
    FilterReset,
} from '@/components/filter-bar';
import { Badge } from '@/components/ui/badge';
import { buttonVariants, Button } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
import { PaginationDariLaravel } from '@/components/ui/pagination';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/AdminLayout';
import { formatTanggal, type Halaman } from '@/lib/tipe-data';
import { useFilterLangsung } from '@/lib/use-filter-langsung';
import type { PropsBersama } from '@/types';

interface BarisSurat {
    id: number;
    nomor_lengkap: string;
    jenis_nama: string | null;
    nama_warga: string | null;
    sumber_manual: boolean;
    tanggal_terbit: string | null;
    penerbit_nama: string | null;
    status: string;
}

interface Filter {
    q: string;
    jenis_surat_id: string;
    status: string;
    dari: string;
    sampai: string;
}

interface IndexProps {
    surat: Halaman<BarisSurat>;
    filter: Filter;
    jenis: { id: number; nama: string }[];
    izin: { tambah: boolean; ubah: boolean; ekspor: boolean };
    [key: string]: unknown;
}

const FILTER_KOSONG: Filter = {
    q: '',
    jenis_surat_id: '',
    status: '',
    dari: '',
    sampai: '',
};

/*
 * Arsip layanan surat: daftar surat terbit dan dibatalkan dengan
 * pencarian nomor/nama serta filter jenis, status, dan rentang
 * tanggal terbit. Nama warga dan jenis berasal dari snapshot saat
 * terbit, jadi arsip tidak berubah walau data penduduk atau jenis
 * surat diubah sesudahnya.
 */
export default function Index() {
    const { surat, filter, jenis, izin, flash } =
        usePage<PropsBersama & IndexProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [galatTanggal, setGalatTanggal] = useState<{
        dari?: string;
        sampai?: string;
    }>({});
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);

    const adaFilter = Object.values(filter).some((nilai) => nilai !== '');

    function muat(parameter: Filter) {
        // Tanggal tidak sah (mis. 31/02/2026) ditolak di sini dengan
        // pesan, bukan diterapkan lalu dibuang diam-diam server.
        const pesan =
            'Tanggal tidak sah. Periksa hari, bulan, dan tahunnya, contoh 31/12/2026.';
        const galat: typeof galatTanggal = {};
        if (parameter.dari !== '' && !apakahTanggalIsoSah(parameter.dari)) {
            galat.dari = pesan;
        }
        if (parameter.sampai !== '' && !apakahTanggalIsoSah(parameter.sampai)) {
            galat.sampai = pesan;
        }
        setGalatTanggal(galat);
        if (galat.dari || galat.sampai) {
            return;
        }
        setGalatMuat(false);
        router.get(
            '/admin/surat',
            { ...parameter },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setMemuat(true),
                onError: () => setGalatMuat(true),
                onFinish: () => setMemuat(false),
            },
        );
    }

    const { ubahFilter } = useFilterLangsung(cari, setCari, filter, muat);

    function ubahTanggal(kunci: 'dari' | 'sampai', iso: string) {
        const berikut = { ...cari, [kunci]: iso };
        setCari(berikut);
        // Tanggal belum lengkap tidak dimuat dan belum digalatkan;
        // lengkap tapi tidak sah digalatkan oleh muat.
        if (iso === '' || apakahTanggalIsoSah(iso) || iso.length >= 10) {
            muat(berikut);
        }
    }

    function aturUlang() {
        setCari(FILTER_KOSONG);
        setGalatTanggal({});
        setGalatMuat(false);
        router.get(
            '/admin/surat',
            {},
            {
                preserveState: true,
                onStart: () => setMemuat(true),
                onError: () => setGalatMuat(true),
                onFinish: () => setMemuat(false),
            },
        );
    }

    const parameterEkspor = new URLSearchParams(
        Object.entries(filter).filter(([, nilai]) => nilai !== ''),
    ).toString();

    return (
        <AdminLayout judul="Layanan Surat">
            <Head title="Layanan Surat" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Layanan Surat
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Arsip surat yang sudah diterbitkan. Isi surat tidak
                        dapat diubah setelah terbit; surat yang keliru
                        dibatalkan dengan alasan dan nomornya tidak dipakai
                        ulang.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {izin.ekspor && (
                        <a
                            href={`/admin/surat/ekspor${parameterEkspor ? `?${parameterEkspor}` : ''}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Ekspor CSV
                        </a>
                    )}
                    {izin.ubah && (
                        <Link
                            href="/admin/surat/jenis"
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Kelola Jenis Surat
                        </Link>
                    )}
                    {izin.tambah && (
                        <Link href="/admin/surat/buat" className={buttonVariants()}>
                            Buat Surat
                        </Link>
                    )}
                </div>
            </div>

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <FilterBar className="mt-6">
                <FilterCari
                    id="q"
                    label="Cari nomor surat atau nama warga"
                    value={cari.q}
                    placeholder="Cari nomor surat atau nama…"
                    onChange={(nilai) => ubahFilter('q', nilai)}
                />
                <FilterPilih
                    id="jenis_surat_id"
                    label="Jenis surat"
                    value={cari.jenis_surat_id}
                    onChange={(nilai) => ubahFilter('jenis_surat_id', nilai)}
                >
                    <option value="">Semua jenis</option>
                    {jenis.map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.nama}
                        </option>
                    ))}
                </FilterPilih>
                <FilterPilih
                    id="status"
                    label="Status"
                    value={cari.status}
                    onChange={(nilai) => ubahFilter('status', nilai)}
                >
                    <option value="">Semua status</option>
                    <option value="terbit">Terbit</option>
                    <option value="dibatalkan">Dibatalkan</option>
                </FilterPilih>
                <div className="flex shrink-0 items-center gap-1.5">
                    <span className="text-sm text-muted-foreground">Dari</span>
                    <div className="w-36">
                    <InputTanggal
                        id="dari"
                        value={cari.dari}
                        aria-label="Terbit dari tanggal"
                        aria-invalid={Boolean(galatTanggal.dari)}
                        aria-describedby={
                            galatTanggal.dari ? 'galat-dari' : undefined
                        }
                        className="h-9 min-h-9"
                        onChange={(iso) => ubahTanggal('dari', iso)}
                    />
                    </div>
                </div>
                <div className="flex shrink-0 items-center gap-1.5">
                    <span className="text-sm text-muted-foreground">Sampai</span>
                    <div className="w-36">
                    <InputTanggal
                        id="sampai"
                        value={cari.sampai}
                        aria-label="Sampai tanggal"
                        aria-invalid={Boolean(galatTanggal.sampai)}
                        aria-describedby={
                            galatTanggal.sampai ? 'galat-sampai' : undefined
                        }
                        className="h-9 min-h-9"
                        onChange={(iso) => ubahTanggal('sampai', iso)}
                    />
                    </div>
                </div>
                {adaFilter && <FilterReset onClick={aturUlang} />}
            </FilterBar>
            {(galatTanggal.dari || galatTanggal.sampai) && (
                <p role="alert" className="mt-2 text-sm text-destructive">
                    {galatTanggal.dari ?? galatTanggal.sampai}
                </p>
            )}

            <div className="mt-6 overflow-hidden rounded-lg border border-border">
                {galatMuat ? (
                    <DataState
                        keadaan="galat"
                        onCobaLagi={() => router.reload()}
                    />
                ) : memuat ? (
                    <DataState
                        keadaan="memuat"
                        judul="Memuat arsip surat"
                        keterangan="Mohon tunggu sebentar."
                    />
                ) : surat.data.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            adaFilter
                                ? 'Tidak ada surat yang cocok'
                                : 'Belum ada surat diterbitkan'
                        }
                        keterangan={
                            adaFilter
                                ? 'Ubah kata pencarian atau atur ulang filter untuk melihat surat lain.'
                                : izin.tambah
                                  ? 'Terbitkan surat pertama dari tombol Buat Surat.'
                                  : 'Surat yang diterbitkan operator akan tercatat di arsip ini.'
                        }
                        aksi={
                            adaFilter ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={aturUlang}
                                >
                                    Atur Ulang Filter
                                </Button>
                            ) : izin.tambah ? (
                                <Link
                                    href="/admin/surat/buat"
                                    className={buttonVariants()}
                                >
                                    Buat Surat
                                </Link>
                            ) : undefined
                        }
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nomor dan Jenis</TableHead>
                                <TableHead>Nama Warga</TableHead>
                                <TableHead>Tanggal Terbit</TableHead>
                                <TableHead>Penerbit</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {surat.data.map((baris) => (
                                <TableRow key={baris.id}>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={`/admin/surat/${baris.id}`}
                                            className="text-primary underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
                                        >
                                            {baris.nomor_lengkap}
                                        </Link>
                                        <span className="block text-sm font-normal text-muted-foreground">
                                            {baris.jenis_nama ?? '-'}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {baris.nama_warga ?? '-'}
                                        {baris.sumber_manual && (
                                            <span className="mt-1 block">
                                                <Badge variant="outline">
                                                    Sumber manual
                                                </Badge>
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {formatTanggal(baris.tanggal_terbit)}
                                    </TableCell>
                                    <TableCell>
                                        {baris.penerbit_nama ?? '-'}
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                baris.status === 'terbit'
                                                    ? 'sukses'
                                                    : 'destructive'
                                            }
                                        >
                                            {baris.status === 'terbit'
                                                ? 'Terbit'
                                                : baris.status === 'dibatalkan'
                                                  ? 'Dibatalkan'
                                                  : 'Tidak dikenal'}
                                        </Badge>
                                    </TableCell>
                                    <TableCell>
                                        <AksiBaris>
                                            <TombolAksiBaris
                                                label={`Detail surat ${baris.nomor_lengkap}`}
                                                ikon={EyeIcon}
                                                href={`/admin/surat/${baris.id}`}
                                            />
                                            <TombolAksiBaris
                                                label={`Cetak ulang surat ${baris.nomor_lengkap}`}
                                                ikon={PrinterIcon}
                                                href={`/admin/surat/${baris.id}/cetak?dari=arsip`}
                                            />
                                        </AksiBaris>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>

            {surat.total > 0 && (
                <p className="mt-4 text-sm text-muted-foreground">
                    Menampilkan {surat.data.length} dari {surat.total} surat,
                    halaman {surat.current_page} dari {surat.last_page}.
                </p>
            )}
            <PaginationDariLaravel links={surat.links} className="mt-2" />
        </AdminLayout>
    );
}
