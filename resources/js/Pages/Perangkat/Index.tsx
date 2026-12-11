import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { PencilIcon, PrinterIcon, Trash2Icon } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import {
    FilterBar,
    FilterCari,
    FilterPilih,
    FilterReset,
} from '@/components/filter-bar';
import { DialogHapus } from '@/components/dialog-hapus';
import { InputTanggal } from '@/components/input-tanggal';
import { PilihBerkas } from '@/components/pilih-berkas';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { cariServer } from '@/lib/cari-server';
import { useFilterLangsung } from '@/lib/use-filter-langsung';
import { formatTanggal } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface Perangkat {
    id: number;
    jabatan: string;
    jabatan_tunggal: boolean;
    nama: string;
    mulai: string | null;
    selesai: string | null;
    status: string;
    masa_lewat: boolean;
    urutan: number;
    penduduk: { id: number; nama: string } | null;
    akun: { id: number; name: string; username: string } | null;
    foto_url: string | null;
    versi: number;
}

interface SaranJabatan {
    nama: string;
    tunggal: boolean;
}

interface Akun {
    id: number;
    name: string;
    username: string;
    aktif: boolean;
}

interface CalonPenduduk {
    id: number;
    nama: string;
    nik_masked: string | null;
}

interface PerangkatProps {
    perangkat: Perangkat[];
    jumlah_masa_lewat: number;
    filter: { q: string; status: string };
    saran_jabatan: SaranJabatan[];
    akun: Akun[];
    izin: {
        tambah: boolean;
        ubah: boolean;
        hapus: boolean;
        penduduk_lihat: boolean;
    };
    [key: string]: unknown;
}

interface DataForm {
    jabatan: string;
    jabatan_tunggal: boolean;
    nama: string;
    mulai: string;
    selesai: string;
    status: string;
    urutan: string;
    penduduk_id: string;
    user_id: string;
    foto: File | null;
    hapus_foto: boolean;
    [key: string]: string | boolean | File | null;
}

const FORM_KOSONG: DataForm = {
    jabatan: '',
    jabatan_tunggal: true,
    nama: '',
    mulai: '',
    selesai: '',
    status: 'aktif',
    urutan: '0',
    penduduk_id: '',
    user_id: '',
    foto: null,
    hapus_foto: false,
};

const JABATAN_TUNGGAL_WAJIB = ['kepala desa', 'sekretaris desa'];

function normalisasi(teks: string): string {
    return teks.trim().replace(/\s+/g, ' ').toLowerCase();
}

