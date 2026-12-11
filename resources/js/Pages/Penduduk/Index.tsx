import { Head, Link, router, usePage } from '@inertiajs/react';
import { EyeIcon, PencilIcon, PrinterIcon, Trash2Icon } from 'lucide-react';
import { useState } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import { DialogHapus } from '@/components/dialog-hapus';
import {
    FilterBar,
    FilterCari,
    FilterPilih,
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
import {
    formatTanggal,
    LABEL_STATUS_AKTIF,
    type Dusun,
    type Halaman,
    type Kategori,
} from '@/lib/tipe-data';
import { useFilterLangsung } from '@/lib/use-filter-langsung';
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
    cari: string;
    cari_label: string;
    dusun_id: string;
    rw_id: string;
    rt_id: string;
    status_domisili_id: string;
    status_aktif: string;
}

interface PendudukProps {
    penduduk: Halaman<BarisPenduduk>;
    filter: Filter;
    cari_kedaluwarsa: boolean;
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
    const {
        penduduk,
        filter,
        cari_kedaluwarsa,
        wilayah,
        kategori,
        izin,
        flash,
    } =
        usePage<PropsBersama & PendudukProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);
    const [targetHapus, setTargetHapus] = useState<BarisPenduduk | null>(null);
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
        // NIK lengkap dikirim lewat POST agar tidak masuk URL;
        // sesudahnya kotak cari dikosongkan dan hasil ditandai
        // label tersamar dari server.
        if (/^\d{16}$/.test(parameter.q.trim())) {
            router.post('/admin/penduduk/cari', { ...isi, cari: '' }, {
                ...pilihan,
                onSuccess: () =>
                    setCari((sebelum) => ({ ...sebelum, q: '' })),
            });
            return;
        }
        router.get(
            '/admin/penduduk',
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
        const kosong: Filter = {
            q: '', cari: '', cari_label: '', dusun_id: '', rw_id: '',
            rt_id: '', status_domisili_id: '', status_aktif: '',
        };
        setCari(kosong);
        router.get('/admin/penduduk', {}, {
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
        router.delete(`/admin/penduduk/${targetHapus.id}`, {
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
        Object.entries(filter).filter(
            ([kunci, nilai]) => nilai !== '' && kunci !== 'cari_label',
        ),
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
                    <Link
                        href={`/admin/penduduk/cetak${parameterEkspor ? `?${parameterEkspor}` : ''}`}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        <PrinterIcon aria-hidden="true" />
                        Cetak
                    </Link>
                    {izin.ekspor && (
                        <a
                            href={`/admin/penduduk/ekspor${parameterEkspor ? `?${parameterEkspor}` : ''}`}
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Ekspor CSV
                        </a>
                    )}
                    {izin.import && (
                        <Link
                            href="/admin/penduduk/import"
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Import Excel
                        </Link>
                    )}
                    {izin.tambah && (
                        <Link href="/admin/penduduk/tambah" className={buttonVariants()}>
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

            <FilterBar className="mt-6">
                <FilterCari
                    id="q"
                    label="Cari nama atau NIK lengkap"
                    value={cari.q}
                    placeholder="Cari nama, atau NIK lengkap 16 digit…"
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
                <FilterPilih
                    id="status_domisili_id"
                    label="Status domisili"
                    value={cari.status_domisili_id}
                    onChange={(nilai) =>
                        ubahFilter('status_domisili_id', nilai)
                    }
                >
                    <option value="">Semua domisili</option>
                    {(kategori.status_domisili ?? []).map((item) => (
                        <option key={item.id} value={item.id}>
                            {item.nama}
                        </option>
                    ))}
                </FilterPilih>
                <FilterPilih
                    id="status_aktif"
                    label="Status aktif"
                    value={cari.status_aktif}
                    onChange={(nilai) => ubahFilter('status_aktif', nilai)}
                >
                    <option value="">Semua status</option>
                    {Object.entries(LABEL_STATUS_AKTIF).map(([nilai, label]) => (
                        <option key={nilai} value={nilai}>
                            {label}
                        </option>
                    ))}
                </FilterPilih>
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
                    Hasil pencarian NIK {filter.cari_label}.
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
                            cari_kedaluwarsa
                                ? 'Pencarian nomor sudah kedaluwarsa. Cari ulang nomornya untuk melihat hasil.'
                                : adaFilter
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
                                <Link href="/admin/penduduk/tambah" className={buttonVariants()}>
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
                                            href={`/admin/penduduk/${baris.id}`}
                                            className="text-primary underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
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
                                                    ? 'sukses'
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
                                        <AksiBaris>
                                            <TombolAksiBaris
                                                label={`Detail penduduk ${baris.nama}`}
                                                ikon={EyeIcon}
                                                href={`/admin/penduduk/${baris.id}`}
                                            />
                                            {izin.ubah && (
                                                <TombolAksiBaris
                                                    label={`Ubah penduduk ${baris.nama}`}
                                                    ikon={PencilIcon}
                                                    href={`/admin/penduduk/${baris.id}/ubah`}
                                                />
                                            )}
                                            {izin.hapus && (
                                                <TombolAksiBaris
                                                    label={`Hapus penduduk ${baris.nama}`}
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
