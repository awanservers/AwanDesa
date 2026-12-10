import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';

import { BadgeStatusPengaduan } from '@/components/badge-status-pengaduan';
import { Kolom } from '@/components/kolom-form';
import { buttonVariants, Button } from '@/components/ui/button';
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
import { cn } from '@/lib/utils';
import type { PropsBersama } from '@/types';

interface BarisPengaduan {
    id: number;
    judul: string;
    nama: string;
    kategori: string;
    kategori_label: string;
    status: string;
    status_label: string;
    ada_foto: boolean;
    created_at: string | null;
}

interface Filter {
    q: string;
    status: string;
    kategori: string;
}

interface Pilihan {
    nilai: string;
    label: string;
}

interface IndexProps {
    pengaduan: Halaman<BarisPengaduan>;
    filter: Filter;
    kategori: Pilihan[];
    status: Pilihan[];
    jumlah: { baru: number; diproses: number; selesai: number };
    izin: { ubah: boolean };
    [key: string]: unknown;
}

const FILTER_KOSONG: Filter = { q: '', status: '', kategori: '' };

/*
 * Daftar pengaduan warga dari form publik. Yang berstatus baru
 * didahulukan server agar belum tertangani terlihat lebih dulu.
 * Nomor HP dan isi pengaduan hanya ada di detail, tidak di daftar.
 * Angka ringkasan adalah hitungan nyata per status dan sekaligus
 * jalan pintas filter status.
 */
