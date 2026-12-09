import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import { DialogHapus } from '@/components/dialog-hapus';
import { Kolom, PilihanWilayah } from '@/components/kolom-form';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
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
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import {
    formatTanggal,
    LABEL_STATUS_AKTIF,
    type Dusun,
    type Halaman,
    type Kategori,
} from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface BarisPenduduk {
    id: number;
    nama: string;
    nik_masked: string | null;
    jenis_kelamin: string;
    tanggal_lahir: string | null;
    hubungan_keluarga: string | null;
    status_domisili: string | null;
    status_aktif: string;
    domisili_luar: boolean;
    dusun: string | null;
    rw: string | null;
    rt: string | null;
    versi: number;
}

interface Filter {
    q: string;
    dusun_id: string;
    rw_id: string;
    rt_id: string;
    status_domisili_id: string;
    status_aktif: string;
}

interface PendudukProps {
    penduduk: Halaman<BarisPenduduk>;
    filter: Filter;
    wilayah: Dusun[];
    kategori: Kategori;
    izin: {
        tambah: boolean;
        ubah: boolean;
        hapus: boolean;
        ekspor: boolean;
        import: boolean;
    };
    [key: string]: unknown;
}

export default function Index() {
    const { penduduk, filter, wilayah, kategori, izin, flash } =
        usePage<PropsBersama & PendudukProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);
    const [targetHapus, setTargetHapus] = useState<BarisPenduduk | null>(null);
    const [menghapus, setMenghapus] = useState(false);
    const [galatHapus, setGalatHapus] = useState<string | undefined>();

    const adaFilter = Object.values(filter).some((nilai) => nilai !== '');

    function terapkan(event: FormEvent) {
        event.preventDefault();
        setGalatMuat(false);
        router.get('/penduduk', { ...cari }, {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setMemuat(true),
            onError: () => setGalatMuat(true),
            onFinish: () => setMemuat(false),
        });
    }

    function aturUlang() {
        const kosong: Filter = {
            q: '', dusun_id: '', rw_id: '', rt_id: '',
            status_domisili_id: '', status_aktif: '',
        };
        setCari(kosong);
        router.get('/penduduk', {}, {
            preserveState: true,
            onStart: () => setMemuat(true),
            onFinish: () => setMemuat(false),
        });
    }

    function hapus(alasan: string) {
        if (!targetHapus) {
            return;
        }
        setMenghapus(true);
        setGalatHapus(undefined);
        router.delete(`/penduduk/${targetHapus.id}`, {
            data: { alasan_hapus: alasan, versi: targetHapus.versi },
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success('Data penduduk berhasil dihapus.');
            },
            onError: (galat) =>
                setGalatHapus(
                    galat.penduduk ?? galat.versi ?? galat.alasan_hapus ??
                        'Data penduduk tidak dapat dihapus.',
                ),
            onFinish: () => setMenghapus(false),
        });
    }

    const parameterEkspor = new URLSearchParams(
        Object.entries(filter).filter(([, nilai]) => nilai !== ''),
    ).toString();

    return (
        <AdminLayout judul="Penduduk">
            <Head title="Penduduk" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Penduduk
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Data penduduk desa. NIK tersamar di daftar ini dan
                        hanya tampil utuh pada halaman detail.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {izin.ekspor && (
                        <a
                            href={`/penduduk/ekspor${parameterEkspor ? `?${parameterEkspor}` : ''}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Ekspor CSV
                        </a>
                    )}
                    {izin.import && (
                        <Link
                            href="/penduduk/import"
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Import Excel
                        </Link>
                    )}
                    {izin.tambah && (
                        <Link href="/penduduk/tambah" className={buttonVariants()}>
                            Tambah Penduduk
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

            <form
                onSubmit={terapkan}
                className="mt-6 grid gap-4 rounded-lg border border-border bg-card p-4 text-card-foreground sm:grid-cols-2 lg:grid-cols-3"
            >
                <Kolom id="q" label="Cari nama atau NIK">
                    <Input
                        id="q"
                        value={cari.q}
                        onChange={(e) => setCari({ ...cari, q: e.target.value })}
                        placeholder="Ketik nama atau NIK lengkap 16 digit"
                    />
                </Kolom>
                <PilihanWilayah
                    wilayah={wilayah}
                    nilai={cari}
                    galat={{}}
                    labelKosong="Semua"
                    awalanId="filter-"
                    onUbah={(nilai) => setCari({ ...cari, ...nilai })}
                />
                <Kolom id="status_domisili_id" label="Status domisili">
                    <NativeSelect
                        id="status_domisili_id"
                        value={cari.status_domisili_id}
                        onChange={(e) =>
                            setCari({ ...cari, status_domisili_id: e.target.value })
                        }
                    >
                        <option value="">Semua</option>
                        {(kategori.status_domisili ?? []).map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.nama}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <Kolom id="status_aktif" label="Status aktif">
                    <NativeSelect
                        id="status_aktif"
                        value={cari.status_aktif}
                        onChange={(e) =>
                            setCari({ ...cari, status_aktif: e.target.value })
                        }
                    >
                        <option value="">Semua</option>
                        {Object.entries(LABEL_STATUS_AKTIF).map(([nilai, label]) => (
                            <option key={nilai} value={nilai}>
                                {label}
                            </option>
                        ))}
                    </NativeSelect>
                </Kolom>
                <div className="flex flex-wrap items-end gap-2">
                    <Button type="submit" disabled={memuat}>
                        {memuat ? 'Mencari…' : 'Terapkan Filter'}
                    </Button>
                    {adaFilter && (
                        <Button type="button" variant="outline" onClick={aturUlang}>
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
                    <DataState keadaan="memuat" />
                ) : penduduk.data.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={adaFilter ? 'Tidak ada penduduk yang cocok' : 'Belum ada data penduduk'}
                        keterangan={
                            adaFilter
                                ? 'Ubah kata pencarian atau atur ulang filter untuk melihat data lain.'
                                : izin.tambah
                                  ? 'Tambahkan penduduk pertama untuk mulai mengisi data desa.'
                                  : 'Data penduduk belum diisi. Minta operator berizin tambah untuk mengisinya.'
                        }
                        aksi={
                            adaFilter ? (
                                <Button type="button" variant="outline" onClick={aturUlang}>
                                    Atur Ulang Filter
                                </Button>
                            ) : izin.tambah ? (
                                <Link href="/penduduk/tambah" className={buttonVariants()}>
                                    Tambah Penduduk
                                </Link>
                            ) : undefined
                        }
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Nama</TableHead>
                                <TableHead>NIK</TableHead>
                                <TableHead>Lahir</TableHead>
                                <TableHead>Hubungan Keluarga</TableHead>
                                <TableHead>Wilayah</TableHead>
                                <TableHead>Status</TableHead>
                                <TableHead className="text-right">Aksi</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {penduduk.data.map((baris) => (
                                <TableRow key={baris.id}>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={`/penduduk/${baris.id}`}
                                            className="underline-offset-4 hover:underline"
                                        >
                                            {baris.nama}
                                        </Link>
                                        <span className="block text-sm font-normal text-muted-foreground">
                                            {baris.jenis_kelamin === 'L'
                                                ? 'Laki-laki'
                                                : 'Perempuan'}
                                            {baris.domisili_luar
                                                ? ', domisili luar desa'
                                                : ''}
                                        </span>
                                    </TableCell>
                                    <TableCell>{baris.nik_masked ?? '-'}</TableCell>
                                    <TableCell>
                                        {formatTanggal(baris.tanggal_lahir)}
                                    </TableCell>
                                    <TableCell>
                                        {baris.hubungan_keluarga ?? '-'}
                                    </TableCell>
                                    <TableCell>
                                        {baris.dusun ?? '-'}
                                        <span className="block text-sm text-muted-foreground">
                                            RW {baris.rw ?? '-'}, RT {baris.rt ?? '-'}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <Badge
                                            variant={
                                                baris.status_aktif === 'aktif'
                                                    ? 'secondary'
                                                    : 'outline'
                                            }
                                        >
                                            {LABEL_STATUS_AKTIF[baris.status_aktif] ??
                                                baris.status_aktif}
                                        </Badge>
                                        <span className="mt-1 block text-sm text-muted-foreground">
                                            {baris.status_domisili ?? '-'}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap justify-end gap-1">
                                            <Link
                                                href={`/penduduk/${baris.id}`}
                                                className={buttonVariants({
                                                    variant: 'outline',
                                                    size: 'sm',
                                                })}
                                            >
                                                Detail
                                            </Link>
                                            {izin.ubah && (
                                                <Link
                                                    href={`/penduduk/${baris.id}/ubah`}
                                                    className={buttonVariants({
                                                        variant: 'outline',
                                                        size: 'sm',
                                                    })}
                                                >
                                                    Ubah
                                                </Link>
                                            )}
                                            {izin.hapus && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                                    onClick={() => {
                                                        setGalatHapus(undefined);
                                                        setTargetHapus(baris);
                                                    }}
                                                >
                                                    Hapus
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </div>

            {penduduk.total > 0 && (
                <p className="mt-4 text-sm text-muted-foreground">
                    Menampilkan {penduduk.data.length} dari {penduduk.total}{' '}
                    penduduk, halaman {penduduk.current_page} dari{' '}
                    {penduduk.last_page}.
                </p>
            )}
            <PaginationDariLaravel links={penduduk.links} className="mt-2" />

            <DialogHapus
                terbuka={targetHapus !== null}
                judul={`Hapus data ${targetHapus?.nama ?? 'penduduk'}?`}
                keterangan="Data dihapus lunak dan tetap tercatat di audit log. Kepala keluarga tidak dapat dihapus sebelum kepalanya diganti."
                memproses={menghapus}
                galat={galatHapus}
                onTutup={() => setTargetHapus(null)}
                onHapus={hapus}
            />
        </AdminLayout>
    );
}
