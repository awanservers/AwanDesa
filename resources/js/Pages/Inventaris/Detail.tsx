import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, PencilIcon } from 'lucide-react';
import { useState, type FormEvent, type ReactNode } from 'react';

import {
    BadgeKondisiAset,
    BadgeStatusAset,
    BadgeTerlambat,
} from '@/components/badge-aset';
import { Kolom } from '@/components/kolom-form';
import { buttonVariants, Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import { formatRupiah, formatTanggal } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface DetailAset {
    id: number;
    kode: string;
    nama: string;
    kategori_label: string;
    pencatatan: string;
    pencatatan_label: string;
    jumlah: number;
    satuan: string;
    kondisi: string;
    kondisi_label: string;
    lokasi: string | null;
    penanggung_jawab: string | null;
    tahun_perolehan: number | null;
    sumber_perolehan: string | null;
    nilai_perolehan: number;
    keterangan: string | null;
    status: string;
    status_label: string;
    alasan_penghapusan: string | null;
    tanggal_penghapusan: string | null;
    foto_url: string | null;
    dipinjam: boolean;
    jumlah_dipinjam: number;
    jumlah_tersedia: number;
    pinjam_terlambat: boolean;
    peminjaman: Peminjaman[];
}

interface Peminjaman {
    id: number;
    nama_peminjam: string;
    nomor_hp: string | null;
    jumlah: number;
    tanggal_pinjam: string;
    tanggal_rencana_kembali: string;
    tanggal_kembali: string | null;
    kondisi_kembali_label: string | null;
    keperluan: string | null;
    catatan_kembali: string | null;
    masih_dipinjam: boolean;
    terlambat: boolean;
}

interface Pilihan {
    nilai: string;
    label: string;
}

interface DetailProps {
    aset: DetailAset;
    kondisi: Pilihan[];
    izin: { lihat: boolean; tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

const KELAS_TEXTAREA =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive disabled:cursor-not-allowed disabled:opacity-60 md:text-sm dark:bg-input/30';

/*
 * Tanggal hari ini menurut jam lokal perangkat petugas
 * (YYYY-MM-DD). toISOString() memakai UTC, jadi pagi hari di
 * Indonesia tanggalnya masih kemarin.
 */
function tanggalLokalHariIni(): string {
    const kini = new Date();
    const bulan = String(kini.getMonth() + 1).padStart(2, '0');
    const tanggal = String(kini.getDate()).padStart(2, '0');

    return `${kini.getFullYear()}-${bulan}-${tanggal}`;
}

function BarisInfo({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="min-w-0">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{children}</dd>
        </div>
    );
}

function FormKembalikan({
    asetId,
    pinjam,
    kondisi,
    satuan,
}: {
    asetId: number;
    pinjam: Peminjaman;
    kondisi: Pilihan[];
    satuan: string;
}) {
    const [tampil, setTampil] = useState(false);
    const form = useForm({
        tanggal_kembali: tanggalLokalHariIni(),
        kondisi_kembali: 'baik',
        catatan_kembali: '',
    });

    if (!tampil) {
        return (
            <Button
                type="button"
                size="sm"
                variant="outline"
                onClick={() => setTampil(true)}
            >
                Kembalikan
            </Button>
        );
    }

    return (
        <form
            className="mt-3 grid gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.post(
                    `/admin/inventaris/${asetId}/peminjaman/${pinjam.id}/kembalikan`,
                    {
                        preserveScroll: true,
                        onSuccess: () => setTampil(false),
                    },
                );
            }}
        >
            <p className="text-sm text-muted-foreground">
                {`Mencatat pengembalian ${pinjam.jumlah} ${satuan} dari ${pinjam.nama_peminjam}.`}
            </p>
            <Kolom
                id={`tanggal_kembali_${pinjam.id}`}
                label="Tanggal kembali"
                galat={form.errors.tanggal_kembali}
            >
                <Input
                    id={`tanggal_kembali_${pinjam.id}`}
                    type="date"
                    min={pinjam.tanggal_pinjam}
                    max={tanggalLokalHariIni()}
                    value={form.data.tanggal_kembali}
                    onChange={(e) =>
                        form.setData('tanggal_kembali', e.target.value)
                    }
                />
            </Kolom>
            <Kolom
                id={`kondisi_kembali_${pinjam.id}`}
                label="Kondisi saat kembali"
                galat={form.errors.kondisi_kembali}
            >
                <NativeSelect
                    id={`kondisi_kembali_${pinjam.id}`}
                    value={form.data.kondisi_kembali}
                    onChange={(e) =>
                        form.setData('kondisi_kembali', e.target.value)
                    }
                >
                    {kondisi.map((item) => (
                        <option key={item.nilai} value={item.nilai}>
                            {item.label}
                        </option>
                    ))}
                </NativeSelect>
            </Kolom>
            <Kolom
                id={`catatan_kembali_${pinjam.id}`}
                label="Catatan pengembalian (opsional)"
                galat={form.errors.catatan_kembali}
            >
                <Input
                    id={`catatan_kembali_${pinjam.id}`}
                    value={form.data.catatan_kembali}
                    maxLength={500}
                    placeholder="Misalnya kembali lengkap."
                    onChange={(e) =>
                        form.setData('catatan_kembali', e.target.value)
                    }
                />
            </Kolom>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" size="sm" disabled={form.processing}>
                    {form.processing ? 'Mencatat…' : 'Catat Pengembalian'}
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    disabled={form.processing}
                    onClick={() => setTampil(false)}
                >
                    Batal
                </Button>
            </div>
        </form>
    );
}

