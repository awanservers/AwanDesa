import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { SquarePenIcon } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { TombolAksiBaris } from '@/components/aksi-baris';
import { InputTanggal } from '@/components/input-tanggal';
import { Kolom, PilihanWilayah } from '@/components/kolom-form';
import { DaftarRiwayat } from '@/components/riwayat-peristiwa';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { cariServer } from '@/lib/cari-server';
import { kunciDraf } from '@/lib/draf';
import {
    LABEL_PERISTIWA,
    LABEL_STATUS_AKTIF,
    type Dusun,
    type Kategori,
    type RiwayatPeristiwa,
} from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface PeristiwaProps {
    penduduk: {
        id: number;
        nama: string;
        status_aktif: string;
        tanggal_lahir: string | null;
        keluarga_id: number | null;
        versi: number;
    };
    riwayat: RiwayatPeristiwa[];
    sudah_lahir: boolean;
    adalah_kepala: boolean;
    calon_pengganti: { id: number; nama: string }[];
    wilayah: Dusun[];
    kategori: Kategori;
    izin: { ubah: boolean };
    [key: string]: unknown;
}

/* Jenis yang masuk akal untuk status sekarang; server tetap memeriksa. */
const JENIS_PER_STATUS: Record<string, string[]> = {
    aktif: ['lahir', 'meninggal', 'pindah_keluar', 'perubahan_data'],
    pindah: ['pindah_datang', 'meninggal', 'perubahan_data'],
    meninggal: [],
};

/* Kolom perubahan data: [kolom, label, jenis kategori bila pilihan]. */
const KOLOM_PERUBAHAN: [string, string, string | null][] = [
    ['nama', 'Nama', null],
    ['nik', 'NIK', null],
    ['jenis_kelamin', 'Jenis kelamin', null],
    ['tempat_lahir', 'Tempat lahir', null],
    ['tanggal_lahir', 'Tanggal lahir', null],
    ['agama_id', 'Agama', 'agama'],
    ['pendidikan_id', 'Pendidikan', 'pendidikan'],
    ['pekerjaan_id', 'Pekerjaan', 'pekerjaan'],
    ['status_perkawinan_id', 'Status perkawinan', 'status_perkawinan'],
    ['hubungan_keluarga_id', 'Hubungan keluarga', 'hubungan_keluarga'],
    ['status_domisili_id', 'Status domisili', 'status_domisili'],
    ['golongan_darah_id', 'Golongan darah', 'golongan_darah'],
    ['disabilitas_id', 'Disabilitas', 'disabilitas'],
    ['alamat', 'Alamat', null],
    ['telepon', 'Telepon', null],
    ['nama_ayah', 'Nama ayah', null],
    ['nama_ibu', 'Nama ibu', null],
];

const KELAS_TEXTAREA =
    'flex min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30';

