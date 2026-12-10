import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    DownloadIcon,
    EyeIcon,
    ImageIcon,
    PencilIcon,
    PlusIcon,
    PrinterIcon,
} from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import { BadgeKondisiAset, BadgeStatusAset } from '@/components/badge-aset';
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
import type { Halaman } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface BarisAset {
    id: number;
    kode: string;
    nama: string;
    kategori: string;
    kategori_label: string;
    pencatatan: string;
    pencatatan_label: string;
    jumlah: number;
    satuan: string;
    kondisi: string;
    kondisi_label: string;
    lokasi: string | null;
    status: string;
    status_label: string;
    foto_url: string | null;
}

interface Filter {
    q: string;
    kategori: string;
    kondisi: string;
    lokasi: string;
    status: string;
    urut: string;
}

interface Pilihan {
    nilai: string;
    label: string;
}

interface RingkasanBaris {
    nilai: string;
    label: string;
    jumlah_aset: number;
    total_unit: number;
}

interface IndexProps {
    aset: Halaman<BarisAset>;
    filter: Filter;
    kategori: Pilihan[];
    kondisi: Pilihan[];
    status: Pilihan[];
    lokasi: string[];
    ringkasan: {
        kategori: RingkasanBaris[];
        kondisi: RingkasanBaris[];
        total: { jumlah_aset: number; total_unit: number };
    };
    izin: {
        lihat: boolean;
        tambah: boolean;
        ubah: boolean;
        hapus: boolean;
        ekspor: boolean;
    };
    [key: string]: unknown;
}

const FILTER_BAWAAN: Filter = {
    q: '',
    kategori: '',
    kondisi: '',
    lokasi: '',
    status: 'aktif',
    urut: 'terbaru',
};

function DaftarRingkasan({
    judul,
    baris,
}: {
    judul: string;
    baris: RingkasanBaris[];
}) {
    return (
        <section
            aria-label={judul}
            className="rounded-lg border border-border bg-card p-4 text-card-foreground"
        >
            <h2 className="text-sm font-semibold">{judul}</h2>
            <ul className="mt-2 divide-y divide-border text-sm">
                {baris.map((item) => (
                    <li
                        key={item.nilai}
                        className="flex items-baseline justify-between gap-3 py-1.5"
                    >
                        <span className="min-w-0 break-words">{item.label}</span>
                        <span className="shrink-0 text-right tabular-nums">
                            <span className="font-semibold">{item.jumlah_aset}</span>
                            <span className="text-muted-foreground"> aset</span>
                            <span className="block text-xs text-muted-foreground">
                                {`${item.total_unit} unit`}
                            </span>
                        </span>
                    </li>
                ))}
            </ul>
        </section>
    );
}

/*
 * Daftar inventaris aset desa (panel saja, tidak tampil publik).
 * Bawaan hanya aset aktif; yang dihapuskan dilihat lewat saring
 * status. Ringkasan statistik jumlah aset/unit per kategori dan
 * kondisi dari aset aktif saja, tanpa nominal rupiah (nilai ada
 * di detail, ekspor, cetak). Di HP tabel menyisakan
 * kolom aset, kondisi, dan aksi; rincian lain ada di detail.
 */