export default function Index() {
    const { perangkat, jumlah_masa_lewat, filter, saran_jabatan, akun, izin } =
        usePage<PropsBersama & PerangkatProps>().props;
    const [cari, setCari] = useState(filter);
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);
    const [targetForm, setTargetForm] = useState<Perangkat | 'baru' | null>(
        null,
    );
    const [targetHapus, setTargetHapus] = useState<Perangkat | null>(null);
    const [menghapus, setMenghapus] = useState(false);
    const [galatHapus, setGalatHapus] = useState<string | undefined>();
    const form = useForm<DataForm>({ ...FORM_KOSONG });
    const galat = form.errors as Partial<Record<string, string>>;

    const [kataPenduduk, setKataPenduduk] = useState('');
    const [hasilPenduduk, setHasilPenduduk] = useState<CalonPenduduk[]>([]);
    const [mencariPenduduk, setMencariPenduduk] = useState(false);
    const [galatCariPenduduk, setGalatCariPenduduk] = useState(false);
    const [pendudukTerpilih, setPendudukTerpilih] =
        useState<CalonPenduduk | null>(null);

    const adaFilter = filter.q !== '' || filter.status !== '';
    const aktif = perangkat.filter(
        (item) => item.status === 'aktif' && !item.masa_lewat,
    );
    const masaLewat = perangkat.filter((item) => item.masa_lewat);
    const nonaktif = perangkat.filter((item) => item.status !== 'aktif');
    const jabatanWajibTunggal = JABATAN_TUNGGAL_WAJIB.includes(
        normalisasi(form.data.jabatan),
    );

    // Pencarian penduduk tertunda 300 ms agar tidak membanjiri server.
    useEffect(() => {
        if (targetForm === null || kataPenduduk.trim() === '') {
            setHasilPenduduk([]);
            return;
        }
        setMencariPenduduk(true);
        setGalatCariPenduduk(false);
        const penunda = window.setTimeout(() => {
            cariServer<CalonPenduduk>('/admin/perangkat/cari-penduduk', {
                q: kataPenduduk.trim(),
            })
                .then(setHasilPenduduk)
                .catch(() => setGalatCariPenduduk(true))
                .finally(() => setMencariPenduduk(false));
        }, 300);
        return () => window.clearTimeout(penunda);
    }, [kataPenduduk, targetForm]);

    function muatUlang(parameter: { q: string; status: string }) {
        setGalatMuat(false);
        router.get('/admin/perangkat', { ...parameter }, {
            preserveState: true,
            preserveScroll: true,
            onStart: () => setMemuat(true),
            onError: () => setGalatMuat(true),
            onFinish: () => setMemuat(false),
        });
    }

    const { ubahFilter } = useFilterLangsung(
        cari,
        setCari,
        filter,
        muatUlang,
    );

    function aturUlangFilter() {
        const kosong = { q: '', status: '' };
        setCari(kosong);
        muatUlang(kosong);
    }

    function bukaTambah() {
        form.setData({ ...FORM_KOSONG });
        form.clearErrors();
        setPendudukTerpilih(null);
        setKataPenduduk('');
        setTargetForm('baru');
    }

    function bukaUbah(item: Perangkat) {
        form.setData({
            jabatan: item.jabatan,
            jabatan_tunggal: item.jabatan_tunggal,
            nama: item.nama,
            mulai: item.mulai ?? '',
            selesai: item.selesai ?? '',
            status: item.status,
            urutan: String(item.urutan),
            penduduk_id:
                item.penduduk === null ? '' : String(item.penduduk.id),
            user_id: item.akun === null ? '' : String(item.akun.id),
            foto: null,
            hapus_foto: false,
        });
        form.clearErrors();
        setPendudukTerpilih(
            item.penduduk === null
                ? null
                : { id: item.penduduk.id, nama: item.penduduk.nama, nik_masked: null },
        );
        setKataPenduduk('');
        setTargetForm(item);
    }

    function ubahJabatan(jabatan: string) {
        form.setData('jabatan', jabatan);
        // Saran jabatan membawa penanda tunggal bawaannya; jabatan
        // tulisan bebas tidak diubah penandanya.
        const saran = saran_jabatan.find(
            (item) => normalisasi(item.nama) === normalisasi(jabatan),
        );
        if (saran) {
            form.setData('jabatan_tunggal', saran.tunggal);
        }
    }

    function pilihPenduduk(calon: CalonPenduduk) {
        setPendudukTerpilih(calon);
        form.setData('penduduk_id', String(calon.id));
        if (form.data.nama.trim() === '') {
            form.setData('nama', calon.nama);
        }
        setKataPenduduk('');
        setHasilPenduduk([]);
    }

    function lepasPenduduk() {
        setPendudukTerpilih(null);
        form.setData('penduduk_id', '');
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        if (targetForm === null) {
            return;
        }
        const mengubah = targetForm !== 'baru';
        form.transform((data) => ({
            ...data,
            jabatan_tunggal: data.jabatan_tunggal ? 1 : 0,
            hapus_foto: data.hapus_foto ? 1 : 0,
            penduduk_id:
                data.penduduk_id === '' ? null : Number(data.penduduk_id),
            user_id: data.user_id === '' ? null : Number(data.user_id),
            urutan: data.urutan === '' ? 0 : Number(data.urutan),
            selesai: data.selesai === '' ? null : data.selesai,
            ...(mengubah ? { versi: targetForm.versi } : {}),
        }));
        const pilihan = {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setTargetForm(null);
                toast.success(
                    mengubah
                        ? 'Data perangkat berhasil diperbarui.'
                        : 'Perangkat berhasil ditambahkan.',
                );
            },
        };
        if (mengubah) {
            form.post(`/admin/perangkat/${targetForm.id}`, pilihan);
        } else {
            form.post('/admin/perangkat', pilihan);
        }
    }

    function hapus(alasan: string) {
        if (!targetHapus) {
            return;
        }
        setMenghapus(true);
        setGalatHapus(undefined);
        router.delete(`/admin/perangkat/${targetHapus.id}`, {
            data: { alasan_hapus: alasan, versi: targetHapus.versi },
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success('Data perangkat berhasil dihapus.');
            },
            onError: (galatBaru) =>
                setGalatHapus(
                    galatBaru.versi ??
                        galatBaru.alasan_hapus ??
                        'Data perangkat tidak dapat dihapus.',
                ),
            onFinish: () => setMenghapus(false),
        });
    }

    function baris(item: Perangkat) {
        return (
            <li
                key={item.id}
                className="flex flex-wrap items-center gap-4 px-4 py-3"
            >
                {item.foto_url ? (
                    <img
                        src={item.foto_url}
                        alt={`Foto ${item.nama}`}
                        width={56}
                        height={56}
                        className="size-14 shrink-0 rounded-md object-cover"
                    />
                ) : (
                    <span
                        aria-hidden="true"
                        className="flex size-14 shrink-0 items-center justify-center rounded-md bg-muted text-lg font-bold text-muted-foreground"
                    >
                        {item.nama.charAt(0).toUpperCase()}
                    </span>
                )}
                <div className="min-w-0 flex-1 basis-56">
                    <p className="flex flex-wrap items-center gap-2 font-semibold">
                        {item.nama}
                        <Badge
                            variant={
                                item.masa_lewat
                                    ? 'destructive'
                                    : item.status === 'aktif'
                                      ? 'sukses'
                                      : 'outline'
                            }
                        >
                            {item.masa_lewat
                                ? 'Masa jabatan lewat'
                                : item.status === 'aktif'
                                  ? 'Aktif'
                                  : 'Nonaktif'}
                        </Badge>
                    </p>
                    <p className="text-sm text-muted-foreground">
                        {item.jabatan}
                        {item.jabatan_tunggal ? '' : ' (boleh banyak)'}
                    </p>
                    <p className="text-sm text-muted-foreground">
                        Masa tugas {formatTanggal(item.mulai)}
                        {item.selesai
                            ? ` sampai ${formatTanggal(item.selesai)}`
                            : ''}
                    </p>
                    {item.masa_lewat && (
                        <p
                            role="alert"
                            className="mt-1 text-sm font-medium text-destructive"
                        >
                            Masa jabatan sudah lewat pada{' '}
                            {formatTanggal(item.selesai)}. Perangkat ini
                            tidak tampil di Profil publik dan tidak bisa
                            menjadi penandatangan surat. Perpanjang
                            tanggal selesai lewat Ubah, atau nonaktifkan
                            datanya.
                        </p>
                    )}
                    {(item.penduduk || item.akun) && (
                        <p className="text-sm text-muted-foreground">
                            {item.penduduk &&
                                `Penduduk: ${item.penduduk.nama}`}
                            {item.penduduk && item.akun && ' · '}
                            {item.akun &&
                                `Akun: ${item.akun.name} (${item.akun.username})`}
                        </p>
                    )}
                </div>
                <AksiBaris className="shrink-0">
                    {izin.ubah && (
                        <TombolAksiBaris
                            label={`Ubah perangkat ${item.nama}`}
                            ikon={PencilIcon}
                            onClick={() => bukaUbah(item)}
                        />
                    )}
                    {izin.hapus && (
                        <TombolAksiBaris
                            label={`Hapus perangkat ${item.nama}`}
                            ikon={Trash2Icon}
                            variant="destructive-outline"
                            onClick={() => setTargetHapus(item)}
                        />
                    )}
                </AksiBaris>
            </li>
        );
    }

    function kelompok(judul: string, daftar: Perangkat[]) {
        if (daftar.length === 0) {
            return null;
        }
        return (
            <section
                aria-label={judul}
                className="rounded-lg border border-border bg-card text-card-foreground"
            >
                <h2 className="border-b border-border px-4 py-3 text-lg font-bold">
                    {judul}
                    <span className="ml-2 text-sm font-normal text-muted-foreground">
                        {daftar.length} orang
                    </span>
                </h2>
                <ul className="flex flex-col divide-y divide-border">
                    {daftar.map(baris)}
                </ul>
            </section>
        );
    }

    function kolomGalat(nama: string) {
        return galat[nama] ? (
            <p role="alert" className="text-sm text-destructive">
                {galat[nama]}
            </p>
        ) : null;
    }

    const parameterCetak = new URLSearchParams(
        Object.entries(filter).filter(([, nilai]) => nilai !== ''),
    ).toString();

    return (
        <AdminLayout judul="Perangkat Desa">
            <Head title="Perangkat Desa" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Perangkat Desa
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Jabatan dan masa tugas perangkat desa. Jabatan
                        tunggal hanya dipegang satu orang aktif; yang sudah
                        selesai tetap tersimpan sebagai riwayat.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link
                        href={`/admin/perangkat/cetak${parameterCetak ? `?${parameterCetak}` : ''}`}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        <PrinterIcon aria-hidden="true" />
                        Cetak
                    </Link>
                    {izin.tambah && perangkat.length > 0 && (
                        <Button type="button" onClick={bukaTambah}>
                            Tambah Perangkat
                        </Button>
                    )}
                </div>
            </div>

            <FilterBar className="mt-6">
                <FilterCari
                    id="cari"
                    label="Cari nama atau jabatan"
                    value={cari.q}
                    placeholder="Cari nama atau jabatan…"
                    onChange={(nilai) => ubahFilter('q', nilai)}
                />
                <FilterPilih
                    id="filter-status"
                    label="Status"
                    value={cari.status}
                    onChange={(nilai) => ubahFilter('status', nilai)}
                >
                    <option value="">Semua status</option>
                    <option value="aktif">Aktif</option>
                    <option value="nonaktif">Nonaktif</option>
                </FilterPilih>
                {adaFilter && <FilterReset onClick={aturUlangFilter} />}
            </FilterBar>

            {jumlah_masa_lewat > 0 && (
                <p
                    role="alert"
                    className="mt-4 rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                >
                    {jumlah_masa_lewat} perangkat masa jabatannya sudah
                    lewat. Mereka tidak tampil di Beranda dan Profil
                    publik dan tidak bisa menjadi penandatangan surat
                    sampai masa jabatannya diperpanjang atau datanya
                    dinonaktifkan lewat tombol Ubah pada barisnya.
                    {masaLewat.length < jumlah_masa_lewat && (
                        <>
                            {' '}
                            Barisnya sedang tersembunyi filter.{' '}
                            <button
                                type="button"
                                onClick={aturUlangFilter}
                                className="font-medium underline underline-offset-2"
                            >
                                Atur ulang filter untuk melihatnya
                            </button>
                            .
                        </>
                    )}
                </p>
            )}

            <div className="mt-6">
                {memuat ? (
                    <div className="rounded-lg border border-border">
                        <DataState keadaan="memuat" />
                    </div>
                ) : galatMuat ? (
                    <div className="rounded-lg border border-border">
                        <DataState
                            keadaan="galat"
                            onCobaLagi={() => muatUlang(cari)}
                        />
                    </div>
                ) : perangkat.length === 0 ? (
                    <div className="rounded-lg border border-border">
                        <DataState
                            keadaan="kosong"
                            judul={
                                adaFilter
                                    ? 'Tidak ada yang cocok'
                                    : 'Belum ada perangkat desa'
                            }
                            keterangan={
                                adaFilter
                                    ? 'Tidak ada perangkat yang cocok dengan pencarian. Ubah kata cari atau atur ulang filter.'
                                    : izin.tambah
                                      ? 'Tambahkan kepala desa dan perangkat lainnya beserta masa tugasnya.'
                                      : 'Data perangkat belum diisi. Minta admin atau operator berizin tambah untuk mengisinya.'
                            }
                            aksi={
                                izin.tambah && !adaFilter ? (
                                    <Button type="button" onClick={bukaTambah}>
                                        Tambah Perangkat
                                    </Button>
                                ) : undefined
                            }
                        />
                    </div>
                ) : (
                    <div className="flex flex-col gap-4">
                        {kelompok('Masih menjabat', aktif)}
                        {kelompok('Masa jabatan lewat', masaLewat)}
                        {kelompok('Riwayat masa tugas', nonaktif)}
                    </div>
                )}
            </div>

            <Dialog
                open={targetForm !== null}
                onOpenChange={(terbuka) => {
                    if (!terbuka) {
                        setTargetForm(null);
                    }
                }}
            >
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {targetForm === 'baru'
                                ? 'Tambah Perangkat'
                                : 'Ubah Perangkat'}
                        </DialogTitle>
                        <DialogDescription>
                            Jabatan dapat ditulis sendiri. Tautan penduduk
                            dan akun boleh dikosongkan.
                        </DialogDescription>
                        {targetForm !== null &&
                            targetForm !== 'baru' &&
                            targetForm.masa_lewat && (
                                <p
                                    role="alert"
                                    className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                                >
                                    Masa jabatan {targetForm.nama} sudah
                                    lewat pada{' '}
                                    {formatTanggal(targetForm.selesai)}.
                                    Perpanjang tanggal selesai di bawah
                                    ini, atau ubah status menjadi
                                    nonaktif. Selama masa lewat, ia tidak
                                    tampil di Profil publik dan tidak bisa
                                    menjadi penandatangan surat.
                                </p>
                            )}
                    </DialogHeader>
                    <form
                        onSubmit={kirim}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        {(galat.versi || galat.perangkat) && (
                            <p
                                role="alert"
                                className="rounded-md border border-destructive/40 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                            >
                                {galat.versi ?? galat.perangkat}
                            </p>
                        )}
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="nama">Nama</Label>
                                <Input
                                    id="nama"
                                    autoFocus
                                    value={form.data.nama}
                                    onChange={(e) =>
                                        form.setData('nama', e.target.value)
                                    }
                                    aria-invalid={Boolean(galat.nama)}
                                />
                                {kolomGalat('nama')}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="jabatan">Jabatan</Label>
                                <Input
                                    id="jabatan"
                                    list="saran-jabatan"
                                    value={form.data.jabatan}
                                    onChange={(e) =>
                                        ubahJabatan(e.target.value)
                                    }
                                    placeholder="Contoh: Kaur Keuangan"
                                    aria-invalid={Boolean(galat.jabatan)}
                                />
                                <datalist id="saran-jabatan">
                                    {saran_jabatan.map((item) => (
                                        <option
                                            key={item.nama}
                                            value={item.nama}
                                        />
                                    ))}
                                </datalist>
                                {kolomGalat('jabatan')}
                            </div>
                        </div>

                        <label className="flex min-h-11 items-start gap-3 rounded-md border border-border px-3 py-2">
                            <input
                                type="checkbox"
                                className="mt-1 size-4 shrink-0"
                                checked={
                                    jabatanWajibTunggal ||
                                    form.data.jabatan_tunggal
                                }
                                disabled={jabatanWajibTunggal}
                                onChange={(e) =>
                                    form.setData(
                                        'jabatan_tunggal',
                                        e.target.checked,
                                    )
                                }
                            />
                            <span className="text-sm">
                                <span className="font-medium">
                                    Jabatan tunggal
                                </span>
                                <span className="block text-muted-foreground">
                                    {jabatanWajibTunggal
                                        ? 'Kepala Desa dan Sekretaris Desa selalu hanya satu yang aktif.'
                                        : 'Hanya satu orang aktif yang memegang jabatan ini. Hilangkan tanda bila jabatan ini memang dipegang banyak orang, misalnya Kepala Dusun atau Staf.'}
                                </span>
                            </span>
                        </label>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="mulai">
                                    Mulai masa jabatan
                                </Label>
                                <InputTanggal
                                    id="mulai"
                                    value={form.data.mulai}
                                    onChange={(iso) =>
                                        form.setData('mulai', iso)
                                    }
                                    aria-invalid={Boolean(galat.mulai)}
                                />
                                {kolomGalat('mulai')}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="selesai">
                                    Selesai masa jabatan (opsional)
                                </Label>
                                <InputTanggal
                                    id="selesai"
                                    value={form.data.selesai}
                                    onChange={(iso) =>
                                        form.setData('selesai', iso)
                                    }
                                    aria-invalid={Boolean(galat.selesai)}
                                />
                                {kolomGalat('selesai')}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="status">Status</Label>
                                <NativeSelect
                                    id="status"
                                    value={form.data.status}
                                    onChange={(e) =>
                                        form.setData('status', e.target.value)
                                    }
                                    aria-invalid={Boolean(galat.status)}
                                >
                                    <option value="aktif">Aktif</option>
                                    <option value="nonaktif">
                                        Nonaktif (riwayat)
                                    </option>
                                </NativeSelect>
                                {kolomGalat('status')}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="urutan">Urutan tampil</Label>
                                <Input
                                    id="urutan"
                                    type="number"
                                    min={0}
                                    max={999}
                                    value={form.data.urutan}
                                    onChange={(e) =>
                                        form.setData('urutan', e.target.value)
                                    }
                                    aria-invalid={Boolean(galat.urutan)}
                                />
                                <p className="text-sm text-muted-foreground">
                                    Angka kecil tampil lebih dulu, misalnya
                                    kepala desa 1.
                                </p>
                                {kolomGalat('urutan')}
                            </div>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="cari-penduduk">
                                Tautan data penduduk (opsional)
                            </Label>
                            {pendudukTerpilih ? (
                                <div className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                                    <span className="text-sm">
                                        {pendudukTerpilih.nama}
                                        {pendudukTerpilih.nik_masked &&
                                            ` · NIK ${pendudukTerpilih.nik_masked}`}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={lepasPenduduk}
                                    >
                                        Lepaskan tautan
                                    </Button>
                                </div>
                            ) : (
                                <>
                                    <Input
                                        id="cari-penduduk"
                                        value={kataPenduduk}
                                        onChange={(e) =>
                                            setKataPenduduk(e.target.value)
                                        }
                                        placeholder={
                                            izin.penduduk_lihat
                                                ? 'Ketik nama, atau NIK lengkap 16 digit'
                                                : 'Ketik nama penduduk untuk mencari'
                                        }
                                    />
                                    {mencariPenduduk && (
                                        <p className="text-sm text-muted-foreground">
                                            Mencari penduduk…
                                        </p>
                                    )}
                                    {galatCariPenduduk && (
                                        <p
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            Pencarian penduduk gagal. Periksa
                                            koneksi lalu ketik ulang.
                                        </p>
                                    )}
                                    {hasilPenduduk.length > 0 && (
                                        <ul className="flex flex-col divide-y divide-border rounded-md border border-border">
                                            {hasilPenduduk.map((calon) => (
                                                <li key={calon.id}>
                                                    <button
                                                        type="button"
                                                        className="flex min-h-11 w-full flex-wrap items-center justify-between gap-2 px-3 py-2 text-left text-sm hover:bg-accent hover:text-accent-foreground"
                                                        onClick={() =>
                                                            pilihPenduduk(calon)
                                                        }
                                                    >
                                                        <span>
                                                            {calon.nama}
                                                        </span>
                                                        {calon.nik_masked && (
                                                            <span className="text-muted-foreground">
                                                                NIK{' '}
                                                                {
                                                                    calon.nik_masked
                                                                }
                                                            </span>
                                                        )}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </>
                            )}
                            {kolomGalat('penduduk_id')}
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="user_id">
                                    Tautan akun pengguna (opsional)
                                </Label>
                                <NativeSelect
                                    id="user_id"
                                    value={form.data.user_id}
                                    onChange={(e) =>
                                        form.setData('user_id', e.target.value)
                                    }
                                    aria-invalid={Boolean(galat.user_id)}
                                >
                                    <option value="">
                                        Tanpa akun tertaut
                                    </option>
                                    {akun.map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.name} ({item.username})
                                            {item.aktif ? '' : ' - nonaktif'}
                                        </option>
                                    ))}
                                </NativeSelect>
                                {kolomGalat('user_id')}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="foto">Foto (opsional)</Label>
                                {targetForm !== null &&
                                    targetForm !== 'baru' &&
                                    targetForm.foto_url && (
                                        <img
                                            src={targetForm.foto_url}
                                            alt={`Foto ${targetForm.nama} saat ini`}
                                            width={72}
                                            height={72}
                                            className="size-18 rounded-md object-cover"
                                        />
                                    )}
                                <PilihBerkas
                                    id="foto"
                                    accept="image/jpeg,image/png,image/webp"
                                    berkas={form.data.foto}
                                    ariaInvalid={Boolean(galat.foto)}
                                    teksKosong="Belum ada foto dipilih"
                                    onPilih={(berkas) =>
                                        form.setData('foto', berkas)
                                    }
                                />
                                <p className="text-sm text-muted-foreground">
                                    JPG, PNG, atau WebP maksimal 2 MB. Foto
                                    tersimpan privat dan hanya tampil untuk
                                    pengguna berizin lihat perangkat.
                                </p>
                                {targetForm !== null &&
                                    targetForm !== 'baru' &&
                                    targetForm.foto_url &&
                                    !form.data.foto && (
                                        <label className="flex min-h-11 items-center gap-2 text-sm">
                                            <input
                                                type="checkbox"
                                                className="size-4"
                                                checked={form.data.hapus_foto}
                                                onChange={(e) =>
                                                    form.setData(
                                                        'hapus_foto',
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                            Hapus foto saat ini tanpa
                                            mengganti
                                        </label>
                                    )}
                                {kolomGalat('foto')}
                            </div>
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setTargetForm(null)}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Menyimpan…'
                                    : targetForm === 'baru'
                                      ? 'Tambah Perangkat'
                                      : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <DialogHapus
                terbuka={targetHapus !== null}
                judul={`Hapus perangkat ${targetHapus?.nama ?? ''}?`}
                keterangan="Data terhapus lunak dan tercatat di audit log. Untuk perangkat yang masa tugasnya selesai, lebih baik ubah statusnya menjadi nonaktif agar riwayatnya tetap tampil."
                memproses={menghapus}
                galat={galatHapus}
                onTutup={() => setTargetHapus(null)}
                onHapus={hapus}
            />
        </AdminLayout>
    );
}
