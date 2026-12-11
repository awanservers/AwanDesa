import { Head, Link, router, usePage } from '@inertiajs/react';
import { CheckIcon, SearchIcon } from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';

import KopSurat, { type Kop } from '@/Components/KopSurat';
import { Kolom } from '@/components/kolom-form';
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
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { cariServer } from '@/lib/cari-server';
import { kunciDraf } from '@/lib/draf';
import { formatTanggal } from '@/lib/tipe-data';
import { cn } from '@/lib/utils';
import type { PropsBersama } from '@/types';

interface FieldTambahan {
    kunci: string;
    label: string;
    tipe: string;
    wajib: boolean;
}

interface JenisSurat {
    id: number;
    kunci_baku: string | null;
    nama: string;
    kode_klasifikasi: string;
    izinkan_nonaktif: boolean;
    field_tambahan: FieldTambahan[];
}

interface Perangkat {
    id: number;
    nama: string;
    jabatan: string;
}

interface BuatProps {
    jenis: JenisSurat[];
    perangkat: Perangkat[];
    penandatangan: {
        kepala_nama: string | null;
        kepala_masa_lewat: boolean;
        kepala_selesai: string | null;
        sekdes_nama: string | null;
        sekdes_masa_lewat: boolean;
        sekdes_selesai: string | null;
    };
    kop: Kop;
    tanggal_hari_ini: string;
    tanggal_label: string;
    boleh_kelola_jenis: boolean;
    boleh_lihat_surat: boolean;
    boleh_lihat_penduduk: boolean;
    [key: string]: unknown;
}

interface HasilCari {
    id: number;
    nama: string;
    nik_masked: string | null;
    status_aktif: string;
}

interface Pratinjau {
    kop: Kop;
    jenis: { id: number; nama: string; kode_klasifikasi: string };
    nomor_lengkap: null;
    tanggal_surat: string;
    tanggal_label: string;
    keperluan: string;
    isi_html: string;
    nama_warga: string;
    sumber_manual: boolean;
    penandatangan: {
        nama: string;
        jabatan: string;
        keterangan: string | null;
        mode: string;
    };
}

type Sumber = 'tercatat' | 'manual';
type ModePenandatangan = 'kepala' | 'an_sekdes' | 'plt';

interface DataForm {
    jenis_id: string;
    sumber: Sumber;
    penduduk: HasilCari | null;
    manual: Record<string, string>;
    keperluan: string;
    isian: Record<string, string>;
    penandatangan: ModePenandatangan;
    penandatangan_id: string;
}

const MANUAL_AWAL: Record<string, string> = {
    nama: '',
    nik: '',
    tempat_lahir: '',
    tanggal_lahir: '',
    jenis_kelamin: '',
    agama: '',
    pekerjaan: '',
    status_perkawinan: '',
    alamat: '',
    dusun: '',
    rw: '',
    rt: '',
};

const KOLOM_MANUAL: { kunci: string; label: string; bantuan?: string }[] = [
    { kunci: 'nama', label: 'Nama lengkap' },
    {
        kunci: 'nik',
        label: 'NIK (opsional)',
        bantuan: '16 digit bila ada. NIK tidak ikut tersimpan sebagai draf.',
    },
    { kunci: 'tempat_lahir', label: 'Tempat lahir (opsional)' },
    { kunci: 'tanggal_lahir', label: 'Tanggal lahir (opsional)' },
    { kunci: 'agama', label: 'Agama (opsional)' },
    { kunci: 'pekerjaan', label: 'Pekerjaan (opsional)' },
    { kunci: 'status_perkawinan', label: 'Status perkawinan (opsional)' },
    { kunci: 'alamat', label: 'Alamat (opsional)' },
    { kunci: 'dusun', label: 'Dusun (opsional)' },
    { kunci: 'rw', label: 'RW (opsional)' },
    { kunci: 'rt', label: 'RT (opsional)' },
];

const LABEL_STATUS: Record<string, string> = {
    aktif: 'Aktif',
    meninggal: 'Meninggal',
    pindah: 'Pindah keluar',
};

const LANGKAH = ['Jenis surat', 'Data warga', 'Isian surat', 'Pratinjau'];

/* Draf hanya hidup sehari sejak perubahan terakhir, lalu dibuang. */
const MASA_DRAF_MS = 24 * 60 * 60 * 1000;

function dataAwal(): DataForm {
    return {
        jenis_id: '',
        sumber: 'tercatat',
        penduduk: null,
        manual: { ...MANUAL_AWAL },
        keperluan: '',
        isian: {},
        penandatangan: 'kepala',
        penandatangan_id: '',
    };
}

function formKosong(data: DataForm): boolean {
    return (
        data.jenis_id === '' &&
        data.penduduk === null &&
        data.keperluan.trim() === '' &&
        Object.values(data.manual).every((nilai) => nilai.trim() === '') &&
        Object.values(data.isian).every((nilai) => nilai.trim() === '')
    );
}

/** Token CSRF dari cookie Laravel untuk fetch POST pratinjau. */
function tokenXsrf(): string {
    const cocok = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    return cocok?.[1] ? decodeURIComponent(cocok[1]) : '';
}

/**
 * Kunci galat yang sudah ditampilkan di field-nya masing-masing.
 * Galat di luar daftar ini (mis. pola_nomor_surat dari pengaturan)
 * ditampilkan sebagai peringatan umum agar operator tidak macet
 * tanpa pesan.
 */
