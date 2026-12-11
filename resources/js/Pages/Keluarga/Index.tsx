import { Head, Link, router, usePage } from '@inertiajs/react';
import { EyeIcon, PencilIcon, PrinterIcon, Trash2Icon } from 'lucide-react';
import { useState } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import { DialogHapus } from '@/components/dialog-hapus';
import {
    FilterBar,
    FilterCari,
    FilterReset,
} from '@/components/filter-bar';
import { PilihanWilayah } from '@/components/kolom-form';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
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
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { formatTanggal, type Dusun, type Halaman } from '@/lib/tipe-data';
import { useFilterLangsung } from '@/lib/use-filter-langsung';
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
    cari: string;
    cari_label: string;
    dusun_id: string;
    rw_id: string;
    rt_id: string;
}

interface KeluargaProps {
    keluarga: Halaman<BarisKeluarga>;
    filter: Filter;
    cari_kedaluwarsa: boolean;
    wilayah: Dusun[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

export default function Index() {
    const { keluarga, filter, cari_kedaluwarsa, wilayah, izin, flash } =
        usePage<PropsBersama & KeluargaProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);
    const [targetHapus, setTargetHapus] = useState<BarisKeluarga | null>(null);
    const [menghapus, setMenghapus] = useState(false);
    const [galatHapus, setGalatHapus] = useState<string | undefined>();

    const adaFilter =
        cari_kedaluwarsa ||
        Object.values(filter).some((nilai) => nilai !== '');

    function muat(parameter: Filter) {
        setGalatMuat(false);
        const { cari_label: _label, ...isi } = parameter;
        const pilihan = {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setMemuat(true),
            onError: () => setGalatMuat(true),
            onFinish: () => setMemuat(false),
        };
        // Nomor KK lengkap dikirim lewat POST agar tidak masuk
        // URL; sesudahnya kotak cari dikosongkan dan hasil
        // ditandai label tersamar dari server.
        if (/^\d{16}$/.test(parameter.q.trim())) {
            router.post('/admin/keluarga/cari', { ...isi, cari: '' }, {
                ...pilihan,
                onSuccess: () =>
                    setCari((sebelum) => ({ ...sebelum, q: '' })),
            });
            return;
        }
        router.get(
            '/admin/keluarga',
            { ...isi, cari: parameter.q === '' ? parameter.cari : '' },
            pilihan,
        );
    }

    function hapusCariNomor() {
        const berikut = { ...cari, q: '', cari: '', cari_label: '' };
        setCari(berikut);
        muat(berikut);
    }

    const { ubahFilter, ubahFilterBanyak } = useFilterLangsung(
        cari,
        setCari,
        filter,
        muat,
    );

    function aturUlang() {
        setCari({
            q: '', cari: '', cari_label: '',
            dusun_id: '', rw_id: '', rt_id: '',
        });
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

    const parameterCetak = new URLSearchParams(
        Object.entries(filter).filter(
            ([kunci, nilai]) => nilai !== '' && kunci !== 'cari_label',
        ),
    ).toString();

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
                <div className="flex flex-wrap gap-2">
                    <Link
                        href={`/admin/keluarga/cetak${parameterCetak ? `?${parameterCetak}` : ''}`}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        <PrinterIcon aria-hidden="true" />
                        Cetak
                    </Link>
                    {izin.tambah && (
                        <Link href="/admin/keluarga/tambah" className={buttonVariants()}>
                            Tambah Keluarga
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
                    label="Cari nomor KK lengkap, kepala, atau alamat"
                    value={cari.q}
                    placeholder="Cari kepala/alamat, atau nomor KK lengkap 16 digit…"
                    onChange={(nilai) => ubahFilter('q', nilai)}
                />
                <PilihanWilayah
                    ringkas
                    wilayah={wilayah}
                    nilai={cari}
                    galat={{}}
                    awalanId="filter-"
                    onUbah={(nilai) => ubahFilterBanyak(nilai)}
                />
                {adaFilter && <FilterReset onClick={aturUlang} />}
            </FilterBar>

            {cari_kedaluwarsa && (
                <p
                    role="alert"
                    className="mt-3 flex flex-wrap items-center gap-2 text-sm text-destructive"
                >
                    Pencarian nomor sudah kedaluwarsa. Cari ulang
                    nomornya untuk melihat hasil.
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={aturUlang}
                    >
                        Atur Ulang Filter
                    </Button>
                </p>
            )}

            {filter.cari_label && (
                <p className="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                    Hasil pencarian nomor KK {filter.cari_label}.
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={hapusCariNomor}
                    >
                        Hapus pencarian nomor
                    </Button>
                </p>
            )}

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
                            cari_kedaluwarsa
                                ? 'Pencarian nomor sudah kedaluwarsa. Cari ulang nomornya untuk melihat hasil.'
                                : adaFilter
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
                                        <AksiBaris>
                                            <TombolAksiBaris
                                                label={`Detail keluarga ${baris.kepala ?? 'belum ditentukan'}`}
                                                ikon={EyeIcon}
                                                href={`/admin/keluarga/${baris.id}`}
                                            />
                                            {izin.ubah && (
                                                <TombolAksiBaris
                                                    label={`Ubah keluarga ${baris.kepala ?? 'belum ditentukan'}`}
                                                    ikon={PencilIcon}
                                                    href={`/admin/keluarga/${baris.id}/ubah`}
                                                />
                                            )}
                                            {izin.hapus && (
                                                <TombolAksiBaris
                                                    label={`Hapus keluarga ${baris.kepala ?? 'belum ditentukan'}`}
                                                    ikon={Trash2Icon}
                                                    variant="destructive-outline"
                                                    onClick={() => {
                                                        setGalatHapus(undefined);
                                                        setTargetHapus(baris);
                                                    }}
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