function FormKoreksi({
    pendudukId,
    item,
    onTutup,
}: {
    pendudukId: number;
    item: RiwayatPeristiwa;
    onTutup: () => void;
}) {
    const form = useForm({
        tanggal: item.tanggal,
        keterangan: item.keterangan ?? '',
        dibatalkan: false,
        alasan_koreksi: '',
        versi: item.versi,
    });
    const galat = form.errors as Partial<Record<string, string>>;

    function kirim(event: FormEvent) {
        event.preventDefault();
        form.post(`/admin/penduduk/${pendudukId}/peristiwa/${item.id}/koreksi`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Koreksi riwayat berhasil disimpan.');
                onTutup();
            },
        });
    }

    return (
        <form
            onSubmit={kirim}
            noValidate
            className="mt-3 flex flex-col gap-4 rounded-md border border-border bg-muted/50 p-4"
        >
            <p className="text-sm">
                Riwayat tidak dihapus. Perbaiki tanggal atau keterangan, atau
                batalkan peristiwa yang salah catat. Koreksi wajib beralasan
                dan tercatat di audit log.
            </p>
            <div className="grid gap-4 sm:grid-cols-2">
                <Kolom
                    id={`koreksi-tanggal-${item.id}`}
                    label="Tanggal peristiwa"
                    galat={galat.tanggal}
                >
                    <InputTanggal
                        id={`koreksi-tanggal-${item.id}`}
                        value={form.data.tanggal}
                        aria-invalid={Boolean(galat.tanggal)}
                        onChange={(iso) => form.setData('tanggal', iso)}
                    />
                </Kolom>
                <Kolom
                    id={`koreksi-alasan-${item.id}`}
                    label="Alasan koreksi"
                    galat={galat.alasan_koreksi}
                >
                    <Input
                        id={`koreksi-alasan-${item.id}`}
                        value={form.data.alasan_koreksi}
                        aria-invalid={Boolean(galat.alasan_koreksi)}
                        placeholder="Mis. tanggal di surat keterangan salah ketik"
                        onChange={(e) =>
                            form.setData('alasan_koreksi', e.target.value)
                        }
                    />
                </Kolom>
            </div>
            <Kolom
                id={`koreksi-keterangan-${item.id}`}
                label="Keterangan (opsional)"
                galat={galat.keterangan}
            >
                <textarea
                    id={`koreksi-keterangan-${item.id}`}
                    className={KELAS_TEXTAREA}
                    value={form.data.keterangan}
                    onChange={(e) => form.setData('keterangan', e.target.value)}
                />
            </Kolom>
            <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                <input
                    type="checkbox"
                    className="size-5"
                    checked={form.data.dibatalkan}
                    onChange={(e) => form.setData('dibatalkan', e.target.checked)}
                />
                Batalkan peristiwa ini (status aktif dihitung ulang dari
                riwayat yang masih berlaku)
            </label>
            {galat.peristiwa && (
                <p role="alert" className="text-sm text-destructive">
                    {galat.peristiwa}
                </p>
            )}
            {galat.versi && (
                <p role="alert" className="text-sm text-destructive">
                    {galat.versi}
                </p>
            )}
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Menyimpan...' : 'Simpan Koreksi'}
                </Button>
                <Button type="button" variant="outline" onClick={onTutup}>
                    Batal
                </Button>
            </div>
        </form>
    );
}

