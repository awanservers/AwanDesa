import { Head, router, usePage } from '@inertiajs/react';
import { EyeIcon, EyeOffIcon } from 'lucide-react';
import { Fragment, useEffect, useState, type FormEvent } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import { Kolom } from '@/components/kolom-form';
import { Button } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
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
import { formatTanggalWaktu, type Halaman } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface BarisLog {
    id: number;
    waktu: string | null;
    pengguna: string;
    aksi: string;
    aksi_label: string;
    modul: string;
    modul_label: string;
    data: string;
    bidang: string[];
    perubahan: Record<string, unknown>;
    ip: string | null;
}

interface Filter {
    q: string;
    pengguna: string;
    modul: string;
    dari: string;
    sampai: string;
}

interface LogProps {
    log: Halaman<BarisLog>;
    filter: Filter;
    pengguna: string[];
    modul: { nilai: string; label: string }[];
    [key: string]: unknown;
}

const FILTER_KOSONG: Filter = {
    q: '',
    pengguna: '',
    modul: '',
    dari: '',
    sampai: '',
};

/** Nilai perubahan jadi teks; nilai sensitif sudah disamarkan server. */
function teksNilai(nilai: unknown): string {
    if (nilai === null || nilai === undefined || nilai === '') {
        return '-';
    }
    if (typeof nilai === 'boolean') {
        return nilai ? 'Ya' : 'Tidak';
    }
    if (Array.isArray(nilai)) {
        // Pasangan [lama, baru] ditampilkan di kolom terpisah;
        // array lain diringkas apa adanya.
        return nilai.map((satu) => teksNilai(satu)).join(', ');
    }
    if (typeof nilai === 'object') {
        return JSON.stringify(nilai);
    }
    return String(nilai);
}

function DetailPerubahan({ baris }: { baris: BarisLog }) {
    const entri = Object.entries(baris.perubahan);
    if (entri.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Tidak ada rincian perubahan tercatat.
            </p>
        );
    }
    return (
        <div className="grid gap-1 text-sm">
            {entri.map(([bidang, nilai]) => {
                const pasangan =
                    Array.isArray(nilai) && nilai.length === 2
                        ? nilai
                        : null;
                return (
                    <p key={bidang} className="break-words">
                        <span className="font-medium">{bidang}</span>
                        {pasangan ? (
                            <>
                                {': '}
                                <span className="text-muted-foreground">
                                    {teksNilai(pasangan[0])}
                                </span>
                                {' → '}
                                {teksNilai(pasangan[1])}
                            </>
                        ) : (
                            <>{': '}{teksNilai(nilai)}</>
                        )}
                    </p>
                );
            })}
            {baris.ip && (
                <p className="text-muted-foreground">IP: {baris.ip}</p>
            )}
        </div>
    );
}

/*
 * Log aktivitas panel dari audit_log, khusus administrator dan
 * hanya baca: tidak ada tombol ubah/hapus di halaman ini, dan
 * server tidak menyediakan rutenya.
 */
