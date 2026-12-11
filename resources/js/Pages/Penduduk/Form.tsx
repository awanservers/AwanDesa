import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { InputTanggal } from '@/components/input-tanggal';
import { Kolom, PilihanWilayah } from '@/components/kolom-form';
import { PilihBerkas } from '@/components/pilih-berkas';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { cariServer } from '@/lib/cari-server';
import { kunciDraf } from '@/lib/draf';
import {
    LABEL_STATUS_AKTIF,
    type Dusun,
    type Kategori,
} from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface DataPenduduk {
    id: number;
    versi: number;
    foto_url: string | null;
    keluarga_id: number | null;
    nik: string;
    nama: string;
    jenis_kelamin: string;
    tempat_lahir: string;
    tanggal_lahir: string;
    agama_id: number;
    pendidikan_id: number;
    pekerjaan_id: number;
    status_perkawinan_id: number;
    hubungan_keluarga_id: number;
    status_domisili_id: number;
    golongan_darah_id: number | null;
    disabilitas_id: number | null;
    dusun_id: number;
    rw_id: number;
    rt_id: number;
    alamat: string | null;
    domisili_luar: boolean;
    punya_ktp: boolean;
    punya_kk: boolean;
    nama_ayah: string | null;
    nama_ibu: string | null;
    telepon: string | null;
    status_aktif: string;
}

interface PilihanKeluarga {
    id: number;
    nomor_kk_masked: string | null;
    kepala: string | null;
    dusun_id: number | null;
    rw_id: number | null;
    rt_id: number | null;
    alamat: string | null;
    domisili_luar: boolean | null;
    dusun: string | null;
    rw: string | null;
    rt: string | null;
}

interface FormProps {
    penduduk: DataPenduduk | null;
    wilayah: Dusun[];
    kategori: Kategori;
    keluarga_terpilih: PilihanKeluarga | null;
    [key: string]: unknown;
}

interface DataForm {
    keluarga_id: string;
    nik: string;
    nama: string;
    jenis_kelamin: string;
    tempat_lahir: string;
    tanggal_lahir: string;
    agama_id: string;
    pendidikan_id: string;
    pekerjaan_id: string;
    status_perkawinan_id: string;
    hubungan_keluarga_id: string;
    status_domisili_id: string;
    golongan_darah_id: string;
    disabilitas_id: string;
    dusun_id: string;
    rw_id: string;
    rt_id: string;
    alamat: string;
    domisili_luar: boolean;
    punya_ktp: boolean;
    punya_kk: boolean;
    nama_ayah: string;
    nama_ibu: string;
    telepon: string;
    status_aktif: string;
    peristiwa_jenis: string;
    peristiwa_tanggal: string;
    peristiwa_asal: string;
    peristiwa_keterangan: string;
    foto: File | null;
    hapus_foto: boolean;
    [key: string]: string | boolean | File | null;
}

type KolomKategori =
    | 'agama_id'
    | 'pendidikan_id'
    | 'pekerjaan_id'
    | 'status_perkawinan_id'
    | 'hubungan_keluarga_id'
    | 'status_domisili_id'
    | 'golongan_darah_id'
    | 'disabilitas_id';

const KATEGORI_WAJIB: [KolomKategori, string, string][] = [
    ['agama_id', 'agama', 'Agama'],
    ['pendidikan_id', 'pendidikan', 'Pendidikan'],
    ['pekerjaan_id', 'pekerjaan', 'Pekerjaan'],
    ['status_perkawinan_id', 'status_perkawinan', 'Status perkawinan'],
    ['hubungan_keluarga_id', 'hubungan_keluarga', 'Hubungan keluarga'],
    ['status_domisili_id', 'status_domisili', 'Status domisili'],
];

const KATEGORI_OPSIONAL: [KolomKategori, string, string][] = [
    ['golongan_darah_id', 'golongan_darah', 'Golongan darah'],
    ['disabilitas_id', 'disabilitas', 'Disabilitas'],
];