export default function Index() {
    const { pengaduan, filter, kategori, status, jumlah, flash } =
        usePage<PropsBersama & IndexProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);

    const adaFilter = Object.values(filter).some((nilai) => nilai !== '');

    // Form mengikuti filter yang benar-benar diterapkan server
    // (nilai tidak sah dibuang), bukan ketikan mentah sebelumnya.
    useEffect(() => {
        setCari(filter);
    }, [filter]);

    function muat(parameter: Filter) {
        setGalatMuat(false);
        router.get(
            '/admin/pengaduan',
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

    function terapkan(event: FormEvent) {
        event.preventDefault();
        muat(cari);
    }

    function aturUlang() {
        setCari(FILTER_KOSONG);
        muat(FILTER_KOSONG);
    }

    function saringStatus(nilai: string) {
        const berikutnya = {
            ...filter,
            status: filter.status === nilai ? '' : nilai,
        };
        setCari(berikutnya);
        muat(berikutnya);
    }

    const ringkasan: { nilai: string; label: string; angka: number }[] = [
        { nilai: 'baru', label: 'Baru', angka: jumlah.baru },
        { nilai: 'diproses', label: 'Diproses', angka: jumlah.diproses },
        { nilai: 'selesai', label: 'Selesai', angka: jumlah.selesai },
    ];

    return (
        <AdminLayout judul="Pengaduan Warga">
            <Head title="Pengaduan Warga" />

            <div className="min-w-0">
                <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                    Pengaduan Warga
                </h1>
                <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                    Pengaduan yang masuk dari form publik website desa.
                    Isinya tidak tampil publik; nama dan nomor HP pengadu
                    hanya untuk petugas yang berizin.
                </p>
            </div>

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <div className="mt-6 grid grid-cols-3 gap-2 sm:gap-3">
                {ringkasan.map((item) => {
                    const aktif = filter.status === item.nilai;
                    return (
                        <button
                            key={item.nilai}
                            type="button"
                            aria-pressed={aktif}
                            onClick={() => saringStatus(item.nilai)}
                            className={cn(
                                'min-h-11 rounded-lg border px-3 py-2.5 text-left transition-colors',
                                aktif
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-border bg-card text-card-foreground hover:bg-accent hover:text-accent-foreground',
                            )}
                        >
                            <span className="block text-xl font-bold tabular-nums sm:text-2xl">
                                {item.angka}
                            </span>
                            <span
                                className={cn(
                                    'block text-sm',
                                    aktif
                                        ? 'text-primary-foreground/90'
                                        : 'text-muted-foreground',
                                )}
                            >
                                {item.label}
                            </span>
                        </button>
                    );
                })}
            </div>

            <form
                onSubmit={terapkan}
                className="mt-4 grid gap-4 rounded-lg border border-border bg-card p-4 text-card-foreground sm:grid-cols-2 xl:grid-cols-4"
            >
                <Kolom id="q" label="Cari nama, judul, isi, atau nomor HP">
                    <Input
                        id="q"
                        value={cari.q}
                        onChange={(e) => setCari({ ...cari, q: e.target.value })}
                        placeholder="Misalnya Siti atau jalan berlubang"
                    />
                </Kolom>
                <Kolom id="status" label="Status">
                    <NativeSelect
                        id="status"
                        value={cari.status}
                        onChange={(e) =>
                            setCari({ ...cari, status: e.target.value })
                        }
                    >
                        <option value="">Semua status</option>
                        {status.map((item) => (
                            <option key={item.nilai} value={item.nilai}>
                                {item.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <Kolom id="kategori" label="Kategori">
                    <NativeSelect
                        id="kategori"
                        value={cari.kategori}
                        onChange={(e) =>
                            setCari({ ...cari, kategori: e.target.value })
                        }
                    >
                        <option value="">Semua kategori</option>
                        {kategori.map((item) => (
                            <option key={item.nilai} value={item.nilai}>
                                {item.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <div className="flex flex-wrap items-end gap-2">
                    <Button type="submit" disabled={memuat}>
                        {memuat ? 'Mencari…' : 'Terapkan Filter'}
                    </Button>
                    {adaFilter && (
                        <Button
                            type="button"
                            variant="outline"
                            onClick={aturUlang}
                        >
                            Atur Ulang
                        </Button>
                    )}
                </div>
            </form>

            <div className="mt-6 overflow-hidden rounded-lg border border-border">
                {galatMuat ? (
                    <DataState
                        keadaan="galat"
                        onCobaLagi={() => router.reload()}
                    />
                ) : memuat ? (
                    <DataState
                        keadaan="memuat"
                        judul="Memuat pengaduan"
                        keterangan="Mohon tunggu sebentar."
                    />
                ) : pengaduan.data.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            adaFilter
                                ? 'Tidak ada pengaduan yang cocok'
                                : 'Belum ada pengaduan masuk'
                        }
                        keterangan={
                            adaFilter
                                ? 'Ubah kata pencarian atau atur ulang filter untuk melihat pengaduan lain.'
                                : 'Pengaduan warga dari form publik website desa akan muncul di sini.'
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
                            ) : undefined
                        }
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="min-w-44">
                                    Pengaduan
                                </TableHead>
                                <TableHead className="whitespace-normal">
                                    Kategori
                                </TableHead>
                                <TableHead className="whitespace-normal">
                                    Masuk
                                </TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {pengaduan.data.map((baris) => (
                                <TableRow key={baris.id}>
                                    <TableCell className="min-w-44 font-medium whitespace-normal break-words">
                                        <Link
                                            href={`/admin/pengaduan/${baris.id}`}
                                            className="text-primary underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
                                        >
                                            {baris.judul}
                                        </Link>
                                        <span className="block text-sm font-normal text-muted-foreground">
                                            {baris.nama}
                                            {baris.ada_foto &&
                                                ' · dengan foto lampiran'}
                                        </span>
                                    </TableCell>
                                    <TableCell className="whitespace-normal break-words">
                                        {baris.kategori_label}
                                    </TableCell>
                                    <TableCell className="whitespace-normal">
                                        {formatTanggalWaktu(baris.created_at)}
                                    </TableCell>
                                    <TableCell>
                                        <BadgeStatusPengaduan
                                            status={baris.status}
                                            label={baris.status_label}
                                        />
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex justify-end">
                                            <Link
                                                href={`/admin/pengaduan/${baris.id}`}
                                                className={buttonVariants({
                                                    variant: 'outline',
                                                    size: 'sm',
                                                })}
                                            >
                                                Detail
                                            </Link>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>

            {pengaduan.total > 0 && (
                <p className="mt-4 text-sm text-muted-foreground">
                    Menampilkan {pengaduan.data.length} dari {pengaduan.total}{' '}
                    pengaduan, halaman {pengaduan.current_page} dari{' '}
                    {pengaduan.last_page}.
                </p>
            )}
            <PaginationDariLaravel links={pengaduan.links} className="mt-2" />
        </AdminLayout>
    );
}