export default function LogAktivitas() {
    const { log, filter, pengguna, modul } =
        usePage<PropsBersama & LogProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [terbuka, setTerbuka] = useState<number | null>(null);

    const adaFilter = Object.values(filter).some((nilai) => nilai !== '');

    useEffect(() => {
        setCari(filter);
    }, [filter]);

    function muat(parameter: Filter) {
        router.get(
            '/admin/pengaturan/log-aktivitas',
            { ...parameter },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setMemuat(true),
                onFinish: () => setMemuat(false),
            },
        );
    }

    function terapkan(event: FormEvent) {
        event.preventDefault();
        muat(cari);
    }

    return (
        <AdminLayout judul="Log Aktivitas">
            <Head title="Log Aktivitas" />

            <div className="min-w-0">
                <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                    Log Aktivitas
                </h1>
                <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                    Catatan tindakan pengguna panel. Hanya administrator
                    yang dapat melihatnya, dan catatan tidak dapat diubah
                    atau dihapus dari panel.
                </p>
            </div>

            <form
                onSubmit={terapkan}
                className="mt-6 grid gap-4 rounded-lg border border-border bg-card p-4 text-card-foreground sm:grid-cols-2 xl:grid-cols-3"
            >
                <Kolom id="q" label="Cari pengguna, tindakan, atau data">
                    <Input
                        id="q"
                        value={cari.q}
                        onChange={(e) => setCari({ ...cari, q: e.target.value })}
                        placeholder="Misalnya penduduk_diubah"
                    />
                </Kolom>
                <Kolom id="pengguna" label="Pengguna">
                    <NativeSelect
                        id="pengguna"
                        value={cari.pengguna}
                        onChange={(e) =>
                            setCari({ ...cari, pengguna: e.target.value })
                        }
                    >
                        <option value="">Semua pengguna</option>
                        {pengguna.map((nama) => (
                            <option key={nama} value={nama}>
                                {nama}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <Kolom id="modul" label="Modul">
                    <NativeSelect
                        id="modul"
                        value={cari.modul}
                        onChange={(e) =>
                            setCari({ ...cari, modul: e.target.value })
                        }
                    >
                        <option value="">Semua modul</option>
                        {modul.map((item) => (
                            <option key={item.nilai} value={item.nilai}>
                                {item.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <Kolom id="dari" label="Dari tanggal">
                    <Input
                        id="dari"
                        type="date"
                        value={cari.dari}
                        onChange={(e) =>
                            setCari({ ...cari, dari: e.target.value })
                        }
                    />
                </Kolom>
                <Kolom id="sampai" label="Sampai tanggal">
                    <Input
                        id="sampai"
                        type="date"
                        value={cari.sampai}
                        onChange={(e) =>
                            setCari({ ...cari, sampai: e.target.value })
                        }
                    />
                </Kolom>
                <div className="flex flex-wrap items-end gap-2">
                    <Button type="submit" disabled={memuat}>
                        {memuat ? 'Mencari…' : 'Terapkan Filter'}
                    </Button>
                    {adaFilter && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => {
                                setCari(FILTER_KOSONG);
                                muat(FILTER_KOSONG);
                            }}
                        >
                            Atur Ulang
                        </Button>
                    )}
                </div>
            </form>

            <div className="mt-6 overflow-hidden rounded-lg border border-border">
                {memuat ? (
                    <DataState
                        keadaan="memuat"
                        judul="Memuat log aktivitas"
                        keterangan="Mohon tunggu sebentar."
                    />
                ) : log.data.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            adaFilter
                                ? 'Tidak ada catatan yang cocok'
                                : 'Belum ada catatan aktivitas'
                        }
                        keterangan={
                            adaFilter
                                ? 'Ubah pencarian atau atur ulang filter.'
                                : 'Tindakan pengguna panel akan tercatat di sini.'
                        }
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="whitespace-normal">
                                    Waktu
                                </TableHead>
                                <TableHead>Pengguna</TableHead>
                                <TableHead className="whitespace-normal">
                                    Tindakan
                                </TableHead>
                                <TableHead>Modul</TableHead>
                                <TableHead className="whitespace-normal">
                                    Data Diubah
                                </TableHead>
                                <TableHead className="text-right">
                                    Detail
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {log.data.map((baris) => (
                                <Fragment key={baris.id}>
                                    <TableRow>
                                        <TableCell className="whitespace-normal">
                                            {formatTanggalWaktu(baris.waktu)}
                                        </TableCell>
                                        <TableCell className="font-medium whitespace-normal break-words">
                                            {baris.pengguna}
                                        </TableCell>
                                        <TableCell className="whitespace-normal break-words">
                                            {baris.aksi_label}
                                        </TableCell>
                                        <TableCell className="whitespace-normal">
                                            {baris.modul_label}
                                        </TableCell>
                                        <TableCell className="whitespace-normal break-words">
                                            {baris.data}
                                            {baris.bidang.length > 0 && (
                                                <span className="block text-sm text-muted-foreground">
                                                    {baris.bidang.join(', ')}
                                                </span>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            <AksiBaris>
                                                <TombolAksiBaris
                                                    label={
                                                        terbuka === baris.id
                                                            ? `Tutup detail ${baris.data}`
                                                            : `Lihat detail ${baris.data}`
                                                    }
                                                    ikon={
                                                        terbuka === baris.id
                                                            ? EyeOffIcon
                                                            : EyeIcon
                                                    }
                                                    aria-expanded={
                                                        terbuka === baris.id
                                                    }
                                                    onClick={() =>
                                                        setTerbuka(
                                                            terbuka === baris.id
                                                                ? null
                                                                : baris.id,
                                                        )
                                                    }
                                                />
                                            </AksiBaris>
                                        </TableCell>
                                    </TableRow>
                                    {terbuka === baris.id && (
                                        <TableRow>
                                            <TableCell colSpan={6}>
                                                <DetailPerubahan
                                                    baris={baris}
                                                />
                                            </TableCell>
                                        </TableRow>
                                    )}
                                </Fragment>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>

            {log.total > 0 && (
                <p className="mt-4 text-sm text-muted-foreground">
                    Menampilkan {log.data.length} dari {log.total} catatan,
                    halaman {log.current_page} dari {log.last_page}.
                </p>
            )}
            <PaginationDariLaravel links={log.links} className="mt-2" />
        </AdminLayout>
    );
}