function dataAwal(penduduk: DataPenduduk | null): DataForm {
    const teks = (nilai: string | number | null | undefined) =>
        nilai === null || nilai === undefined ? '' : String(nilai);
    return {
        keluarga_id: teks(penduduk?.keluarga_id),
        nik: penduduk?.nik ?? '',
        nama: penduduk?.nama ?? '',
        jenis_kelamin: penduduk?.jenis_kelamin ?? '',
        tempat_lahir: penduduk?.tempat_lahir ?? '',
        tanggal_lahir: penduduk?.tanggal_lahir ?? '',
        agama_id: teks(penduduk?.agama_id),
        pendidikan_id: teks(penduduk?.pendidikan_id),
        pekerjaan_id: teks(penduduk?.pekerjaan_id),
        status_perkawinan_id: teks(penduduk?.status_perkawinan_id),
        hubungan_keluarga_id: teks(penduduk?.hubungan_keluarga_id),
        status_domisili_id: teks(penduduk?.status_domisili_id),
        golongan_darah_id: teks(penduduk?.golongan_darah_id),
        disabilitas_id: teks(penduduk?.disabilitas_id),
        dusun_id: teks(penduduk?.dusun_id),
        rw_id: teks(penduduk?.rw_id),
        rt_id: teks(penduduk?.rt_id),
        alamat: penduduk?.alamat ?? '',
        domisili_luar: penduduk?.domisili_luar ?? false,
        punya_ktp: penduduk?.punya_ktp ?? false,
        punya_kk: penduduk?.punya_kk ?? false,
        nama_ayah: penduduk?.nama_ayah ?? '',
        nama_ibu: penduduk?.nama_ibu ?? '',
        telepon: penduduk?.telepon ?? '',
        status_aktif: penduduk?.status_aktif ?? 'aktif',
        peristiwa_jenis: '',
        peristiwa_tanggal: '',
        peristiwa_asal: '',
        peristiwa_keterangan: '',
        foto: null,
        hapus_foto: false,
    };
}

