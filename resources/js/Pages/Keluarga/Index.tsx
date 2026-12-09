import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import { DialogHapus } from '@/components/dialog-hapus';
import { Kolom, PilihanWilayah } from '@/components/kolom-form';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
import { Input } from '@/components/ui/input';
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
import { formatTanggal, type Dusun, type Halaman } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface BarisKeluarga {
    id: number;
    nomor_kk_masked: string | null;
    kepala: string | null;
    alamat: string | null;
    jumlah_anggota: number;
    domisili_luar: boolean;
    dusun: string | null;
    rw: string | null;
    rt: string | null;
    tanpa_kepala_sejak: string | null;
    versi: number;
}

interface Filter {
    q: string;
    dusun_id: string;
    rw_id: string;
    rt_id: string;
}

interface KeluargaProps {
    keluarga: Halaman<BarisKeluarga>;
    filter: Filter;
    wilayah: Dusun[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

export default function Index() {
    const { keluarga, filter, wilayah, izin, flash } =
        usePage<PropsBersama & KeluargaProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);
    const [targetHapus, setTargetHapus] = useState<BarisKeluarga | null>(null);
    const [menghapus, setMenghapus] = useState(false);
    const [galatHapus, setGalatHapus] = useState<string | undefined>();

    const adaFilter = Object.values(filter).some((nilai) => nilai !== '');

    function terapkan(event: FormEvent) {
        event.preventDefault();
        setGalatMuat(false);
        router.get('/admin/keluarga', { ...cari }, {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setMemuat(true),
            onError: () => setGalatMuat(true),
            onFinish: () => setMemuat(false),
        });
    }

    function aturUlang() {
        setCari({ q: '', dusun_id: '', rw_id: '', rt_id: '' });
        router.get('/admin/keluarga', {}, {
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
        router.delete(`/admin/keluarga/${targetHapus.id}`, {
            data: { alasan_hapus: alasan, versi: targetHapus.versi },
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success('Data keluarga berhasil dihapus.');
            },
            onError: (galat) =>
                setGalatHapus(
                    galat.keluarga ?? galat.versi ?? galat.alasan_hapus ??
                        'Data keluarga tidak dapat dihapus.',
                ),
            onFinish: () => setMenghapus(false),
        });
    }

    return (
        <AdminLayout judul="Keluarga">
            <Head title="Keluarga" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Keluarga
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Kartu keluarga dan anggotanya. Nomor KK tersamar di
                        daftar ini dan hanya tampil utuh pada halaman detail.
                    </p>
                </div>
                {izin.tambah && (
                    <Link href="/admin/keluarga/tambah" className={buttonVariants()}>
                        Tambah Keluarga
                    </Link>
                )}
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
                <Kolom
                    id="q"
                    label="Cari nomor KK, kepala, atau alamat"
                    className="sm:col-span-2 lg:col-span-1"
                >
                    <Input
                        id="q"
                        value={cari.q}
                        onChange={(e) => setCari({ ...cari, q: e.target.value })}
                        placeholder="Nama kepala, alamat, atau nomor KK"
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
                    <DataState keadaan="galat" onCobaLagi={() => router.reload()} />
                ) : memuat ? (
                    <DataState keadaan="memuat" />
                ) : keluarga.data.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            adaFilter
                                ? 'Tidak ada keluarga yang cocok'
                                : 'Belum ada data keluarga'
                        }
                        keterangan={
                            adaFilter
                                ? 'Ubah kata pencarian atau atur ulang filter untuk melihat data lain.'
                                : izin.tambah
                                  ? 'Tambahkan keluarga pertama, lalu pilih anggotanya dari data penduduk.'
                                  : 'Data keluarga belum diisi. Minta operator berizin tambah untuk mengisinya.'
                        }
                        aksi={
                            adaFilter ? (
                                <Button type="button" variant="outline" onClick={aturUlang}>
                                    Atur Ulang Filter
                                </Button>
                            ) : izin.tambah ? (
                                <Link href="/admin/keluarga/tambah" className={buttonVariants()}>
                                    Tambah Keluarga
                                </Link>
                            ) : undefined
                        }
                    />
                ) : (
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Kepala Keluarga</TableHead>
                                <TableHead>Nomor KK</TableHead>
                                <TableHead>Alamat</TableHead>
                                <TableHead>Wilayah</TableHead>
                                <TableHead>Anggota</TableHead>
                                <TableHead className="text-right">Aksi</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {keluarga.data.map((baris) => (
                                <TableRow key={baris.id}>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={`/admin/keluarga/${baris.id}`}
                                            className="text-primary underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
                                        >
                                            {baris.kepala ?? 'Belum ditentukan'}
                                        </Link>
                                        {baris.tanpa_kepala_sejak && (
                                            <Badge
                                                variant="destructive"
                                                className="ml-2"
                                            >
                                                Tanpa kepala sejak{' '}
                                                {formatTanggal(
                                                    baris.tanpa_kepala_sejak,
                                                )}
                                            </Badge>
                                        )}
                                        {baris.domisili_luar && (
                                            <Badge variant="outline" className="ml-2">
                                                Domisili luar desa
                                            </Badge>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {baris.nomor_kk_masked ?? 'Tanpa nomor KK'}
                                    </TableCell>
                                    <TableCell className="max-w-64 whitespace-normal">
                                        {baris.alamat ?? '-'}
                                    </TableCell>
                                    <TableCell>
                                        {baris.dusun ?? '-'}
                                        <span className="block text-sm text-muted-foreground">
                                            RW {baris.rw ?? '-'}, RT {baris.rt ?? '-'}
                                        </span>
                                    </TableCell>
                                    <TableCell>{baris.jumlah_anggota} orang</TableCell>
                                    <TableCell>
                                        <div className="flex flex-wrap justify-end gap-1">
                                            <Link
                                                href={`/admin/keluarga/${baris.id}`}
                                                className={buttonVariants({
                                                    variant: 'outline',
                                                    size: 'sm',
                                                })}
                                            >
                                                Detail
                                            </Link>
                                            {izin.ubah && (
                                                <Link
                                                    href={`/admin/keluarga/${baris.id}/ubah`}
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
                                                    variant="destructive-outline"
                                                    size="sm"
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

            {keluarga.total > 0 && (
                <p className="mt-4 text-sm text-muted-foreground">
                    Menampilkan {keluarga.data.length} dari {keluarga.total}{' '}
                    keluarga, halaman {keluarga.current_page} dari{' '}
                    {keluarga.last_page}.
                </p>
            )}
            <PaginationDariLaravel links={keluarga.links} className="mt-2" />

            <DialogHapus
                terbuka={targetHapus !== null}
                judul="Hapus data keluarga ini?"
                keterangan="Data dihapus lunak dan tetap tercatat di audit log. Keluarga yang masih memiliki anggota tidak dapat dihapus."
                memproses={menghapus}
                galat={galatHapus}
                onTutup={() => setTargetHapus(null)}
                onHapus={hapus}
            />
        </AdminLayout>
    );
}