export default function Index() {
    const { aset, filter, kategori, kondisi, status, lokasi, ringkasan, izin, flash } =
        usePage<PropsBersama & IndexProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);

    const adaFilter =
        filter.q !== '' ||
        filter.kategori !== '' ||
        filter.kondisi !== '' ||
        filter.lokasi !== '' ||
        filter.status !== 'aktif' ||
        filter.urut !== 'terbaru';

    // Form mengikuti filter yang benar-benar diterapkan server
    // (nilai tidak sah dibuang), bukan ketikan mentah sebelumnya.
    useEffect(() => {
        setCari(filter);
    }, [filter]);

    function muat(parameter: Filter) {
        setGalatMuat(false);
        router.get(
            '/admin/inventaris',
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
        setCari(FILTER_BAWAAN);
        muat(FILTER_BAWAAN);
    }

    // Ekspor dan cetak membawa saring yang benar-benar sedang
    // diterapkan server pada daftar ini, bukan ketikan form yang
    // belum diterapkan.
    const kueriSaring = new URLSearchParams(
        Object.entries(filter).filter(([, nilai]) => nilai !== ''),
    ).toString();
    const akhiranSaring = kueriSaring === '' ? '' : `?${kueriSaring}`;

    return (
        <AdminLayout judul="Inventaris Aset Desa">
            <Head title="Inventaris Aset Desa" />

            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Inventaris Aset Desa
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Catatan aset milik desa untuk petugas panel.
                        Inventaris tidak tampil di website
                        publik.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {izin.ekspor && (
                        // Tautan biasa, bukan Inertia: jawabannya
                        // berkas CSV unduhan hasil saring daftar.
                        <a
                            href={`/admin/inventaris/ekspor${akhiranSaring}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            <DownloadIcon
                                className="size-4"
                                aria-hidden="true"
                            />
                            Ekspor CSV
                        </a>
                    )}
                    {izin.lihat && (
                        <Link
                            href={`/admin/inventaris/cetak${akhiranSaring}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            <PrinterIcon
                                className="size-4"
                                aria-hidden="true"
                            />
                            Cetak Laporan
                        </Link>
                    )}
                    {izin.lihat && (
                        <Link
                            href={`/admin/inventaris/label${akhiranSaring}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            <PrinterIcon
                                className="size-4"
                                aria-hidden="true"
                            />
                            Label QR
                        </Link>
                    )}
                    {izin.tambah && (
                        <Link
                            href="/admin/inventaris/tambah"
                            className={buttonVariants()}
                        >
                            <PlusIcon className="size-4" aria-hidden="true" />
                            Tambah Aset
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

            <div className="mt-6 grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div className="grid content-start gap-3">
                    <section
                        aria-label="Total aset aktif"
                        className="rounded-lg border border-border bg-card p-4 text-card-foreground"
                    >
                        <h2 className="text-sm font-semibold">
                            Total aset aktif
                        </h2>
                        <p className="mt-2 flex flex-wrap gap-x-6 gap-y-1 tabular-nums">
                            <span>
                                <span className="text-2xl font-bold">{ringkasan.total.jumlah_aset}</span>{' '}
                                <span className="text-sm text-muted-foreground">aset tercatat</span>
                            </span>
                            <span>
                                <span className="text-2xl font-bold">{ringkasan.total.total_unit}</span>{' '}
                                <span className="text-sm text-muted-foreground">unit</span>
                            </span>
                        </p>
                    </section>
                    <DaftarRingkasan
                        judul="Per kondisi (aset aktif)"
                        baris={ringkasan.kondisi}
                    />
                </div>
                <DaftarRingkasan
                    judul="Per kategori (aset aktif)"
                    baris={ringkasan.kategori}
                />
            </div>

            <form
                onSubmit={terapkan}
                className="mt-4 grid gap-4 rounded-lg border border-border bg-card p-4 text-card-foreground sm:grid-cols-2 xl:grid-cols-4"
            >
                <Kolom id="q" label="Cari kode atau nama aset">
                    <Input
                        id="q"
                        value={cari.q}
                        onChange={(e) => setCari({ ...cari, q: e.target.value })}
                        placeholder="Misalnya AST-001 atau laptop"
                    />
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
                <Kolom id="kondisi" label="Kondisi">
                    <NativeSelect
                        id="kondisi"
                        value={cari.kondisi}
                        onChange={(e) =>
                            setCari({ ...cari, kondisi: e.target.value })
                        }
                    >
                        <option value="">Semua kondisi</option>
                        {kondisi.map((item) => (
                            <option key={item.nilai} value={item.nilai}>
                                {item.label}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <Kolom id="lokasi" label="Lokasi">
                    <NativeSelect
                        id="lokasi"
                        value={cari.lokasi}
                        onChange={(e) =>
                            setCari({ ...cari, lokasi: e.target.value })
                        }
                    >
                        <option value="">Semua lokasi</option>
                        {lokasi.map((item) => (
                            <option key={item} value={item}>
                                {item}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <Kolom id="status" label="Status">
                    <NativeSelect
                        id="status"
                        value={cari.status}
                        onChange={(e) =>
                            setCari({ ...cari, status: e.target.value })
                        }
                    >
                        {status.map((item) => (
                            <option key={item.nilai} value={item.nilai}>
                                {item.label}
                            </option>
                        ))}
                        <option value="semua">Aktif dan dihapuskan</option>
                    </NativeSelect>
                </Kolom>
                <Kolom id="urut" label="Urutan">
                    <NativeSelect
                        id="urut"
                        value={cari.urut}
                        onChange={(e) =>
                            setCari({ ...cari, urut: e.target.value })
                        }
                    >
                        <option value="terbaru">Terbaru dicatat</option>
                        <option value="kode">Kode aset</option>
                        <option value="nama">Nama aset</option>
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
                        judul="Memuat inventaris"
                        keterangan="Mohon tunggu sebentar."
                    />
                ) : aset.data.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            adaFilter
                                ? 'Tidak ada aset yang cocok'
                                : 'Belum ada aset tercatat'
                        }
                        keterangan={
                            adaFilter
                                ? 'Ubah kata pencarian atau atur ulang filter untuk melihat aset lain.'
                                : 'Aset desa yang dicatat akan muncul di sini beserta ringkasan jumlahnya.'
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
                                    href="/admin/inventaris/tambah"
                                    className={buttonVariants()}
                                >
                                    Tambah Aset Pertama
                                </Link>
                            ) : undefined
                        }
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead className="px-2 py-2 sm:px-3">
                                    Aset
                                </TableHead>
                                <TableHead className="hidden max-w-36 px-2 py-2 whitespace-normal sm:px-3 md:table-cell">
                                    Kategori
                                </TableHead>
                                <TableHead className="hidden px-2 py-2 whitespace-normal sm:px-3 lg:table-cell">
                                    Jumlah
                                </TableHead>
                                <TableHead className="px-2 py-2 sm:px-3">
                                    Kondisi
                                </TableHead>
                                <TableHead className="hidden max-w-36 px-2 py-2 whitespace-normal sm:px-3 lg:table-cell">
                                    Lokasi
                                </TableHead>
                                <TableHead className="hidden px-2 py-2 whitespace-normal sm:px-3 lg:table-cell">
                                    Status
                                </TableHead>
                                <TableHead className="px-2 py-2 text-right sm:px-3">
                                    Aksi
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {aset.data.map((baris) => (
                                <TableRow key={baris.id}>
                                    <TableCell className="min-w-0 px-2 py-2 font-medium whitespace-normal sm:min-w-52 sm:px-3">
                                        <div className="flex min-w-0 items-center gap-2.5">
                                            {baris.foto_url ? (
                                                <img
                                                    src={baris.foto_url}
                                                    alt=""
                                                    width={40}
                                                    height={40}
                                                    loading="lazy"
                                                    className="size-8 shrink-0 rounded-md border border-border object-cover sm:size-10"
                                                />
                                            ) : (
                                                <span
                                                    aria-hidden="true"
                                                    className="flex size-8 shrink-0 items-center sm:size-10 justify-center rounded-md border border-border bg-muted text-muted-foreground"
                                                >
                                                    <ImageIcon className="size-5" />
                                                </span>
                                            )}
                                            <div className="min-w-0">
                                                <Link
                                                    href={`/admin/inventaris/${baris.id}`}
                                                    className="text-primary break-words underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
                                                >
                                                    {baris.nama}
                                                </Link>
                                                <span className="block text-xs font-normal break-words text-muted-foreground tabular-nums">
                                                    {baris.kode}
                                                </span>
                                                {baris.status !== 'aktif' && (
                                                    <span className="mt-1 block lg:hidden">
                                                        <BadgeStatusAset
                                                            status={baris.status}
                                                            label={
                                                                baris.status_label
                                                            }
                                                        />
                                                    </span>
                                                )}
                                            </div>
                                        </div>
                                    </TableCell>
                                    <TableCell className="hidden max-w-36 px-2 py-2 whitespace-normal break-words sm:px-3 md:table-cell">
                                        {baris.kategori_label}
                                    </TableCell>
                                    <TableCell className="hidden px-2 py-2 whitespace-nowrap tabular-nums sm:px-3 lg:table-cell">
                                        {`${baris.jumlah} ${baris.satuan}`}
                                    </TableCell>
                                    <TableCell className="px-2 py-2 sm:px-3">
                                        <BadgeKondisiAset
                                            kondisi={baris.kondisi}
                                            label={baris.kondisi_label}
                                        />
                                    </TableCell>
                                    <TableCell
                                        className="hidden max-w-36 truncate px-2 py-2 sm:px-3 lg:table-cell"
                                        title={baris.lokasi ?? undefined}
                                    >
                                        {baris.lokasi ?? '-'}
                                    </TableCell>
                                    <TableCell className="hidden px-2 py-2 sm:px-3 lg:table-cell">
                                        {/* Status aktif adalah keadaan
                                            normal, tidak perlu badge;
                                            badge hanya untuk status
                                            lain (dihapuskan, kelak
                                            dipinjam). */}
                                        {baris.status !== 'aktif' ? (
                                            <BadgeStatusAset
                                                status={baris.status}
                                                label={baris.status_label}
                                            />
                                        ) : (
                                            <span
                                                aria-hidden="true"
                                                className="text-muted-foreground"
                                            >
                                                —
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="px-2 py-2 sm:px-3">
                                        <AksiBaris>
                                            <TombolAksiBaris
                                                label={`Detail aset ${baris.nama}`}
                                                ikon={EyeIcon}
                                                href={`/admin/inventaris/${baris.id}`}
                                                className="size-8 min-h-8"
                                            />
                                            {izin.ubah && (
                                                <TombolAksiBaris
                                                    label={`Ubah aset ${baris.nama}`}
                                                    ikon={PencilIcon}
                                                    href={`/admin/inventaris/${baris.id}/ubah`}
                                                    className="size-8 min-h-8"
                                                />
                                            )}
                                        </AksiBaris>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>

            {aset.total > 0 && (
                <p className="mt-4 text-sm text-muted-foreground">
                    {`Menampilkan ${aset.data.length} dari ${aset.total} aset, halaman ${aset.current_page} dari ${aset.last_page}.`}
                </p>
            )}
            <PaginationDariLaravel links={aset.links} className="mt-2" />
        </AdminLayout>
    );
}