export default function Peristiwa() {
    const {
        penduduk,
        riwayat,
        sudah_lahir,
        adalah_kepala,
        calon_pengganti,
        wilayah,
        kategori,
        izin,
        auth,
    } = usePage<PropsBersama & PeristiwaProps>().props;
    const [koreksiId, setKoreksiId] = useState<number | null>(null);
    // Kelahiran hanya sekali: bila sudah tercatat lahir, jenis itu
    // tidak ditawarkan lagi.
    const pilihanJenis = (JENIS_PER_STATUS[penduduk.status_aktif] ?? []).filter(
        (jenis) => jenis !== 'lahir' || !sudah_lahir,
    );
    const penggunaId = auth.user?.id ?? 0;
    const kunci = kunciDraf('penduduk-peristiwa', penggunaId, penduduk.id);

    const hariIniLokal = () => {
        const kini = new Date();
        const dua = (n: number) => String(n).padStart(2, '0');
        return `${kini.getFullYear()}-${dua(kini.getMonth() + 1)}-${dua(kini.getDate())}`;
    };
    // Default netral: operator memilih jenis dulu, bukan langsung
    // "Pindah keluar" yang rawan tercatat keliru.
    const dataBersih = (versi: number) => ({
        jenis: '',
        tanggal: hariIniLokal(),
        keterangan: '',
        tujuan: '',
        asal: '',
        sebab: '',
        kepala_pengganti_id: '',
        keluarga_id: '',
        dusun_id: '',
        rw_id: '',
        rt_id: '',
        alamat: '',
        perubahan_kolom: 'nama',
        perubahan_nilai: '',
        versi,
    });
    const form = useForm(dataBersih(penduduk.versi));
    const galat = form.errors as Partial<Record<string, string>>;
    const jenis = form.data.jenis;
    const [kataCariKeluarga, setKataCariKeluarga] = useState('');
    const [hasilKeluarga, setHasilKeluarga] = useState<
        { id: number; nomor_kk_masked: string | null; kepala: string | null; alamat: string | null; dusun_id: number | null; rw_id: number | null; rt_id: number | null }[]
    >([]);
    const [keluargaTujuan, setKeluargaTujuan] = useState<string | null>(null);
    const [drafSiap, setDrafSiap] = useState(false);
    const versiTerakhir = useRef(penduduk.versi);

    /*
     * Versi form selalu mengikuti props penduduk terbaru, misalnya
     * sesudah peristiwa pertama tercatat dan halaman dimuat ulang
     * sebagian oleh Inertia. Tanpa ini catatan kedua ditolak server
     * sebagai data basi karena versi lama masih terkirim.
     */
    useEffect(() => {
        if (versiTerakhir.current !== penduduk.versi) {
            versiTerakhir.current = penduduk.versi;
            form.setData('versi', penduduk.versi);
            form.setDefaults('versi', penduduk.versi);
        }
        // form dari Inertia stabil untuk setData/setDefaults.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [penduduk.versi]);

    /*
     * Draf isian peristiwa terikat akun dan penduduk, dimuat kembali
     * dengan versi penduduk TERKINI (versi lama di draf tidak pernah
     * dipakai). Nilai perubahan NIK tidak disimpan ke draf.
     */
    useEffect(() => {
        try {
            const mentah = window.localStorage.getItem(kunci);
            if (mentah) {
                const draf = JSON.parse(mentah) as {
                    pengguna_id?: number;
                    data?: Record<string, unknown>;
                    keluarga_tujuan?: string | null;
                };
                if (
                    draf.pengguna_id === penggunaId &&
                    draf.data &&
                    typeof draf.data === 'object'
                ) {
                    const bersih = dataBersih(penduduk.versi);
                    for (const [kolom, nilai] of Object.entries(draf.data)) {
                        if (
                            kolom in bersih &&
                            kolom !== 'versi' &&
                            typeof nilai === 'string'
                        ) {
                            (bersih as unknown as Record<string, string>)[kolom] = nilai;
                        }
                    }
                    // Jenis yang sudah tidak ditawarkan (mis. kelahiran
                    // yang ternyata sudah tercatat) tidak dimuat kembali.
                    if (
                        bersih.jenis !== '' &&
                        !pilihanJenis.includes(bersih.jenis)
                    ) {
                        bersih.jenis = '';
                    }
                    if (bersih.perubahan_kolom === 'nik') {
                        bersih.perubahan_nilai = '';
                    }
                    form.setData(bersih);
                    if (typeof draf.keluarga_tujuan === 'string') {
                        setKeluargaTujuan(draf.keluarga_tujuan);
                    }
                    toast.info('Draf isian peristiwa sebelumnya dimuat.');
                } else {
                    window.localStorage.removeItem(kunci);
                }
            }
        } catch {
            window.localStorage.removeItem(kunci);
        }
        setDrafSiap(true);
        // Hanya sekali saat halaman dibuka.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!drafSiap) {
            return;
        }
        const { versi: _versi, ...isi } = form.data;
        const adaIsi =
            isi.jenis !== '' ||
            isi.keterangan !== '' ||
            isi.tujuan !== '' ||
            isi.asal !== '' ||
            isi.sebab !== '' ||
            isi.kepala_pengganti_id !== '' ||
            isi.keluarga_id !== '' ||
            isi.dusun_id !== '' ||
            isi.rw_id !== '' ||
            isi.rt_id !== '' ||
            isi.alamat !== '' ||
            isi.perubahan_kolom !== 'nama' ||
            isi.perubahan_nilai !== '' ||
            isi.tanggal !== hariIniLokal();
        try {
            if (!adaIsi) {
                // Form bersih (termasuk sesudah sukses) tidak menyisakan
                // draf kosong yang termuat lagi nanti.
                window.localStorage.removeItem(kunci);
                return;
            }
            window.localStorage.setItem(
                kunci,
                JSON.stringify({
                    pengguna_id: penggunaId,
                    data: {
                        ...isi,
                        // NIK baru tidak pernah masuk draf lokal.
                        perubahan_nilai:
                            isi.perubahan_kolom === 'nik'
                                ? ''
                                : isi.perubahan_nilai,
                    },
                    keluarga_tujuan: keluargaTujuan,
                }),
            );
        } catch {
            // Penyimpanan lokal penuh atau tidak tersedia; formulir
            // tetap dapat dikirim tanpa draf.
        }
        // hariIniLokal murni dari tanggal sistem.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data, keluargaTujuan, drafSiap, kunci, penggunaId]);

    useEffect(() => {
        if (kataCariKeluarga.trim() === '') {
            setHasilKeluarga([]);
            return;
        }
        const penunda = window.setTimeout(() => {
            cariServer<{
                id: number;
                nomor_kk_masked: string | null;
                kepala: string | null;
                alamat: string | null;
                dusun_id: number | null;
                rw_id: number | null;
                rt_id: number | null;
            }>(
                '/admin/penduduk/cari-keluarga',
                { q: kataCariKeluarga.trim() },
            )
                .then(setHasilKeluarga)
                .catch(() => setHasilKeluarga([]));
        }, 300);
        return () => window.clearTimeout(penunda);
    }, [kataCariKeluarga]);
    const kolomTerpilih = KOLOM_PERUBAHAN.find(
        ([kolom]) => kolom === form.data.perubahan_kolom,
    );

    function kirim(event: FormEvent) {
        event.preventDefault();
        const angka = (nilai: string) => (nilai === '' ? null : Number(nilai));
        form.transform((data) => ({
            ...data,
            kepala_pengganti_id: angka(data.kepala_pengganti_id),
            keluarga_id: angka(data.keluarga_id),
            dusun_id: angka(data.dusun_id),
            rw_id: angka(data.rw_id),
            rt_id: angka(data.rt_id),
        }));
        form.post(`/admin/penduduk/${penduduk.id}/peristiwa`, {
            preserveScroll: true,
            onSuccess: (page) => {
                toast.success('Peristiwa berhasil dicatat.');
                // Form kembali bersih dan netral untuk catatan
                // berikutnya. Data bersih ditulis eksplisit dengan
                // versi penduduk terbaru dari server (bukan reset ke
                // defaults lama) agar catatan berikutnya tidak ditolak
                // sebagai data basi; efek sinkron props menjaga versi
                // tetap sama sesudahnya.
                const versiBaru = (
                    page.props.penduduk as { versi?: number } | undefined
                )?.versi;
                const bersih = dataBersih(versiBaru ?? form.data.versi + 1);
                versiTerakhir.current = bersih.versi;
                form.setDefaults(bersih);
                form.setData(bersih);
                form.clearErrors();
                window.localStorage.removeItem(kunci);
                setKataCariKeluarga('');
                setHasilKeluarga([]);
                setKeluargaTujuan(null);
            },
        });
    }

    return (
        <AdminLayout judul="Peristiwa Penduduk">
            <Head title={`Peristiwa ${penduduk.nama}`} />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                        Peristiwa {penduduk.nama}
                    </h1>
                    <p className="mt-2 flex flex-wrap items-center gap-2 text-muted-foreground">
                        <Badge
                            variant={
                                penduduk.status_aktif === 'aktif'
                                    ? 'sukses'
                                    : 'outline'
                            }
                        >
                            {LABEL_STATUS_AKTIF[penduduk.status_aktif] ??
                                penduduk.status_aktif}
                        </Badge>
                        {adalah_kepala && <span>Kepala keluarga</span>}
                    </p>
                </div>
                <Link
                    href={`/admin/penduduk/${penduduk.id}`}
                    className={buttonVariants({ variant: 'outline' })}
                >
                    Kembali ke Detail
                </Link>
            </div>

            {izin.ubah && pilihanJenis.length > 0 && (
                <section
                    aria-label="Catat peristiwa"
                    className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Catat Peristiwa</h2>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Status aktif berubah mengikuti peristiwa ini sejak
                        tanggalnya. Tanggal tidak boleh di masa depan atau
                        sebelum peristiwa terakhir.
                    </p>
                    <form
                        onSubmit={kirim}
                        noValidate
                        className="mt-4 flex flex-col gap-4"
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Kolom id="jenis" label="Jenis peristiwa" galat={galat.jenis}>
                                <NativeSelect
                                    id="jenis"
                                    value={jenis}
                                    aria-invalid={Boolean(galat.jenis)}
                                    onChange={(e) =>
                                        form.setData('jenis', e.target.value)
                                    }
                                >
                                    <option value="">
                                        Pilih jenis peristiwa
                                    </option>
                                    {pilihanJenis.map((nilai) => (
                                        <option key={nilai} value={nilai}>
                                            {LABEL_PERISTIWA[nilai]}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Kolom>
                            <Kolom
                                id="tanggal"
                                label="Tanggal peristiwa"
                                galat={galat.tanggal}
                                bantuan={
                                    jenis === 'lahir'
                                        ? 'Harus sama dengan tanggal lahir penduduk.'
                                        : undefined
                                }
                            >
                                <InputTanggal
                                    id="tanggal"
                                    value={form.data.tanggal}
                                    aria-invalid={Boolean(galat.tanggal)}
                                    onChange={(iso) =>
                                        form.setData('tanggal', iso)
                                    }
                                />
                            </Kolom>
                        </div>

                        {jenis === 'pindah_keluar' && (
                            <Kolom id="tujuan" label="Tujuan pindah" galat={galat.tujuan}>
                                <Input
                                    id="tujuan"
                                    value={form.data.tujuan}
                                    aria-invalid={Boolean(galat.tujuan)}
                                    placeholder="Mis. Kecamatan sebelah, Kabupaten ..."
                                    onChange={(e) =>
                                        form.setData('tujuan', e.target.value)
                                    }
                                />
                            </Kolom>
                        )}
                        {jenis === 'pindah_datang' && (
                            <>
                                <Kolom id="asal" label="Asal pindah (opsional)" galat={galat.asal}>
                                    <Input
                                        id="asal"
                                        value={form.data.asal}
                                        onChange={(e) =>
                                            form.setData('asal', e.target.value)
                                        }
                                    />
                                </Kolom>
                                <Kolom
                                    id="keluarga_tujuan"
                                    label="Keluarga tujuan (opsional)"
                                    galat={galat.keluarga_id}
                                    bantuan={
                                        keluargaTujuan
                                            ? `Terpilih: ${keluargaTujuan}`
                                            : 'Kosongkan bila keluarga tidak berubah. Cari nama kepala, alamat, atau nomor KK lengkap 16 digit.'
                                    }
                                >
                                    <Input
                                        id="keluarga_tujuan"
                                        value={kataCariKeluarga}
                                        placeholder="Nama kepala, alamat, atau nomor KK lengkap 16 digit"
                                        onChange={(e) =>
                                            setKataCariKeluarga(e.target.value)
                                        }
                                    />
                                    {hasilKeluarga.length > 0 && (
                                        <ul className="flex flex-col rounded-md border border-border">
                                            {hasilKeluarga.map((item) => (
                                                <li key={item.id}>
                                                    <button
                                                        type="button"
                                                        className="min-h-11 w-full px-3 py-2 text-left text-sm hover:bg-muted"
                                                        onClick={() => {
                                                            // Wilayah dan alamat
                                                            // mengikuti KK tujuan
                                                            // agar tidak timpang.
                                                            form.setData({
                                                                ...form.data,
                                                                keluarga_id: String(item.id),
                                                                dusun_id: item.dusun_id === null ? form.data.dusun_id : String(item.dusun_id),
                                                                rw_id: item.rw_id === null ? form.data.rw_id : String(item.rw_id),
                                                                rt_id: item.rt_id === null ? form.data.rt_id : String(item.rt_id),
                                                                alamat: item.alamat ?? form.data.alamat,
                                                            });
                                                            setKeluargaTujuan(
                                                                `Keluarga ${item.kepala ?? 'tanpa kepala'}${item.alamat ? `, ${item.alamat}` : ''}`,
                                                            );
                                                            setKataCariKeluarga('');
                                                            setHasilKeluarga([]);
                                                        }}
                                                    >
                                                        Keluarga{' '}
                                                        {item.kepala ??
                                                            'tanpa kepala'}
                                                        {item.alamat
                                                            ? ` — ${item.alamat}`
                                                            : ''}
                                                        {item.nomor_kk_masked
                                                            ? ` (KK ${item.nomor_kk_masked})`
                                                            : ''}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {form.data.keluarga_id !== '' && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            onClick={() => {
                                                form.setData('keluarga_id', '');
                                                setKeluargaTujuan(null);
                                            }}
                                        >
                                            Batalkan pilihan keluarga
                                        </Button>
                                    )}
                                </Kolom>
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <PilihanWilayah
                                        wilayah={wilayah}
                                        nilai={{
                                            dusun_id: form.data.dusun_id,
                                            rw_id: form.data.rw_id,
                                            rt_id: form.data.rt_id,
                                        }}
                                        galat={galat}
                                        labelKosong="Tetap seperti sebelumnya"
                                        onUbah={(nilai) => {
                                            form.setData('dusun_id', nilai.dusun_id);
                                            form.setData('rw_id', nilai.rw_id);
                                            form.setData('rt_id', nilai.rt_id);
                                        }}
                                    />
                                </div>
                                <Kolom
                                    id="alamat"
                                    label="Alamat domisili baru (opsional)"
                                    galat={galat.alamat}
                                >
                                    <Input
                                        id="alamat"
                                        value={form.data.alamat}
                                        onChange={(e) =>
                                            form.setData('alamat', e.target.value)
                                        }
                                    />
                                </Kolom>
                            </>
                        )}
                        {jenis === 'meninggal' && (
                            <Kolom id="sebab" label="Sebab meninggal (opsional)" galat={galat.sebab}>
                                <Input
                                    id="sebab"
                                    value={form.data.sebab}
                                    onChange={(e) =>
                                        form.setData('sebab', e.target.value)
                                    }
                                />
                            </Kolom>
                        )}
                        {jenis === 'perubahan_data' && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Kolom
                                    id="perubahan_kolom"
                                    label="Data yang berubah"
                                    galat={galat.perubahan}
                                >
                                    <NativeSelect
                                        id="perubahan_kolom"
                                        value={form.data.perubahan_kolom}
                                        onChange={(e) => {
                                            form.setData(
                                                'perubahan_kolom',
                                                e.target.value,
                                            );
                                            form.setData('perubahan_nilai', '');
                                        }}
                                    >
                                        {KOLOM_PERUBAHAN.map(([kolom, label]) => (
                                            <option key={kolom} value={kolom}>
                                                {label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Kolom>
                                <Kolom
                                    id="perubahan_nilai"
                                    label="Nilai baru"
                                    galat={galat[form.data.perubahan_kolom]}
                                >
                                    {kolomTerpilih?.[2] ? (
                                        <NativeSelect
                                            id="perubahan_nilai"
                                            value={form.data.perubahan_nilai}
                                            onChange={(e) =>
                                                form.setData(
                                                    'perubahan_nilai',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">
                                                Pilih {kolomTerpilih[1].toLowerCase()}
                                            </option>
                                            {(kategori[kolomTerpilih[2]] ?? []).map(
                                                (item) => (
                                                    <option key={item.id} value={item.id}>
                                                        {item.nama}
                                                    </option>
                                                ),
                                            )}
                                        </NativeSelect>
                                    ) : form.data.perubahan_kolom ===
                                      'jenis_kelamin' ? (
                                        <NativeSelect
                                            id="perubahan_nilai"
                                            value={form.data.perubahan_nilai}
                                            onChange={(e) =>
                                                form.setData(
                                                    'perubahan_nilai',
                                                    e.target.value,
                                                )
                                            }
                                        >
                                            <option value="">Pilih jenis kelamin</option>
                                            <option value="L">Laki-laki</option>
                                            <option value="P">Perempuan</option>
                                        </NativeSelect>
                                    ) : (
                                        <Input
                                            id="perubahan_nilai"
                                            type={
                                                form.data.perubahan_kolom ===
                                                'tanggal_lahir'
                                                    ? 'date'
                                                    : 'text'
                                            }
                                            value={form.data.perubahan_nilai}
                                            onChange={(e) =>
                                                form.setData(
                                                    'perubahan_nilai',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    )}
                                </Kolom>
                            </div>
                        )}

                        {adalah_kepala &&
                            (jenis === 'meninggal' || jenis === 'pindah_keluar') && (
                                <Kolom
                                    id="kepala_pengganti_id"
                                    label="Kepala keluarga pengganti"
                                    galat={galat.kepala_pengganti_id}
                                    bantuan="Bila belum ada pengganti, keluarga ditandai tanpa kepala sejak tanggal peristiwa sampai kepala baru ditunjuk."
                                >
                                    <NativeSelect
                                        id="kepala_pengganti_id"
                                        value={form.data.kepala_pengganti_id}
                                        aria-invalid={Boolean(
                                            galat.kepala_pengganti_id,
                                        )}
                                        onChange={(e) =>
                                            form.setData(
                                                'kepala_pengganti_id',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            Belum ada pengganti
                                        </option>
                                        {calon_pengganti.map((calon) => (
                                            <option key={calon.id} value={calon.id}>
                                                {calon.nama}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Kolom>
                            )}

                        {jenis === '' && (
                            <p className="text-sm text-muted-foreground">
                                Pilih jenis peristiwa terlebih dahulu; kolom
                                lanjutannya muncul sesudah itu.
                            </p>
                        )}
                        {jenis !== '' && (
                        <Kolom
                            id="keterangan"
                            label={
                                jenis === 'perubahan_data'
                                    ? 'Alasan perubahan'
                                    : 'Keterangan (opsional)'
                            }
                            galat={galat.keterangan}
                        >
                            <textarea
                                id="keterangan"
                                className={KELAS_TEXTAREA}
                                value={form.data.keterangan}
                                aria-invalid={Boolean(galat.keterangan)}
                                placeholder={
                                    jenis === 'perubahan_data'
                                        ? 'Mis. sesuai akta kelahiran baru'
                                        : undefined
                                }
                                onChange={(e) =>
                                    form.setData('keterangan', e.target.value)
                                }
                            />
                        </Kolom>
                        )}
                        {galat.versi && (
                            <p role="alert" className="text-sm text-destructive">
                                {galat.versi}
                            </p>
                        )}
                        <div>
                            <Button
                                type="submit"
                                disabled={form.processing || jenis === ''}
                            >
                                {form.processing
                                    ? 'Mencatat...'
                                    : 'Catat Peristiwa'}
                            </Button>
                        </div>
                    </form>
                </section>
            )}
            {izin.ubah && pilihanJenis.length === 0 && (
                <p className="mt-6 rounded-md border border-border bg-muted px-3 py-2 text-sm">
                    Penduduk sudah tercatat meninggal, jadi peristiwa baru
                    tidak dapat dicatat. Bila catatan itu keliru, koreksi
                    peristiwa meninggal di riwayat bawah ini.
                </p>
            )}

            <section
                aria-label="Riwayat peristiwa"
                className="mt-6 rounded-lg border border-border bg-card px-4 text-card-foreground sm:px-6"
            >
                <h2 className="pt-4 text-lg font-bold">Riwayat Peristiwa</h2>
                <DaftarRiwayat
                    riwayat={riwayat}
                    renderAksi={
                        izin.ubah
                            ? (item) =>
                                  item.dibatalkan ? null : koreksiId ===
                                    item.id ? (
                                      <FormKoreksi
                                          pendudukId={penduduk.id}
                                          item={item}
                                          onTutup={() => setKoreksiId(null)}
                                      />
                                  ) : (
                                      <TombolAksiBaris
                                          label={`Koreksi peristiwa ${item.label} ${penduduk.nama}`}
                                          ikon={SquarePenIcon}
                                          className="mt-2"
                                          onClick={() => setKoreksiId(item.id)}
                                      />
                                  )
                            : undefined
                    }
                />
            </section>
        </AdminLayout>
    );
}