export default function Form() {
    const { penduduk, wilayah, kategori, keluarga_terpilih, auth } =
        usePage<PropsBersama & FormProps>().props;
    const form = useForm<DataForm>(dataAwal(penduduk));
    const galat = form.errors as Partial<Record<string, string>>;
    const penggunaId = auth.user?.id ?? 0;
    const kunci = kunciDraf('penduduk', penggunaId, penduduk?.id ?? null);
    const drafDimuat = useRef(false);
    const [keluargaTerpilih, setKeluargaTerpilih] =
        useState<PilihanKeluarga | null>(keluarga_terpilih);
    const [kataCariKeluarga, setKataCariKeluarga] = useState('');
    const [hasilKeluarga, setHasilKeluarga] = useState<PilihanKeluarga[]>([]);
    const [mencariKeluarga, setMencariKeluarga] = useState(false);
    const [galatCariKeluarga, setGalatCariKeluarga] = useState(false);
    const formRef = useRef<HTMLFormElement>(null);

    /* Ubah satu kolom sekaligus menghapus galat kolom itu. */
    function ubah<K extends keyof DataForm>(kolom: K, nilai: DataForm[K]) {
        form.setData(kolom as string, nilai);
        form.clearErrors(kolom as string);
    }

    /* Autocomplete keluarga ke server, nomor KK tetap tersamar. */
    useEffect(() => {
        if (kataCariKeluarga.trim() === '') {
            setHasilKeluarga([]);
            return;
        }
        setMencariKeluarga(true);
        setGalatCariKeluarga(false);
        const penunda = window.setTimeout(() => {
            cariServer<PilihanKeluarga>('/admin/penduduk/cari-keluarga', {
                q: kataCariKeluarga.trim(),
            })
                .then(setHasilKeluarga)
                .catch(() => setGalatCariKeluarga(true))
                .finally(() => setMencariKeluarga(false));
        }, 300);
        return () => window.clearTimeout(penunda);
    }, [kataCariKeluarga]);

    function pilihKeluarga(item: PilihanKeluarga | null) {
        setKeluargaTerpilih(item);
        if (item === null) {
            ubah('keluarga_id', '');
        } else {
            // Wilayah, alamat, dan domisili luar mengikuti keluarga
            // KK terpilih; nilai keluarga yang kosong tidak menimpa
            // isian operator.
            form.setData({
                ...form.data,
                keluarga_id: String(item.id),
                dusun_id:
                    item.dusun_id === null
                        ? form.data.dusun_id
                        : String(item.dusun_id),
                rw_id:
                    item.rw_id === null ? form.data.rw_id : String(item.rw_id),
                rt_id:
                    item.rt_id === null ? form.data.rt_id : String(item.rt_id),
                alamat: item.alamat ?? form.data.alamat,
                domisili_luar: item.domisili_luar ?? form.data.domisili_luar,
            });
            form.clearErrors(
                'keluarga_id',
                'dusun_id',
                'rw_id',
                'rt_id',
                'alamat',
                'domisili_luar',
            );
        }
        setKataCariKeluarga('');
        setHasilKeluarga([]);
    }

    /*
     * Peringatan bila wilayah/alamat form berbeda dari keluarga KK
     * terpilih, misalnya sesudah operator mengubahnya manual.
     */
    const bedaDariKeluarga = (() => {
        if (
            keluargaTerpilih === null ||
            form.data.keluarga_id !== String(keluargaTerpilih.id)
        ) {
            return null;
        }
        const bedaWilayah =
            (keluargaTerpilih.dusun_id !== null &&
                form.data.dusun_id !== String(keluargaTerpilih.dusun_id)) ||
            (keluargaTerpilih.rw_id !== null &&
                form.data.rw_id !== String(keluargaTerpilih.rw_id)) ||
            (keluargaTerpilih.rt_id !== null &&
                form.data.rt_id !== String(keluargaTerpilih.rt_id));
        const bedaAlamat =
            keluargaTerpilih.alamat !== null &&
            form.data.alamat.trim() !== keluargaTerpilih.alamat.trim();
        if (!bedaWilayah && !bedaAlamat) {
            return null;
        }
        const wilayahKeluarga = [
            keluargaTerpilih.dusun ? `Dusun ${keluargaTerpilih.dusun}` : null,
            keluargaTerpilih.rw ? `RW ${keluargaTerpilih.rw}` : null,
            keluargaTerpilih.rt ? `RT ${keluargaTerpilih.rt}` : null,
        ]
            .filter(Boolean)
            .join(', ');
        return { bedaWilayah, bedaAlamat, wilayahKeluarga };
    })();

    /*
     * Draf terikat akun dan versi data. NIK dan foto tidak disimpan;
     * draf akun lain atau versi lama dibuang.
     */
    useEffect(() => {
        try {
            const mentah = window.localStorage.getItem(kunci);
            if (mentah) {
                const draf = JSON.parse(mentah) as {
                    pengguna_id?: number;
                    versi?: number | null;
                    data?: Partial<DataForm>;
                };
                if (
                    draf.pengguna_id === penggunaId &&
                    draf.versi === (penduduk?.versi ?? null) &&
                    draf.data &&
                    typeof draf.data === 'object'
                ) {
                    const bersih = { ...dataAwal(penduduk) };
                    for (const [kolom, nilai] of Object.entries(draf.data)) {
                        if (
                            kolom in bersih &&
                            kolom !== 'nik' &&
                            kolom !== 'foto' &&
                            (typeof nilai === 'string' ||
                                typeof nilai === 'boolean')
                        ) {
                            (bersih as Record<string, unknown>)[kolom] = nilai;
                        }
                    }
                    form.setData(bersih);
                    if (
                        bersih.keluarga_id !==
                        String(keluarga_terpilih?.id ?? '')
                    ) {
                        setKeluargaTerpilih(null);
                    }
                    toast.info(
                        'Draf isian sebelumnya dimuat. NIK dan foto perlu diisi ulang bila berubah.',
                    );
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
        const { nik: _nik, foto: _foto, ...isiDraf } = form.data;
        try {
            window.localStorage.setItem(
                kunci,
                JSON.stringify({
                    pengguna_id: penggunaId,
                    versi: penduduk?.versi ?? null,
                    data: isiDraf,
                }),
            );
        } catch {
            // Penyimpanan lokal penuh atau tidak tersedia; formulir
            // tetap dapat dikirim tanpa draf.
        }
    }, [form.data, kunci, penggunaId, penduduk?.versi]);

    function kirim(event: FormEvent) {
        event.preventDefault();
        const angka = (nilai: string) => (nilai === '' ? null : Number(nilai));
        form.transform((data) => ({
            ...data,
            keluarga_id: angka(data.keluarga_id),
            agama_id: angka(data.agama_id),
            pendidikan_id: angka(data.pendidikan_id),
            pekerjaan_id: angka(data.pekerjaan_id),
            status_perkawinan_id: angka(data.status_perkawinan_id),
            hubungan_keluarga_id: angka(data.hubungan_keluarga_id),
            status_domisili_id: angka(data.status_domisili_id),
            golongan_darah_id: angka(data.golongan_darah_id),
            disabilitas_id: angka(data.disabilitas_id),
            dusun_id: angka(data.dusun_id),
            rw_id: angka(data.rw_id),
            rt_id: angka(data.rt_id),
            ...(penduduk
                ? { _method: 'patch', versi: penduduk.versi }
                : {}),
        }));
        const pilihan = {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                window.localStorage.removeItem(kunci);
                toast.success(
                    penduduk
                        ? 'Data penduduk berhasil diperbarui.'
                        : 'Penduduk berhasil ditambahkan.',
                );
            },
            onError: (galatBaru: Record<string, string>) => {
                if (galatBaru.versi) {
                    toast.error(galatBaru.versi);
                }
                // Gulir dan fokus ke galat pertama menurut urutan
                // tampil di halaman, bukan urutan kunci dari server.
                // Galat keluarga_id tampil di kolom cari_keluarga.
                const idTujuan = new Set(
                    Object.keys(galatBaru).map((kolom) =>
                        kolom === 'keluarga_id' ? 'cari_keluarga' : kolom,
                    ),
                );
                window.requestAnimationFrame(() => {
                    const elemen = formRef.current
                        ? Array.from(
                              formRef.current.querySelectorAll<HTMLElement>(
                                  '[id]',
                              ),
                          ).find((el) => idTujuan.has(el.id))
                        : undefined;
                    if (!elemen) {
                        return;
                    }
                    elemen.scrollIntoView({
                        behavior: 'smooth',
                        block: 'center',
                    });
                    if (
                        elemen instanceof HTMLInputElement ||
                        elemen instanceof HTMLSelectElement ||
                        elemen instanceof HTMLTextAreaElement ||
                        elemen instanceof HTMLButtonElement ||
                        elemen.tabIndex >= 0
                    ) {
                        elemen.focus({ preventScroll: true });
                    }
                });
            },
        };
        if (penduduk) {
            form.post(`/admin/penduduk/${penduduk.id}`, pilihan);
        } else {
            form.post('/admin/penduduk', pilihan);
        }
    }

    const judul = penduduk ? 'Ubah Penduduk' : 'Tambah Penduduk';

    return (
        <AdminLayout judul={judul}>
            <Head title={judul} />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                {judul}
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Kolom tanpa tanda opsional wajib diisi. Isian tersimpan
                sebagai draf di perangkat ini untuk akun Anda, kecuali NIK
                dan foto.
            </p>

            <form
                ref={formRef}
                onSubmit={kirim}
                noValidate
                className="mt-6 flex flex-col gap-6"
            >
                <section
                    aria-label="Identitas"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Identitas</h2>
                    {penduduk && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            Nama, NIK, jenis kelamin, serta tempat dan
                            tanggal lahir adalah data penting: ubah lewat
                            peristiwa perubahan data di halaman peristiwa
                            penduduk.
                        </p>
                    )}
                    <div className="mt-4 grid gap-x-4 gap-y-5 sm:grid-cols-2 lg:grid-cols-3">
                        <Kolom
                            id="nama"
                            label="Nama lengkap"
                            galat={galat.nama}
                        >
                            <Input
                                id="nama"
                                autoFocus={!penduduk}
                                readOnly={Boolean(penduduk)}
                                value={form.data.nama}
                                aria-invalid={Boolean(galat.nama)}
                                onChange={(e) => ubah('nama', e.target.value)}
                            />
                        </Kolom>
                        <Kolom
                            id="nik"
                            label="NIK"
                            galat={galat.nik}
                            bantuan="16 digit angka, unik untuk setiap penduduk."
                        >
                            <Input
                                id="nik"
                                readOnly={Boolean(penduduk)}
                                inputMode="numeric"
                                autoComplete="off"
                                maxLength={16}
                                value={form.data.nik}
                                aria-invalid={Boolean(galat.nik)}
                                onChange={(e) =>
                                    ubah(
                                        'nik',
                                        e.target.value.replace(/\D/g, ''),
                                    )
                                }
                            />
                        </Kolom>
                        <Kolom
                            id="jenis_kelamin"
                            label="Jenis kelamin"
                            galat={galat.jenis_kelamin}
                        >
                            <NativeSelect
                                id="jenis_kelamin"
                                disabled={Boolean(penduduk)}
                                value={form.data.jenis_kelamin}
                                aria-invalid={Boolean(galat.jenis_kelamin)}
                                onChange={(e) =>
                                    ubah('jenis_kelamin', e.target.value)
                                }
                            >
                                <option value="">Pilih jenis kelamin</option>
                                <option value="L">Laki-laki</option>
                                <option value="P">Perempuan</option>
                            </NativeSelect>
                        </Kolom>
                        {penduduk ? (
                            <Kolom
                                id="status_aktif"
                                label="Status aktif"
                                galat={galat.status_aktif}
                                bantuan="Berubah lewat peristiwa penduduk."
                            >
                                <p
                                    id="status_aktif"
                                    className="flex min-h-11 items-center rounded-md border border-border bg-muted px-3 py-2 font-medium"
                                >
                                    {LABEL_STATUS_AKTIF[
                                        form.data.status_aktif
                                    ] ?? form.data.status_aktif}
                                </p>
                            </Kolom>
                        ) : (
                            <Kolom
                                id="peristiwa_jenis"
                                label="Pencatatan awal"
                                galat={galat.peristiwa_jenis}
                                bantuan="Tercatat sebagai peristiwa pertama."
                            >
                                <NativeSelect
                                    id="peristiwa_jenis"
                                    value={form.data.peristiwa_jenis}
                                    onChange={(e) =>
                                        ubah(
                                            'peristiwa_jenis',
                                            e.target.value,
                                        )
                                    }
                                >
                                    <option value="">
                                        Data awal (tanpa peristiwa)
                                    </option>
                                    <option value="lahir">Kelahiran</option>
                                    <option value="pindah_datang">
                                        Pindah datang
                                    </option>
                                </NativeSelect>
                            </Kolom>
                        )}
                        {!penduduk && form.data.peristiwa_jenis !== '' && (
                            <>
                                <Kolom
                                    id="peristiwa_tanggal"
                                    label="Tanggal peristiwa"
                                    galat={galat.peristiwa_tanggal}
                                    bantuan={
                                        form.data.peristiwa_jenis === 'lahir'
                                            ? 'Harus sama dengan tanggal lahir.'
                                            : undefined
                                    }
                                >
                                    <InputTanggal
                                        id="peristiwa_tanggal"
                                        value={form.data.peristiwa_tanggal}
                                        aria-invalid={Boolean(
                                            galat.peristiwa_tanggal,
                                        )}
                                        onChange={(iso) =>
                                            ubah(
                                                'peristiwa_tanggal',
                                                iso,
                                            )
                                        }
                                    />
                                </Kolom>
                                {form.data.peristiwa_jenis ===
                                    'pindah_datang' && (
                                    <Kolom
                                        id="peristiwa_asal"
                                        label="Asal pindah (opsional)"
                                        galat={galat.peristiwa_asal}
                                    >
                                        <Input
                                            id="peristiwa_asal"
                                            value={form.data.peristiwa_asal}
                                            onChange={(e) =>
                                                ubah(
                                                    'peristiwa_asal',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </Kolom>
                                )}
                            </>
                        )}
                        <Kolom
                            id="tempat_lahir"
                            label="Tempat lahir"
                            galat={galat.tempat_lahir}
                        >
                            <Input
                                id="tempat_lahir"
                                readOnly={Boolean(penduduk)}
                                value={form.data.tempat_lahir}
                                aria-invalid={Boolean(galat.tempat_lahir)}
                                onChange={(e) =>
                                    ubah('tempat_lahir', e.target.value)
                                }
                            />
                        </Kolom>
                        <Kolom
                            id="tanggal_lahir"
                            label="Tanggal lahir"
                            galat={galat.tanggal_lahir}
                        >
                            <InputTanggal
                                id="tanggal_lahir"
                                readOnly={Boolean(penduduk)}
                                value={form.data.tanggal_lahir}
                                aria-invalid={Boolean(galat.tanggal_lahir)}
                                onChange={(iso) =>
                                    ubah('tanggal_lahir', iso)
                                }
                            />
                        </Kolom>
                    </div>
                </section>

                <section
                    aria-label="Kategori"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Kategori</h2>
                    <div className="mt-4 grid gap-x-4 gap-y-5 sm:grid-cols-2 lg:grid-cols-3">
                        {KATEGORI_WAJIB.map(([kolom, jenis, label]) => (
                            <Kolom
                                key={kolom}
                                id={kolom}
                                label={label}
                                galat={galat[kolom]}
                            >
                                <NativeSelect
                                    id={kolom}
                                    value={String(form.data[kolom])}
                                    aria-invalid={Boolean(galat[kolom])}
                                    onChange={(e) =>
                                        ubah(kolom, e.target.value)
                                    }
                                >
                                    <option value="">Pilih {label.toLowerCase()}</option>
                                    {(kategori[jenis] ?? []).map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.nama}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Kolom>
                        ))}
                        {KATEGORI_OPSIONAL.map(([kolom, jenis, label]) => (
                            <Kolom
                                key={kolom}
                                id={kolom}
                                label={`${label} (opsional)`}
                                galat={galat[kolom]}
                            >
                                <NativeSelect
                                    id={kolom}
                                    value={String(form.data[kolom])}
                                    aria-invalid={Boolean(galat[kolom])}
                                    onChange={(e) =>
                                        ubah(kolom, e.target.value)
                                    }
                                >
                                    <option value="">Tidak diisi</option>
                                    {(kategori[jenis] ?? []).map((item) => (
                                        <option key={item.id} value={item.id}>
                                            {item.nama}
                                        </option>
                                    ))}
                                </NativeSelect>
                            </Kolom>
                        ))}
                    </div>
                </section>

                <section
                    aria-label="Wilayah dan keluarga"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Wilayah dan Keluarga</h2>
                    {wilayah.length === 0 && (
                        <p role="alert" className="mt-3 text-sm text-destructive">
                            Wilayah belum diisi. Tambahkan dusun, RW, dan RT
                            pada menu Wilayah terlebih dahulu.
                        </p>
                    )}
                    <div className="mt-4 grid gap-x-4 gap-y-5 sm:grid-cols-2 lg:grid-cols-3">
                        <PilihanWilayah
                            wilayah={wilayah}
                            nilai={form.data}
                            galat={galat}
                            onUbah={(nilai) => {
                                form.setData({ ...form.data, ...nilai });
                                form.clearErrors('dusun_id', 'rw_id', 'rt_id');
                            }}
                        />
                        <Kolom
                            id="cari_keluarga"
                            label="Keluarga (opsional)"
                            galat={galat.keluarga_id}
                            bantuan="Kosongkan bila belum terdaftar dalam KK."
                        >
                            {form.data.keluarga_id !== '' ? (
                                <div
                                    id="cari_keluarga"
                                    tabIndex={-1}
                                    className="flex min-h-11 flex-wrap items-center justify-between gap-2 rounded-md border border-input px-3 py-2 outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring"
                                >
                                    <span className="min-w-0 text-sm font-medium break-words">
                                        {keluargaTerpilih
                                            ? `${keluargaTerpilih.nomor_kk_masked ?? 'Tanpa nomor KK'}${keluargaTerpilih.kepala ? `, kepala ${keluargaTerpilih.kepala}` : ''}${keluargaTerpilih.alamat ? `, ${keluargaTerpilih.alamat}` : ''}${keluargaTerpilih.dusun ? `, Dusun ${keluargaTerpilih.dusun}` : ''}${keluargaTerpilih.rw ? ` RW ${keluargaTerpilih.rw}` : ''}${keluargaTerpilih.rt ? ` RT ${keluargaTerpilih.rt}` : ''}`
                                            : `Keluarga terpilih dari draf (id ${form.data.keluarga_id})`}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() => pilihKeluarga(null)}
                                    >
                                        Tanpa KK
                                    </Button>
                                </div>
                            ) : (
                                <>
                                    <Input
                                        id="cari_keluarga"
                                        value={kataCariKeluarga}
                                        onChange={(e) => {
                                            setKataCariKeluarga(e.target.value);
                                            form.clearErrors('keluarga_id');
                                        }}
                                        placeholder="Nama kepala, alamat, atau nomor KK lengkap 16 digit"
                                        aria-invalid={Boolean(galat.keluarga_id)}
                                    />
                                    {mencariKeluarga && (
                                        <p role="status" className="text-sm text-muted-foreground">
                                            Mencari keluarga…
                                        </p>
                                    )}
                                    {galatCariKeluarga && (
                                        <p role="alert" className="text-sm text-destructive">
                                            Pencarian keluarga gagal. Periksa koneksi lalu coba lagi.
                                        </p>
                                    )}
                                    {!mencariKeluarga &&
                                        kataCariKeluarga.trim() !== '' &&
                                        hasilKeluarga.length === 0 &&
                                        !galatCariKeluarga && (
                                            <p className="text-sm text-muted-foreground">
                                                Tidak ada keluarga yang cocok.
                                            </p>
                                        )}
                                    {hasilKeluarga.length > 0 && (
                                        <ul className="flex flex-col rounded-md border border-border">
                                            {hasilKeluarga.map((item) => (
                                                <li
                                                    key={item.id}
                                                    className="border-b border-border last:border-b-0"
                                                >
                                                    <button
                                                        type="button"
                                                        className="flex min-h-11 w-full cursor-pointer items-center px-3 py-2 text-left text-sm hover:bg-muted"
                                                        onClick={() => pilihKeluarga(item)}
                                                    >
                                                        {item.nomor_kk_masked ?? 'Tanpa nomor KK'}
                                                        {item.kepala ? `, kepala ${item.kepala}` : ''}
                                                        {item.alamat ? `, ${item.alamat}` : ''}
                                                        {item.dusun ? `, Dusun ${item.dusun}` : ''}
                                                        {item.rw ? ` RW ${item.rw}` : ''}
                                                        {item.rt ? ` RT ${item.rt}` : ''}
                                                    </button>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </>
                            )}
                        </Kolom>
                        <Kolom id="alamat" label="Alamat (opsional)" galat={galat.alamat}>
                            <Input
                                id="alamat"
                                value={form.data.alamat}
                                onChange={(e) => ubah('alamat', e.target.value)}
                            />
                        </Kolom>
                    </div>
                    {bedaDariKeluarga && (
                        <p
                            role="status"
                            className="mt-4 rounded-md border border-amber-500/60 bg-amber-500/10 px-3 py-2 text-sm"
                        >
                            Peringatan:{' '}
                            {bedaDariKeluarga.bedaWilayah &&
                            bedaDariKeluarga.bedaAlamat
                                ? 'wilayah dan alamat'
                                : bedaDariKeluarga.bedaWilayah
                                  ? 'wilayah'
                                  : 'alamat'}{' '}
                            pada formulir berbeda dari keluarga KK terpilih
                            {bedaDariKeluarga.wilayahKeluarga
                                ? ` (${bedaDariKeluarga.wilayahKeluarga}${keluargaTerpilih?.alamat ? `, ${keluargaTerpilih.alamat}` : ''})`
                                : keluargaTerpilih?.alamat
                                  ? ` (${keluargaTerpilih.alamat})`
                                  : ''}
                            . Periksa kembali; data tetap dapat disimpan
                            bila memang berbeda.
                        </p>
                    )}
                    <div className="mt-2 grid gap-x-4 gap-y-1 sm:grid-cols-3">
                        {(
                            [
                                ['domisili_luar', 'Domisili di luar desa'],
                                ['punya_ktp', 'Memiliki KTP'],
                                ['punya_kk', 'Memiliki KK'],
                            ] as [
                                'domisili_luar' | 'punya_ktp' | 'punya_kk',
                                string,
                            ][]
                        ).map(([kolom, label]) => (
                            <label
                                key={kolom}
                                className="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium"
                            >
                                <input
                                    id={kolom}
                                    type="checkbox"
                                    className="size-5 accent-primary"
                                    checked={Boolean(form.data[kolom])}
                                    onChange={(e) =>
                                        ubah(kolom, e.target.checked)
                                    }
                                />
                                {label}
                            </label>
                        ))}
                    </div>
                </section>

                <section
                    aria-label="Data tambahan"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Data Tambahan</h2>
                    <div className="mt-4 grid gap-x-4 gap-y-5 sm:grid-cols-2 lg:grid-cols-3">
                        <Kolom id="nama_ayah" label="Nama ayah (opsional)" galat={galat.nama_ayah}>
                            <Input
                                id="nama_ayah"
                                value={form.data.nama_ayah}
                                onChange={(e) => ubah('nama_ayah', e.target.value)}
                            />
                        </Kolom>
                        <Kolom id="nama_ibu" label="Nama ibu (opsional)" galat={galat.nama_ibu}>
                            <Input
                                id="nama_ibu"
                                value={form.data.nama_ibu}
                                onChange={(e) => ubah('nama_ibu', e.target.value)}
                            />
                        </Kolom>
                        <Kolom id="telepon" label="Telepon (opsional)" galat={galat.telepon}>
                            <Input
                                id="telepon"
                                type="tel"
                                value={form.data.telepon}
                                aria-invalid={Boolean(galat.telepon)}
                                onChange={(e) => ubah('telepon', e.target.value)}
                            />
                        </Kolom>
                        <div className="flex min-w-0 flex-col gap-2">
                            <Label htmlFor="foto">Foto (opsional)</Label>
                            {penduduk?.foto_url && (
                                <img
                                    src={penduduk.foto_url}
                                    alt={`Foto ${penduduk.nama}`}
                                    width={96}
                                    height={96}
                                    className="size-24 rounded-md border border-border object-cover"
                                />
                            )}
                            <PilihBerkas
                                id="foto"
                                accept="image/jpeg,image/png,image/webp"
                                berkas={form.data.foto}
                                ariaInvalid={Boolean(galat.foto)}
                                teksKosong="Belum ada foto dipilih"
                                onPilih={(berkas) =>
                                    ubah('foto', berkas)
                                }
                            />
                            <p className="text-sm text-muted-foreground">
                                JPG, PNG, atau WebP, maksimal 2 MB. Foto
                                disimpan privat dan metadata EXIF dibuang.
                            </p>
                            {penduduk?.foto_url && !form.data.foto && (
                                <label className="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        className="size-5 accent-primary"
                                        checked={form.data.hapus_foto}
                                        onChange={(e) =>
                                            ubah(
                                                'hapus_foto',
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    Hapus foto saat ini tanpa mengganti
                                </label>
                            )}
                            {galat.foto && (
                                <p role="alert" className="text-sm text-destructive">
                                    {galat.foto}
                                </p>
                            )}
                        </div>
                    </div>
                </section>

                {galat.versi && (
                    <p
                        role="alert"
                        className="rounded-md border border-destructive/50 bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    >
                        {galat.versi}
                    </p>
                )}

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Menyimpan…'
                            : penduduk
                              ? 'Simpan Perubahan'
                              : 'Tambah Penduduk'}
                    </Button>
                    <Link
                        href={penduduk ? `/admin/penduduk/${penduduk.id}` : '/admin/penduduk'}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AdminLayout>
    );
}