const KUNCI_GALAT_FIELD = new Set([
    'jenis_surat_id',
    'penduduk_id',
    'keperluan',
    'penandatangan',
    'penandatangan_id',
]);

function galatUmum(galat: Record<string, string>): string[] {
    return Object.entries(galat)
        .filter(
            ([kunci]) =>
                !KUNCI_GALAT_FIELD.has(kunci) &&
                !kunci.startsWith('isian_manual') &&
                !kunci.startsWith('isian_tambahan'),
        )
        .map(([, pesan]) => pesan);
}

function langkahUntukGalat(galat: Record<string, string>): number {
    const kunci = Object.keys(galat);
    if (kunci.includes('jenis_surat_id')) {
        return 1;
    }
    if (
        kunci.some(
            (satu) => satu === 'penduduk_id' || satu.startsWith('isian_manual'),
        )
    ) {
        return 2;
    }
    return 3;
}

export default function Buat() {
    const props = usePage<PropsBersama & BuatProps>().props;
    const {
        jenis,
        perangkat,
        penandatangan,
        tanggal_label,
        boleh_kelola_jenis,
        boleh_lihat_surat,
        boleh_lihat_penduduk,
        auth,
    } = props;
    const penggunaId = auth.user?.id ?? 0;
    const kunci = kunciDraf('surat-buat', penggunaId, null);

    // Tanpa izin lihat penduduk sumber tercatat tidak tersedia
    // (server menolaknya), jadi mulai langsung dari isian manual.
    const [data, setData] = useState<DataForm>(() => ({
        ...dataAwal(),
        sumber: boleh_lihat_penduduk ? 'tercatat' : 'manual',
    }));
    const [langkah, setLangkah] = useState(1);
    const [galat, setGalat] = useState<Record<string, string>>({});
    const [pratinjau, setPratinjau] = useState<Pratinjau | null>(null);
    const [memuatPratinjau, setMemuatPratinjau] = useState(false);
    const [galatPratinjau, setGalatPratinjau] = useState<string | null>(null);
    const [menerbitkan, setMenerbitkan] = useState(false);
    const [konfirmasiTerbit, setKonfirmasiTerbit] = useState(false);

    const [kataCari, setKataCari] = useState('');
    const [hasilCari, setHasilCari] = useState<HasilCari[]>([]);
    const [mencari, setMencari] = useState(false);
    const [galatCari, setGalatCari] = useState(false);
    const [sudahCari, setSudahCari] = useState(false);
    const [cobaCari, setCobaCari] = useState(0);

    const drafDimuat = useRef(false);
    const lewatiSimpanPertama = useRef(true);
    const disimpanPada = useRef(Date.now());

    const jenisTerpilih = useMemo(
        () => jenis.find((satu) => String(satu.id) === data.jenis_id) ?? null,
        [jenis, data.jenis_id],
    );

    function ubah(patch: Partial<DataForm>) {
        disimpanPada.current = Date.now();
        setData((sebelum) => ({ ...sebelum, ...patch }));
        // Isian berubah berarti pratinjau lama tidak lagi sah.
        setPratinjau(null);
        setGalatPratinjau(null);
    }

    /*
     * Draf terikat akun, berumur sehari, dan tidak pernah memuat NIK
     * manual. Draf kedaluwarsa atau milik akun lain dibuang.
     */
    useEffect(() => {
        try {
            const mentah = window.localStorage.getItem(kunci);
            if (mentah) {
                const draf = JSON.parse(mentah) as {
                    pengguna_id?: number;
                    disimpan_pada?: number;
                    data?: Partial<DataForm>;
                };
                const segar =
                    typeof draf.disimpan_pada === 'number' &&
                    Date.now() - draf.disimpan_pada <= MASA_DRAF_MS;
                if (draf.pengguna_id === penggunaId && segar && draf.data) {
                    disimpanPada.current = draf.disimpan_pada as number;
                    const bersih = dataAwal();
                    const isi = draf.data;
                    if (typeof isi.jenis_id === 'string') {
                        bersih.jenis_id = isi.jenis_id;
                    }
                    if (isi.sumber === 'manual' || isi.sumber === 'tercatat') {
                        bersih.sumber = isi.sumber;
                    }
                    if (
                        isi.penduduk &&
                        typeof isi.penduduk.id === 'number' &&
                        typeof isi.penduduk.nama === 'string'
                    ) {
                        bersih.penduduk = {
                            id: isi.penduduk.id,
                            nama: isi.penduduk.nama,
                            nik_masked:
                                typeof isi.penduduk.nik_masked === 'string'
                                    ? isi.penduduk.nik_masked
                                    : null,
                            status_aktif:
                                typeof isi.penduduk.status_aktif === 'string'
                                    ? isi.penduduk.status_aktif
                                    : 'aktif',
                        };
                    }
                    if (isi.manual && typeof isi.manual === 'object') {
                        for (const kolom of Object.keys(MANUAL_AWAL)) {
                            const nilai = isi.manual[kolom];
                            if (kolom !== 'nik' && typeof nilai === 'string') {
                                bersih.manual[kolom] = nilai;
                            }
                        }
                    }
                    if (typeof isi.keperluan === 'string') {
                        bersih.keperluan = isi.keperluan;
                    }
                    if (isi.isian && typeof isi.isian === 'object') {
                        for (const [kolom, nilai] of Object.entries(isi.isian)) {
                            if (typeof nilai === 'string') {
                                bersih.isian[kolom] = nilai;
                            }
                        }
                    }
                    if (
                        isi.penandatangan === 'kepala' ||
                        isi.penandatangan === 'an_sekdes' ||
                        isi.penandatangan === 'plt'
                    ) {
                        bersih.penandatangan = isi.penandatangan;
                    }
                    if (typeof isi.penandatangan_id === 'string') {
                        bersih.penandatangan_id = isi.penandatangan_id;
                    }
                    if (!boleh_lihat_penduduk) {
                        // Draf lama bersumber tercatat tidak dapat
                        // dipakai akun tanpa izin lihat penduduk.
                        bersih.sumber = 'manual';
                        bersih.penduduk = null;
                    }
                    if (!formKosong(bersih)) {
                        setData(bersih);
                        toast.info(
                            'Draf isian surat sebelumnya dimuat. Draf berumur lebih dari sehari dibuang otomatis.',
                        );
                    }
                } else {
                    window.localStorage.removeItem(kunci);
                }
            }
        } catch {
            window.localStorage.removeItem(kunci);
        }
        drafDimuat.current = true;
        // Hanya sekali saat halaman dibuka.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!drafDimuat.current) {
            return;
        }
        if (lewatiSimpanPertama.current) {
            lewatiSimpanPertama.current = false;
            return;
        }
        try {
            if (formKosong(data)) {
                window.localStorage.removeItem(kunci);
                return;
            }
            const { nik: _nik, ...manualTanpaNik } = data.manual;
            window.localStorage.setItem(
                kunci,
                JSON.stringify({
                    pengguna_id: penggunaId,
                    disimpan_pada: disimpanPada.current,
                    data: { ...data, manual: manualTanpaNik },
                }),
            );
        } catch {
            // Penyimpanan lokal penuh atau tidak tersedia; formulir
            // tetap dapat dikirim tanpa draf.
        }
    }, [data, kunci, penggunaId]);

    /* Pencarian penduduk anti-oracle ke server, hasil tersamar. */
    useEffect(() => {
        const kata = kataCari.trim();
        if (kata.length < 2) {
            setHasilCari([]);
            setSudahCari(false);
            setMencari(false);
            return;
        }
        setMencari(true);
        setGalatCari(false);
        // Nomor urut permintaan: hasil kata lama yang datang
        // belakangan tidak boleh menimpa hasil kata terbaru.
        let masihBerlaku = true;
        const penunda = window.setTimeout(() => {
            cariServer<HasilCari>('/admin/surat/cari-penduduk', {
                q: kata,
            })
                .then((hasil) => {
                    if (!masihBerlaku) return;
                    setHasilCari(hasil);
                    setSudahCari(true);
                })
                .catch(() => {
                    if (masihBerlaku) setGalatCari(true);
                })
                .finally(() => {
                    if (masihBerlaku) setMencari(false);
                });
        }, 300);
        return () => {
            masihBerlaku = false;
            window.clearTimeout(penunda);
        };
    }, [kataCari, cobaCari]);

    function muatan(): Record<
        string,
        string | number | null | Record<string, string>
    > {
        const isian: Record<string, string> = {};
        for (const field of jenisTerpilih?.field_tambahan ?? []) {
            isian[field.kunci] = data.isian[field.kunci] ?? '';
        }
        return {
            jenis_surat_id: data.jenis_id === '' ? null : Number(data.jenis_id),
            sumber: data.sumber,
            penduduk_id:
                data.sumber === 'tercatat' ? (data.penduduk?.id ?? null) : null,
            isian_manual:
                data.sumber === 'manual'
                    ? Object.fromEntries(
                          Object.entries(data.manual).filter(
                              ([, nilai]) => nilai.trim() !== '',
                          ),
                      )
                    : null,
            keperluan: data.keperluan,
            isian_tambahan: isian,
            penandatangan: data.penandatangan,
            penandatangan_id:
                data.penandatangan === 'plt' && data.penandatangan_id !== ''
                    ? Number(data.penandatangan_id)
                    : null,
        };
    }

    function pendudukNonaktifTerlarang(): boolean {
        if (data.sumber !== 'tercatat' || !data.penduduk || !jenisTerpilih) {
            return false;
        }
        const status = data.penduduk.status_aktif;
        if (status === 'aktif') {
            return false;
        }
        // Sama dengan SuratService: jenis baku terkunci peta status
        // per jenis, jenis buatan desa menghormati flag admin untuk
        // meninggal dan pindah.
        const boleh =
            (jenisTerpilih.kunci_baku === 'kematian' && status === 'meninggal') ||
            (jenisTerpilih.kunci_baku === 'pengantar_pindah' && status === 'pindah') ||
            (jenisTerpilih.kunci_baku === null &&
                jenisTerpilih.izinkan_nonaktif &&
                (status === 'meninggal' || status === 'pindah'));
        return !boleh;
    }

    function lanjutDariJenis() {
        if (!jenisTerpilih) {
            setGalat({ jenis_surat_id: 'Jenis surat wajib dipilih.' });
            return;
        }
        setGalat({});
        setLangkah(2);
    }

    function lanjutDariWarga() {
        if (data.sumber === 'tercatat') {
            if (!data.penduduk) {
                setGalat({
                    penduduk_id: 'Pilih penduduk yang akan dibuatkan surat.',
                });
                return;
            }
            if (pendudukNonaktifTerlarang()) {
                setGalat({
                    penduduk_id: `${data.penduduk.nama} berstatus ${LABEL_STATUS[data.penduduk.status_aktif] ?? 'tidak aktif'}, jadi ${jenisTerpilih?.nama ?? 'surat ini'} tidak dapat diterbitkan untuknya.`,
                });
                return;
            }
        } else if ((data.manual.nama ?? '').trim() === '') {
            setGalat({ 'isian_manual.nama': 'Nama pada isian manual wajib diisi.' });
            return;
        }
        setGalat({});
        setLangkah(3);
    }

    async function lihatPratinjau() {
        const galatBaru: Record<string, string> = {};
        if (data.keperluan.trim() === '') {
            galatBaru.keperluan = 'Keperluan surat wajib diisi.';
        }
        for (const field of jenisTerpilih?.field_tambahan ?? []) {
            if (field.wajib && (data.isian[field.kunci] ?? '').trim() === '') {
                galatBaru[`isian_tambahan.${field.kunci}`] =
                    `${field.label} wajib diisi.`;
            }
        }
        if (data.penandatangan === 'kepala' && !penandatangan.kepala_nama) {
            galatBaru.penandatangan = penandatangan.kepala_masa_lewat
                ? `Masa jabatan Kepala Desa sudah lewat pada ${formatTanggal(penandatangan.kepala_selesai)}. Perpanjang masa jabatannya di menu Perangkat Desa, atau pilih penandatangan a.n./Plt. yang masih menjabat.`
                : 'Nama kepala desa belum diisi pada perangkat desa atau pengaturan desa.';
        }
        if (data.penandatangan === 'an_sekdes' && !penandatangan.sekdes_nama) {
            galatBaru.penandatangan = penandatangan.sekdes_masa_lewat
                ? `Masa jabatan Sekretaris Desa sudah lewat pada ${formatTanggal(penandatangan.sekdes_selesai)}. Perpanjang masa jabatannya di menu Perangkat Desa, atau pilih penandatangan lain yang masih menjabat.`
                : 'Tidak ada Sekretaris Desa yang masih menjabat untuk menandatangani a.n. Kepala Desa.';
        }
        if (data.penandatangan === 'plt' && data.penandatangan_id === '') {
            galatBaru.penandatangan_id =
                'Pilih perangkat desa yang masih menjabat sebagai Plt. Kepala Desa.';
        }
        if (Object.keys(galatBaru).length > 0) {
            setGalat(galatBaru);
            return;
        }

        setGalat({});
        setGalatPratinjau(null);
        setMemuatPratinjau(true);
        try {
            const respons = await fetch('/admin/surat/pratinjau', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': tokenXsrf(),
                },
                body: JSON.stringify(muatan()),
            });
            const isi: unknown = await respons.json().catch(() => null);
            if (respons.status === 422 && isi && typeof isi === 'object') {
                const errors = (isi as { errors?: Record<string, string[]> })
                    .errors;
                const rata: Record<string, string> = {};
                for (const [kolom, pesan] of Object.entries(errors ?? {})) {
                    if (pesan[0]) {
                        rata[kolom] = pesan[0];
                    }
                }
                setGalat(rata);
                setLangkah(langkahUntukGalat(rata));
                return;
            }
            if (!respons.ok) {
                throw new Error(
                    respons.status === 419
                        ? 'Sesi berakhir. Muat ulang halaman lalu coba lagi, draf isian tetap tersimpan.'
                        : `Pratinjau gagal dimuat (${respons.status}).`,
                );
            }
            setPratinjau(isi as Pratinjau);
            setLangkah(4);
        } catch (e) {
            setGalatPratinjau(
                e instanceof Error
                    ? e.message
                    : 'Pratinjau gagal dimuat. Periksa koneksi lalu coba lagi.',
            );
        } finally {
            setMemuatPratinjau(false);
        }
    }

    function terbitkan() {
        setMenerbitkan(true);
        router.post('/admin/surat', muatan(), {
            preserveScroll: true,
            onSuccess: (page) => {
                // Draf dibersihkan setelah surat benar-benar terbit.
                window.localStorage.removeItem(kunci);
                setKonfirmasiTerbit(false);
                setData(dataAwal());
                setPratinjau(null);
                setGalat({});
                setKataCari('');
                setLangkah(1);
                const status = (page.props.flash as { status?: string | null })
                    ?.status;
                toast.success(status ?? 'Surat berhasil diterbitkan.');
            },
            onError: (galatBaru) => {
                setKonfirmasiTerbit(false);
                setGalat(galatBaru);
                setLangkah(langkahUntukGalat(galatBaru));
                toast.error('Surat belum diterbitkan. Periksa isian yang ditandai.');
            },
            onFinish: () => setMenerbitkan(false),
        });
    }

    function mulaiBaru() {
        window.localStorage.removeItem(kunci);
        setData(dataAwal());
        setPratinjau(null);
        setGalat({});
        setKataCari('');
        setLangkah(1);
    }

    const kataAngkaSebagian =
        /^\d+$/.test(kataCari.trim()) && kataCari.trim().length !== 16;

    return (
        <AdminLayout judul="Buat Surat">
            <Head title="Buat Surat" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Buat Surat
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Tanggal surat hari ini, {tanggal_label}. Nomor
                        terbit otomatis saat surat diterbitkan.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {boleh_lihat_surat && (
                        <Link
                            href="/admin/surat"
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Arsip surat
                        </Link>
                    )}
                    {boleh_kelola_jenis && (
                        <Link
                            href="/admin/surat/jenis"
                            className={buttonVariants({ variant: 'outline' })}
                        >
                            Kelola jenis surat
                        </Link>
                    )}
                    {!formKosong(data) && (
                        <Button type="button" variant="outline" onClick={mulaiBaru}>
                            Mulai baru
                        </Button>
                    )}
                </div>
            </div>

            {galatUmum(galat).length > 0 && (
                <div
                    role="alert"
                    className="mt-6 rounded-md border border-destructive bg-destructive/10 px-4 py-3 text-sm text-destructive"
                >
                    <p className="font-semibold">
                        Surat belum dapat diterbitkan:
                    </p>
                    <ul className="mt-1 list-disc pl-5">
                        {galatUmum(galat).map((pesan) => (
                            <li key={pesan}>{pesan}</li>
                        ))}
                    </ul>
                </div>
            )}

            <ol
                aria-label="Langkah pembuatan surat"
                className="mt-6 flex flex-wrap gap-2"
            >
                {LANGKAH.map((label, indeks) => {
                    const nomor = indeks + 1;
                    const aktif = langkah === nomor;
                    const selesai = langkah > nomor;
                    return (
                        <li key={label} aria-current={aktif ? 'step' : undefined}>
                            <button
                                type="button"
                                disabled={nomor >= langkah}
                                onClick={() => setLangkah(nomor)}
                                className={cn(
                                    'flex min-h-11 items-center gap-2 rounded-md border px-3 text-sm font-medium',
                                    aktif
                                        ? 'border-primary bg-primary text-primary-foreground'
                                        : 'border-border bg-card text-card-foreground',
                                    nomor < langkah &&
                                        'hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                            <span
                                aria-hidden="true"
                                className="flex size-6 items-center justify-center rounded-full border text-xs font-bold"
                            >
                                {selesai ? <CheckIcon className="size-4" /> : nomor}
                            </span>
                                {label}
                            </button>
                        </li>
                    );
                })}
            </ol>

            {langkah === 1 && (
                <section
                    aria-label="Pilih jenis surat"
                    className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Pilih jenis surat</h2>
                    {jenis.length === 0 ? (
                        <DataState
                            keadaan="kosong"
                            judul="Belum ada jenis surat aktif"
                            keterangan={
                                boleh_kelola_jenis
                                    ? 'Aktifkan atau tambahkan jenis surat dahulu sebelum menerbitkan surat.'
                                    : 'Hubungi admin untuk mengaktifkan jenis surat.'
                            }
                            aksi={
                                boleh_kelola_jenis ? (
                                    <Link
                                        href="/admin/surat/jenis"
                                        className={buttonVariants()}
                                    >
                                        Kelola jenis surat
                                    </Link>
                                ) : undefined
                            }
                            className="mt-4"
                        />
                    ) : (
                        <>
                            <div className="mt-4 grid gap-3 sm:grid-cols-2">
                                {jenis.map((satu) => {
                                    const terpilih = data.jenis_id === String(satu.id);
                                    return (
                                        <button
                                            key={satu.id}
                                            type="button"
                                            aria-pressed={terpilih}
                                            onClick={() =>
                                                ubah({
                                                    jenis_id: String(satu.id),
                                                    isian: {},
                                                })
                                            }
                                            className={cn(
                                                'min-h-11 rounded-lg border p-4 text-left transition-colors',
                                                terpilih
                                                    ? 'border-primary ring-[3px] ring-ring'
                                                    : 'border-border hover:bg-accent hover:text-accent-foreground',
                                            )}
                                        >
                                            <span className="block font-semibold">
                                                {satu.nama}
                                            </span>
                                            <span className="mt-1 block text-sm text-muted-foreground">
                                                Kode {satu.kode_klasifikasi}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                            {galat.jenis_surat_id && (
                                <p role="alert" className="mt-3 text-sm text-destructive">
                                    {galat.jenis_surat_id}
                                </p>
                            )}
                            <div className="mt-6 flex justify-end">
                                <Button type="button" onClick={lanjutDariJenis}>
                                    Lanjut ke data warga
                                </Button>
                            </div>
                        </>
                    )}
                </section>
            )}

            {langkah === 2 && (
                <section
                    aria-label="Data warga"
                    className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">
                        Data warga untuk {jenisTerpilih?.nama ?? 'surat ini'}
                    </h2>
                    {!boleh_lihat_penduduk && (
                        <p className="mt-4 rounded-lg border border-border p-4 text-sm leading-relaxed">
                            Akun Anda tidak memiliki izin lihat penduduk,
                            jadi surat dari data penduduk tercatat tidak
                            tersedia. Gunakan isian manual di bawah, atau
                            minta admin memberikan izin lihat penduduk.
                        </p>
                    )}
                    <div
                        role="group"
                        aria-label="Sumber data warga"
                        className="mt-4 grid gap-3 sm:grid-cols-2"
                    >
                        {(
                            [
                                ...(boleh_lihat_penduduk
                                    ? [
                                          [
                                              'tercatat',
                                              'Penduduk tercatat',
                                              'Cari dari data penduduk desa.',
                                          ] as [Sumber, string, string],
                                      ]
                                    : []),
                                [
                                    'manual',
                                    'Isi manual',
                                    'Untuk orang yang belum tercatat sebagai penduduk.',
                                ] as [Sumber, string, string],
                            ]
                        ).map(([nilai, label, keterangan]) => (
                            <button
                                key={nilai}
                                type="button"
                                aria-pressed={data.sumber === nilai}
                                onClick={() => ubah({ sumber: nilai })}
                                className={cn(
                                    'min-h-11 rounded-lg border p-4 text-left transition-colors',
                                    data.sumber === nilai
                                        ? 'border-primary ring-[3px] ring-ring'
                                        : 'border-border hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                                <span className="block font-semibold">{label}</span>
                                <span className="mt-1 block text-sm text-muted-foreground">
                                    {keterangan}
                                </span>
                            </button>
                        ))}
                    </div>

                    {data.sumber === 'tercatat' ? (
                        <div className="mt-6">
                            {data.penduduk ? (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border p-4">
                                    <div className="min-w-0">
                                        <p className="font-semibold">
                                            {data.penduduk.nama}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {data.penduduk.nik_masked
                                                ? `NIK ${data.penduduk.nik_masked}, `
                                                : ''}
                                            status{' '}
                                            {LABEL_STATUS[data.penduduk.status_aktif] ??
                                                data.penduduk.status_aktif}
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => ubah({ penduduk: null })}
                                    >
                                        Ganti penduduk
                                    </Button>
                                </div>
                            ) : (
                                <>
                                    <Kolom
                                        id="cari_penduduk"
                                        label="Cari penduduk"
                                        bantuan={
                                            boleh_lihat_penduduk
                                                ? 'Ketik minimal 2 huruf nama, atau NIK persis 16 digit.'
                                                : 'Ketik minimal 2 huruf nama penduduk.'
                                        }
                                    >
                                        <div className="relative">
                                            <SearchIcon
                                                aria-hidden="true"
                                                className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                                            />
                                            <Input
                                                id="cari_penduduk"
                                                value={kataCari}
                                                autoComplete="off"
                                                placeholder={
                                                    boleh_lihat_penduduk
                                                        ? 'Nama, atau NIK lengkap 16 digit'
                                                        : 'Nama penduduk'
                                                }
                                                className="pl-9"
                                                onChange={(e) =>
                                                    setKataCari(e.target.value)
                                                }
                                            />
                                        </div>
                                    </Kolom>
                                    {kataAngkaSebagian && boleh_lihat_penduduk && (
                                        <p className="mt-2 text-sm text-muted-foreground">
                                            Pencarian NIK hanya menerima 16 digit
                                            persis, bukan sebagian.
                                        </p>
                                    )}
                                    {mencari && (
                                        <p className="mt-3 text-sm text-muted-foreground">
                                            Mencari penduduk...
                                        </p>
                                    )}
                                    {galatCari && (
                                        <DataState
                                            keadaan="galat"
                                            judul="Pencarian penduduk gagal"
                                            keterangan="Periksa koneksi lalu coba lagi."
                                            onCobaLagi={() =>
                                                setCobaCari((n) => n + 1)
                                            }
                                            className="mt-4"
                                        />
                                    )}
                                    {!mencari && sudahCari && hasilCari.length === 0 && (
                                        <DataState
                                            keadaan="kosong"
                                            judul="Tidak ada penduduk yang cocok"
                                            keterangan="Periksa ejaan nama, atau gunakan isian manual bila orangnya belum tercatat."
                                            className="mt-4"
                                        />
                                    )}
                                    {hasilCari.length >= 20 && (
                                        <p className="mt-3 text-sm text-muted-foreground">
                                            Menampilkan 20 hasil pertama.
                                            Persempit kata kunci bila nama
                                            yang dicari belum tampil.
                                        </p>
                                    )}
                                    {hasilCari.length > 0 && (
                                        <ul className="mt-3 flex flex-col gap-2">
                                            {hasilCari.map((hasil) => (
                                                <li key={hasil.id}>
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            ubah({ penduduk: hasil });
                                                            setKataCari('');
                                                            setHasilCari([]);
                                                        }}
                                                        className="flex min-h-11 w-full flex-wrap items-center gap-2 rounded-lg border border-border p-3 text-left transition-colors hover:bg-accent hover:text-accent-foreground"
                                                    >
                                                        <span className="font-semibold">
                                                            {hasil.nama}
                                                        </span>
                                                        {hasil.nik_masked && (
                                                            <span className="text-sm text-muted-foreground">
                                                                NIK {hasil.nik_masked}
                                                            </span>
                                                        )}
                                                        {hasil.status_aktif !== 'aktif' && (
                                                            <Badge variant="outline">
                                                                {LABEL_STATUS[
                                                                    hasil.status_aktif
                                                                ] ?? hasil.status_aktif}
                                                            </Badge>
                                                        )}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </>
                            )}
                            {galat.penduduk_id && (
                                <p role="alert" className="mt-3 text-sm text-destructive">
                                    {galat.penduduk_id}
                                </p>
                            )}
                        </div>
                    ) : (
                        <div className="mt-6 grid gap-4 sm:grid-cols-2">
                            {KOLOM_MANUAL.map((kolom) => (
                                <Kolom
                                    key={kolom.kunci}
                                    id={`manual_${kolom.kunci}`}
                                    label={kolom.label}
                                    bantuan={kolom.bantuan}
                                    galat={galat[`isian_manual.${kolom.kunci}`]}
                                >
                                    <Input
                                        id={`manual_${kolom.kunci}`}
                                        type={
                                            kolom.kunci === 'tanggal_lahir'
                                                ? 'date'
                                                : 'text'
                                        }
                                        inputMode={
                                            kolom.kunci === 'nik' ? 'numeric' : undefined
                                        }
                                        maxLength={kolom.kunci === 'nik' ? 16 : 255}
                                        value={data.manual[kolom.kunci] ?? ''}
                                        aria-invalid={Boolean(
                                            galat[`isian_manual.${kolom.kunci}`],
                                        )}
                                        onChange={(e) =>
                                            ubah({
                                                manual: {
                                                    ...data.manual,
                                                    [kolom.kunci]: e.target.value,
                                                },
                                            })
                                        }
                                    />
                                </Kolom>
                            ))}
                            <Kolom
                                id="manual_jenis_kelamin"
                                label="Jenis kelamin (opsional)"
                                galat={galat['isian_manual.jenis_kelamin']}
                            >
                                <NativeSelect
                                    id="manual_jenis_kelamin"
                                    value={data.manual.jenis_kelamin ?? ''}
                                    onChange={(e) =>
                                        ubah({
                                            manual: {
                                                ...data.manual,
                                                jenis_kelamin: e.target.value,
                                            },
                                        })
                                    }
                                >
                                    <option value="">Tidak diisi</option>
                                    <option value="L">Laki-laki</option>
                                    <option value="P">Perempuan</option>
                                </NativeSelect>
                            </Kolom>
                            <p className="text-sm text-muted-foreground sm:col-span-2">
                                Surat dari isian manual ditandai sebagai sumber
                                manual di arsip.
                            </p>
                        </div>
                    )}

                    <div className="mt-6 flex flex-wrap justify-between gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setLangkah(1)}
                        >
                            Kembali
                        </Button>
                        <Button type="button" onClick={lanjutDariWarga}>
                            Lanjut ke isian surat
                        </Button>
                    </div>
                </section>
            )}

            {langkah === 3 && (
                <section
                    aria-label="Isian surat"
                    className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Isian surat</h2>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <Kolom
                                id="keperluan"
                                label="Keperluan surat"
                                bantuan="Contoh: mengurus KTP, melamar pekerjaan, syarat pendaftaran sekolah."
                                galat={galat.keperluan}
                            >
                                <textarea
                                    id="keperluan"
                                    rows={3}
                                    maxLength={1000}
                                    value={data.keperluan}
                                    aria-invalid={Boolean(galat.keperluan)}
                                    onChange={(e) =>
                                        ubah({ keperluan: e.target.value })
                                    }
                                    className="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                                />
                            </Kolom>
                        </div>
                        {(jenisTerpilih?.field_tambahan ?? []).map((field) => (
                            <Kolom
                                key={field.kunci}
                                id={`isian_${field.kunci}`}
                                label={
                                    field.wajib
                                        ? field.label
                                        : `${field.label} (opsional)`
                                }
                                galat={galat[`isian_tambahan.${field.kunci}`]}
                            >
                                <Input
                                    id={`isian_${field.kunci}`}
                                    type={
                                        field.tipe === 'tanggal'
                                            ? 'date'
                                            : field.tipe === 'jam'
                                              ? 'time'
                                              : 'text'
                                    }
                                    inputMode={
                                        field.kunci === 'penghasilan_per_bulan' ||
                                        field.kunci === 'jumlah_pengikut'
                                            ? 'numeric'
                                            : field.tipe === 'angka'
                                              ? 'decimal'
                                              : undefined
                                    }
                                    value={data.isian[field.kunci] ?? ''}
                                    aria-invalid={Boolean(
                                        galat[`isian_tambahan.${field.kunci}`],
                                    )}
                                    onChange={(e) =>
                                        ubah({
                                            isian: {
                                                ...data.isian,
                                                [field.kunci]: e.target.value,
                                            },
                                        })
                                    }
                                />
                            </Kolom>
                        ))}
                    </div>

                    <h3 className="mt-8 text-base font-bold">Penandatangan</h3>
                    <div
                        role="group"
                        aria-label="Pilihan penandatangan"
                        className="mt-3 grid gap-3 sm:grid-cols-3"
                    >
                        {(
                            [
                                [
                                    'kepala',
                                    'Kepala Desa',
                                    penandatangan.kepala_masa_lewat
                                        ? `Masa jabatan lewat ${formatTanggal(penandatangan.kepala_selesai)}, perpanjang di menu Perangkat Desa`
                                        : (penandatangan.kepala_nama ??
                                          'Nama belum diisi'),
                                ],
                                [
                                    'an_sekdes',
                                    'a.n. Kepala Desa',
                                    penandatangan.sekdes_nama
                                        ? `Sekretaris Desa ${penandatangan.sekdes_nama}`
                                        : penandatangan.sekdes_masa_lewat
                                          ? `Masa jabatan Sekretaris Desa lewat ${formatTanggal(penandatangan.sekdes_selesai)}, perpanjang di menu Perangkat Desa`
                                          : 'Tidak ada Sekretaris Desa yang masih menjabat',
                                ],
                                [
                                    'plt',
                                    'Plt. Kepala Desa',
                                    'Perangkat desa yang masih menjabat pilihan operator',
                                ],
                            ] as [ModePenandatangan, string, string][]
                        ).map(([nilai, label, keterangan]) => (
                            <button
                                key={nilai}
                                type="button"
                                aria-pressed={data.penandatangan === nilai}
                                onClick={() => ubah({ penandatangan: nilai })}
                                className={cn(
                                    'min-h-11 rounded-lg border p-4 text-left transition-colors',
                                    data.penandatangan === nilai
                                        ? 'border-primary ring-[3px] ring-ring'
                                        : 'border-border hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                                <span className="block font-semibold">{label}</span>
                                <span className="mt-1 block text-sm break-words text-muted-foreground">
                                    {keterangan}
                                </span>
                            </button>
                        ))}
                    </div>
                    {data.penandatangan === 'plt' && (
                        <div className="mt-4 max-w-md">
                            <Kolom
                                id="penandatangan_id"
                                label="Perangkat desa penandatangan Plt."
                                galat={galat.penandatangan_id}
                            >
                                <NativeSelect
                                    id="penandatangan_id"
                                    value={data.penandatangan_id}
                                    aria-invalid={Boolean(galat.penandatangan_id)}
                                    onChange={(e) =>
                                        ubah({ penandatangan_id: e.target.value })
                                    }
                                >
                                    <option value="">Pilih perangkat desa</option>
                                    {perangkat.map((satu) => (
                                        <option key={satu.id} value={satu.id}>
                                            {satu.nama}, {satu.jabatan}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Kolom>
                        </div>
                    )}
                    {galat.penandatangan && (
                        <p role="alert" className="mt-3 text-sm text-destructive">
                            {galat.penandatangan}
                        </p>
                    )}
                    {galatPratinjau && (
                        <div
                            role="alert"
                            className="mt-4 rounded-lg border border-destructive p-4 text-sm text-destructive"
                        >
                            {galatPratinjau}
                        </div>
                    )}

                    <div className="mt-6 flex flex-wrap justify-between gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setLangkah(2)}
                        >
                            Kembali
                        </Button>
                        <Button
                            type="button"
                            disabled={memuatPratinjau}
                            onClick={() => void lihatPratinjau()}
                        >
                            {memuatPratinjau
                                ? 'Memuat pratinjau...'
                                : 'Lihat pratinjau surat'}
                        </Button>
                    </div>
                </section>
            )}

            {langkah === 4 && pratinjau && (
                <section aria-label="Pratinjau surat" className="mt-6">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-lg font-bold">Pratinjau surat</h2>
                        {pratinjau.sumber_manual && (
                            <Badge variant="outline">Sumber manual</Badge>
                        )}
                        <span className="text-sm text-muted-foreground">
                            Nomor belum terbit dan tidak terbakar oleh pratinjau
                            ini.
                        </span>
                    </div>

                    {/* Kertas pratinjau selalu terang, seperti hasil cetak. */}
                    <div className="mt-4 overflow-x-auto rounded-lg border border-border bg-white p-5 text-black shadow-sm sm:p-8">
                        <div className="min-w-0">
                            <KopSurat kop={pratinjau.kop} />
                            <h3 className="mt-6 text-center text-base font-bold tracking-wide uppercase underline sm:text-lg">
                                {pratinjau.jenis.nama}
                            </h3>
                            <p className="mt-1 text-center text-sm">
                                Nomor: (terbit saat surat diterbitkan)
                            </p>
                            {/* isi_html hasil RenderSurat server: template
                                dan nilai isian selalu di-escape di sana. */}
                            <div
                                className="isi-surat mt-6 leading-relaxed break-words"
                                dangerouslySetInnerHTML={{
                                    __html: pratinjau.isi_html,
                                }}
                            />
                            <div className="mt-8 flex justify-end">
                                <div className="w-fit max-w-full">
                                    <p className="whitespace-nowrap">
                                        {pratinjau.kop.nama_desa ?? 'Desa'},{' '}
                                        {pratinjau.tanggal_label}
                                    </p>
                                    {pratinjau.penandatangan.keterangan && (
                                        <p>{pratinjau.penandatangan.keterangan}</p>
                                    )}
                                    <p>{pratinjau.penandatangan.jabatan}</p>
                                    <div aria-hidden="true" className="h-20" />
                                    <p className="font-bold underline">
                                        {pratinjau.penandatangan.nama}
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div className="mt-6 flex flex-wrap justify-between gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setLangkah(3)}
                        >
                            Kembali ubah isian
                        </Button>
                        <Button
                            type="button"
                            disabled={menerbitkan}
                            onClick={() => setKonfirmasiTerbit(true)}
                        >
                            Terbitkan surat
                        </Button>
                    </div>
                </section>
            )}

            <Dialog open={konfirmasiTerbit} onOpenChange={setKonfirmasiTerbit}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Terbitkan surat ini?</DialogTitle>
                        <DialogDescription>
                            {pratinjau
                                ? `${pratinjau.jenis.nama} untuk ${pratinjau.nama_warga} akan diterbitkan bertanggal ${pratinjau.tanggal_label} dengan nomor otomatis. Isi surat tidak dapat diubah setelah terbit.`
                                : 'Surat akan diterbitkan dengan nomor otomatis.'}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={menerbitkan}
                            onClick={() => setKonfirmasiTerbit(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            disabled={menerbitkan}
                            onClick={terbitkan}
                        >
                            {menerbitkan ? 'Menerbitkan...' : 'Ya, terbitkan'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