/*
 * Detail aset inventaris: data lengkap dan foto privat, aksi ubah
 * dan menghapuskan (alasan + tanggal) berizin inventaris.ubah,
 * hapus permanen berizin inventaris.hapus. Aset yang dihapuskan
 * catatannya tetap ada untuk audit.
 */
export default function Detail() {
    const { aset, kondisi, izin, flash } =
        usePage<PropsBersama & DetailProps>().props;

    const formHapuskan = useForm({
        alasan_penghapusan: '',
        tanggal_penghapusan: tanggalLokalHariIni(),
    });
    const [tampilHapuskan, setTampilHapuskan] = useState(false);
    const [tampilPinjam, setTampilPinjam] = useState(false);
    const formPinjam = useForm({
        nama_peminjam: '',
        nomor_hp: '',
        jumlah: 1,
        tanggal_pinjam: tanggalLokalHariIni(),
        tanggal_rencana_kembali: tanggalLokalHariIni(),
        keperluan: '',
    });
    const [konfirmasiHapus, setKonfirmasiHapus] = useState(false);
    const [menghapus, setMenghapus] = useState(false);
    const [konfirmasiPulih, setKonfirmasiPulih] = useState(false);
    const [memulihkan, setMemulihkan] = useState(false);
    const [galatPulih, setGalatPulih] = useState<string | undefined>();
    const [galatHapus, setGalatHapus] = useState<string | undefined>();

    function hapuskan(event: FormEvent) {
        event.preventDefault();
        formHapuskan.post(`/admin/inventaris/${aset.id}/hapuskan`, {
            preserveScroll: true,
            onSuccess: () => setTampilHapuskan(false),
        });
    }

    function pinjamkan(event: FormEvent) {
        event.preventDefault();
        formPinjam.post(`/admin/inventaris/${aset.id}/pinjamkan`, {
            preserveScroll: true,
            onSuccess: () => {
                setTampilPinjam(false);
                formPinjam.reset();
            },
        });
    }

    function hapusPermanen() {
        setGalatHapus(undefined);
        router.delete(`/admin/inventaris/${aset.id}`, {
            preserveScroll: true,
            onStart: () => setMenghapus(true),
            onError: (galatBaru) =>
                setGalatHapus(
                    galatBaru.aset ??
                        'Aset tidak dapat dihapus permanen.',
                ),
            onFinish: () => setMenghapus(false),
        });
    }

    function pulihkan() {
        setGalatPulih(undefined);
        router.post(
            `/admin/inventaris/${aset.id}/pulihkan`,
            {},
            {
                preserveScroll: true,
                onStart: () => setMemulihkan(true),
                onSuccess: () => setKonfirmasiPulih(false),
                onError: (galatBaru) =>
                    setGalatPulih(
                        galatBaru.aset ?? 'Aset tidak dapat dipulihkan.',
                    ),
                onFinish: () => setMemulihkan(false),
            },
        );
    }

    const aktif = aset.status === 'aktif';

    return (
        <AdminLayout judul="Detail Aset">
            <Head title={`${aset.kode} ${aset.nama}`} />

            <Link
                href="/admin/inventaris"
                className={buttonVariants({ variant: 'ghost', size: 'sm' })}
            >
                <ArrowLeftIcon className="size-4" aria-hidden="true" />
                Kembali ke daftar aset
            </Link>

            <div className="mt-3 flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                        {aset.nama}
                    </h1>
                    <p className="mt-2 text-muted-foreground tabular-nums">
                        {`Kode ${aset.kode} · ${aset.kategori_label} · ${aset.jumlah} ${aset.satuan}`}
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <BadgeKondisiAset
                        kondisi={aset.kondisi}
                        label={aset.kondisi_label}
                    />
                    <BadgeStatusAset
                        status={aset.dipinjam ? 'dipinjam' : aset.status}
                        label={aset.dipinjam ? 'Dipinjam' : aset.status_label}
                    />
                    {aset.pinjam_terlambat && <BadgeTerlambat />}
                    {izin.ubah && (
                        <Link
                            href={`/admin/inventaris/${aset.id}/ubah`}
                            className={buttonVariants({ size: 'sm' })}
                        >
                            <PencilIcon className="size-4" aria-hidden="true" />
                            Ubah Aset
                        </Link>
                    )}
                    <Link
                        href={`/admin/inventaris/${aset.id}/label`}
                        className={buttonVariants({
                            variant: 'outline',
                            size: 'sm',
                        })}
                    >
                        Label QR
                    </Link>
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

            {!aktif && (
                <section
                    aria-labelledby="penghapusan-aset"
                    className="mt-4 rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                >
                    <h2
                        id="penghapusan-aset"
                        className="text-base font-semibold"
                    >
                        Aset sudah dihapuskan
                    </h2>
                    <p className="mt-2 leading-relaxed">
                        {aset.alasan_penghapusan ?? '-'}
                    </p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {`Tanggal penghapusan: ${formatTanggal(aset.tanggal_penghapusan)}. Catatan aset tetap disimpan untuk audit dan tidak masuk ringkasan aset aktif.`}
                    </p>
                    {izin.ubah &&
                        (konfirmasiPulih ? (
                            <div className="mt-3 grid gap-2">
                                <p className="text-sm font-medium">
                                    {`Pulihkan aset ${aset.kode} ke daftar aktif? Alasan dan tanggal penghapusan lama tetap tercatat di riwayat aktivitas.`}
                                </p>
                                {galatPulih && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {galatPulih}
                                    </p>
                                )}
                                <div className="flex flex-wrap gap-2">
                                    <Button
                                        type="button"
                                        disabled={memulihkan}
                                        onClick={pulihkan}
                                    >
                                        {memulihkan
                                            ? 'Memulihkan…'
                                            : 'Ya, Pulihkan Aset'}
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        disabled={memulihkan}
                                        onClick={() =>
                                            setKonfirmasiPulih(false)
                                        }
                                    >
                                        Batal
                                    </Button>
                                </div>
                            </div>
                        ) : (
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-3"
                                onClick={() => setKonfirmasiPulih(true)}
                            >
                                Pulihkan Aset
                            </Button>
                        ))}
                </section>
            )}

            <div className="mt-6 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <section
                    aria-labelledby="data-aset"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                >
                    <h2 id="data-aset" className="text-base font-semibold">
                        Data aset
                    </h2>
                    <dl className="mt-3 grid gap-3 text-sm sm:grid-cols-2">
                        <BarisInfo label="Kode aset">{aset.kode}</BarisInfo>
                        <BarisInfo label="Kategori">
                            {aset.kategori_label}
                        </BarisInfo>
                        <BarisInfo label="Pencatatan">
                            {aset.pencatatan_label}
                        </BarisInfo>
                        <BarisInfo label="Jumlah">
                            {`${aset.jumlah} ${aset.satuan}`}
                        </BarisInfo>
                        <BarisInfo label="Kondisi">
                            {aset.kondisi_label}
                        </BarisInfo>
                        <BarisInfo label="Lokasi">
                            {aset.lokasi ?? '-'}
                        </BarisInfo>
                        <BarisInfo label="Penanggung jawab">
                            {aset.penanggung_jawab ?? '-'}
                        </BarisInfo>
                        <BarisInfo label="Tahun perolehan">
                            {aset.tahun_perolehan ?? '-'}
                        </BarisInfo>
                        <BarisInfo label="Sumber perolehan">
                            {aset.sumber_perolehan ?? '-'}
                        </BarisInfo>
                        <BarisInfo label="Nilai perolehan (harga saat diperoleh, bukan nilai sekarang)">
                            <span className="text-sm font-normal text-muted-foreground tabular-nums">
                                {`${formatRupiah(aset.nilai_perolehan)}${aset.jumlah > 1 ? ` total ${aset.jumlah} ${aset.satuan}, per unit ${formatRupiah(Math.round(aset.nilai_perolehan / aset.jumlah))}` : ''}`}
                            </span>
                        </BarisInfo>
                        <BarisInfo label="Status">
                            {aset.dipinjam
                                ? `Dipinjam ${aset.jumlah_dipinjam} ${aset.satuan}, tersedia ${aset.jumlah_tersedia} ${aset.satuan}`
                                : aset.status_label}
                        </BarisInfo>
                    </dl>
                    {aset.keterangan && (
                        <div className="mt-4 border-t border-border pt-4">
                            <h3 className="text-sm font-semibold">
                                Keterangan
                            </h3>
                            <p className="mt-2 leading-relaxed whitespace-pre-wrap break-words">
                                {aset.keterangan}
                            </p>
                        </div>
                    )}

                    {aset.foto_url && (
                        <figure className="mt-5">
                            <a
                                href={aset.foto_url}
                                target="_blank"
                                rel="noreferrer"
                                className="block overflow-hidden rounded-lg border border-border"
                                aria-label="Buka foto aset ukuran penuh"
                            >
                                <img
                                    src={aset.foto_url}
                                    alt={`Foto aset ${aset.nama}`}
                                    width={1200}
                                    height={900}
                                    className="aspect-[4/3] w-full object-cover"
                                />
                            </a>
                            <figcaption className="mt-2 text-sm text-muted-foreground">
                                Foto aset disimpan privat, hanya petugas
                                berizin yang dapat membukanya. Ketuk untuk
                                ukuran penuh.
                            </figcaption>
                        </figure>
                    )}
                </section>

                <div className="grid gap-4">
                    {izin.ubah && aktif && (
                        <section
                            aria-labelledby="pinjamkan-aset"
                            className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                        >
                            <h2
                                id="pinjamkan-aset"
                                className="text-base font-semibold"
                            >
                                Pinjamkan aset
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {aset.jumlah_tersedia > 0
                                    ? `Tersedia ${aset.jumlah_tersedia} ${aset.satuan} untuk dipinjam warga. Peminjaman tercatat nama, tanggal, dan rencana kembali.`
                                    : 'Semua unit sedang dipinjam dan belum kembali.'}
                            </p>
                            {tampilPinjam ? (
                                <form
                                    onSubmit={pinjamkan}
                                    className="mt-3 grid gap-4"
                                >
                                    <Kolom
                                        id="nama_peminjam"
                                        label="Nama peminjam"
                                        galat={formPinjam.errors.nama_peminjam}
                                    >
                                        <Input
                                            id="nama_peminjam"
                                            value={formPinjam.data.nama_peminjam}
                                            maxLength={100}
                                            placeholder="Nama warga peminjam"
                                            onChange={(e) =>
                                                formPinjam.setData(
                                                    'nama_peminjam',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Kolom>
                                    <Kolom
                                        id="nomor_hp"
                                        label="Nomor HP peminjam (opsional)"
                                        galat={formPinjam.errors.nomor_hp}
                                    >
                                        <Input
                                            id="nomor_hp"
                                            type="tel"
                                            value={formPinjam.data.nomor_hp}
                                            maxLength={20}
                                            placeholder="08xxxxxxxxxx"
                                            onChange={(e) =>
                                                formPinjam.setData(
                                                    'nomor_hp',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Kolom>
                                    <Kolom
                                        id="jumlah_pinjam"
                                        label={`Jumlah dipinjam (${aset.satuan})`}
                                        galat={formPinjam.errors.jumlah}
                                    >
                                        <Input
                                            id="jumlah_pinjam"
                                            type="number"
                                            min={1}
                                            max={aset.jumlah_tersedia}
                                            disabled={
                                                aset.pencatatan === 'satuan'
                                            }
                                            value={formPinjam.data.jumlah}
                                            onChange={(e) =>
                                                formPinjam.setData(
                                                    'jumlah',
                                                    Number(e.target.value),
                                                )
                                            }
                                        />
                                    </Kolom>
                                    <Kolom
                                        id="tanggal_pinjam"
                                        label="Tanggal pinjam"
                                        galat={formPinjam.errors.tanggal_pinjam}
                                    >
                                        <Input
                                            id="tanggal_pinjam"
                                            type="date"
                                            max={tanggalLokalHariIni()}
                                            value={formPinjam.data.tanggal_pinjam}
                                            onChange={(e) =>
                                                formPinjam.setData(
                                                    'tanggal_pinjam',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Kolom>
                                    <Kolom
                                        id="tanggal_rencana_kembali"
                                        label="Tanggal rencana kembali"
                                        galat={
                                            formPinjam.errors
                                                .tanggal_rencana_kembali
                                        }
                                    >
                                        <Input
                                            id="tanggal_rencana_kembali"
                                            type="date"
                                            min={formPinjam.data.tanggal_pinjam}
                                            value={
                                                formPinjam.data
                                                    .tanggal_rencana_kembali
                                            }
                                            onChange={(e) =>
                                                formPinjam.setData(
                                                    'tanggal_rencana_kembali',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Kolom>
                                    <Kolom
                                        id="keperluan"
                                        label="Keperluan"
                                        galat={formPinjam.errors.keperluan}
                                    >
                                        <textarea
                                            id="keperluan"
                                            rows={2}
                                            maxLength={500}
                                            value={formPinjam.data.keperluan}
                                            placeholder="Misalnya acara hajatan warga."
                                            onChange={(e) =>
                                                formPinjam.setData(
                                                    'keperluan',
                                                    e.target.value,
                                                )
                                            }
                                            className={KELAS_TEXTAREA}
                                        />
                                    </Kolom>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            disabled={formPinjam.processing}
                                        >
                                            {formPinjam.processing
                                                ? 'Mencatat…'
                                                : 'Catat Peminjaman'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={formPinjam.processing}
                                            onClick={() =>
                                                setTampilPinjam(false)
                                            }
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </form>
                            ) : (
                                <Button
                                    type="button"
                                    className="mt-3"
                                    disabled={aset.jumlah_tersedia === 0}
                                    onClick={() => setTampilPinjam(true)}
                                >
                                    Pinjamkan
                                </Button>
                            )}
                        </section>
                    )}

                    {izin.ubah && aktif && (
                        <section
                            aria-labelledby="hapuskan-aset"
                            className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                        >
                            <h2
                                id="hapuskan-aset"
                                className="text-base font-semibold"
                            >
                                Hapuskan aset
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Untuk aset rusak berat, hilang, atau sudah
                                tidak dipakai. Aset keluar dari daftar dan
                                ringkasan aktif, catatannya tetap ada
                                untuk audit.
                            </p>
                            {tampilHapuskan ? (
                                <form
                                    onSubmit={hapuskan}
                                    className="mt-3 grid gap-4"
                                >
                                    <Kolom
                                        id="alasan_penghapusan"
                                        label="Alasan penghapusan"
                                        galat={
                                            formHapuskan.errors
                                                .alasan_penghapusan
                                        }
                                    >
                                        <textarea
                                            id="alasan_penghapusan"
                                            rows={3}
                                            maxLength={1000}
                                            value={
                                                formHapuskan.data
                                                    .alasan_penghapusan
                                            }
                                            aria-invalid={Boolean(
                                                formHapuskan.errors
                                                    .alasan_penghapusan,
                                            )}
                                            aria-describedby={
                                                formHapuskan.errors
                                                    .alasan_penghapusan
                                                    ? 'galat-alasan_penghapusan'
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                formHapuskan.setData(
                                                    'alasan_penghapusan',
                                                    e.target.value,
                                                )
                                            }
                                            placeholder="Misalnya rusak berat dan tidak dapat diperbaiki."
                                            className={KELAS_TEXTAREA}
                                        />
                                    </Kolom>
                                    <Kolom
                                        id="tanggal_penghapusan"
                                        label="Tanggal penghapusan"
                                        galat={
                                            formHapuskan.errors
                                                .tanggal_penghapusan
                                        }
                                    >
                                        <Input
                                            id="tanggal_penghapusan"
                                            type="date"
                                            // Tidak sebelum tahun
                                            // perolehan (server juga
                                            // menolaknya).
                                            min={
                                                aset.tahun_perolehan
                                                    ? `${aset.tahun_perolehan}-01-01`
                                                    : undefined
                                            }
                                            max={tanggalLokalHariIni()}
                                            value={
                                                formHapuskan.data
                                                    .tanggal_penghapusan
                                            }
                                            aria-invalid={Boolean(
                                                formHapuskan.errors
                                                    .tanggal_penghapusan,
                                            )}
                                            aria-describedby={
                                                formHapuskan.errors
                                                    .tanggal_penghapusan
                                                    ? 'galat-tanggal_penghapusan'
                                                    : undefined
                                            }
                                            onChange={(e) =>
                                                formHapuskan.setData(
                                                    'tanggal_penghapusan',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Kolom>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="submit"
                                            variant="destructive"
                                            disabled={formHapuskan.processing}
                                        >
                                            {formHapuskan.processing
                                                ? 'Menghapuskan…'
                                                : 'Ya, Hapuskan Aset'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={formHapuskan.processing}
                                            onClick={() =>
                                                setTampilHapuskan(false)
                                            }
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </form>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="mt-3"
                                    onClick={() => setTampilHapuskan(true)}
                                >
                                    Hapuskan Aset
                                </Button>
                            )}
                        </section>
                    )}

                    {izin.hapus && (
                        <section
                            aria-labelledby="hapus-permanen-aset"
                            className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                        >
                            <h2
                                id="hapus-permanen-aset"
                                className="text-base font-semibold"
                            >
                                Hapus permanen
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {aktif
                                    ? 'Aset aktif tidak bisa dihapus permanen langsung. Hapuskan dulu dengan alasan dan tanggal penghapusan, baru hapus permanen dari catatan yang sudah dihapuskan.'
                                    : 'Hanya bila catatan memang salah dibuat. Aset dan fotonya dihapus permanen dan tercatat di audit log.'}
                            </p>
                            {galatHapus && (
                                <p
                                    role="alert"
                                    className="mt-2 text-sm text-destructive"
                                >
                                    {galatHapus}
                                </p>
                            )}
                            {aktif ? null : konfirmasiHapus ? (
                                <div className="mt-3 grid gap-2">
                                    <p className="text-sm font-medium">
                                        {`Yakin hapus permanen aset ${aset.kode}?`}
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            disabled={menghapus}
                                            onClick={hapusPermanen}
                                        >
                                            {menghapus
                                                ? 'Menghapus…'
                                                : 'Ya, Hapus Permanen'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={menghapus}
                                            onClick={() =>
                                                setKonfirmasiHapus(false)
                                            }
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </div>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="mt-3"
                                    onClick={() => setKonfirmasiHapus(true)}
                                >
                                    Hapus Permanen
                                </Button>
                            )}
                        </section>
                    )}
                </div>
            </div>

            <section
                aria-labelledby="riwayat-peminjaman"
                className="mt-4 rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
            >
                <h2
                    id="riwayat-peminjaman"
                    className="text-base font-semibold"
                >
                    Riwayat peminjaman
                </h2>
                {aset.peminjaman.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">
                        Aset ini belum pernah dipinjamkan.
                    </p>
                ) : (
                    <ul className="mt-3 divide-y divide-border">
                        {aset.peminjaman.map((pinjam) => (
                            <li key={pinjam.id} className="py-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-medium break-words">
                                        {pinjam.nama_peminjam}
                                    </span>
                                    <BadgeStatusAset
                                        status={
                                            pinjam.masih_dipinjam
                                                ? 'dipinjam'
                                                : 'aktif'
                                        }
                                        label={
                                            pinjam.masih_dipinjam
                                                ? 'Dipinjam'
                                                : 'Sudah kembali'
                                        }
                                    />
                                    {pinjam.terlambat && <BadgeTerlambat />}
                                </div>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {`${pinjam.jumlah} ${aset.satuan} · pinjam ${formatTanggal(pinjam.tanggal_pinjam)} · rencana kembali ${formatTanggal(pinjam.tanggal_rencana_kembali)}`}
                                    {pinjam.tanggal_kembali &&
                                        ` · kembali ${formatTanggal(pinjam.tanggal_kembali)} (${pinjam.kondisi_kembali_label ?? '-'})`}
                                    {pinjam.nomor_hp &&
                                        ` · HP ${pinjam.nomor_hp}`}
                                </p>
                                {pinjam.keperluan && (
                                    <p className="mt-1 text-sm break-words">
                                        {pinjam.keperluan}
                                    </p>
                                )}
                                {pinjam.catatan_kembali && (
                                    <p className="mt-1 text-sm text-muted-foreground break-words">
                                        {`Catatan kembali: ${pinjam.catatan_kembali}`}
                                    </p>
                                )}
                                {izin.ubah && pinjam.masih_dipinjam && (
                                    <div className="mt-2">
                                        <FormKembalikan
                                            asetId={aset.id}
                                            pinjam={pinjam}
                                            kondisi={kondisi}
                                            satuan={aset.satuan}
                                        />
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AdminLayout>
    );
}
