import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState, type FormEvent } from 'react';

import { Kolom, PilihanWilayah } from '@/components/kolom-form';
import { Button, buttonVariants } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { cariServer } from '@/lib/cari-server';
import { kunciDraf } from '@/lib/draf';
import type { Dusun } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface DataKeluarga {
    id: number;
    versi: number;
    nomor_kk: string | null;
    kepala_keluarga_id: number | null;
    alamat: string | null;
    dusun_id: number | null;
    rw_id: number | null;
    rt_id: number | null;
    domisili_luar: boolean;
    anggota_ids: number[];
}

interface CalonAnggota {
    id: number;
    nama: string;
    nik_masked: string | null;
    anggota: boolean;
}

interface FormProps {
    keluarga: DataKeluarga | null;
    wilayah: Dusun[];
    anggota_terpilih: CalonAnggota[];
    [key: string]: unknown;
}

interface DataForm {
    nomor_kk: string;
    kepala_keluarga_id: string;
    alamat: string;
    dusun_id: string;
    rw_id: string;
    rt_id: string;
    domisili_luar: boolean;
    anggota_ids: number[];
    [key: string]: string | boolean | number[];
}

function dataAwal(keluarga: DataKeluarga | null): DataForm {
    const teks = (nilai: number | string | null | undefined) =>
        nilai === null || nilai === undefined ? '' : String(nilai);
    return {
        nomor_kk: keluarga?.nomor_kk ?? '',
        kepala_keluarga_id: teks(keluarga?.kepala_keluarga_id),
        alamat: keluarga?.alamat ?? '',
        dusun_id: teks(keluarga?.dusun_id),
        rw_id: teks(keluarga?.rw_id),
        rt_id: teks(keluarga?.rt_id),
        domisili_luar: keluarga?.domisili_luar ?? false,
        anggota_ids: keluarga?.anggota_ids ?? [],
    };
}

export default function Form() {
    const { keluarga, wilayah, anggota_terpilih, auth } =
        usePage<PropsBersama & FormProps>().props;
    const form = useForm<DataForm>(dataAwal(keluarga));
    const galat = form.errors as Partial<Record<string, string>>;
    const [cariAnggota, setCariAnggota] = useState('');
    const [hasilCari, setHasilCari] = useState<CalonAnggota[]>([]);
    const [mencari, setMencari] = useState(false);
    const [galatCari, setGalatCari] = useState(false);
    // Nama anggota yang sudah dikenal (terpilih dari server atau hasil
    // pencarian) agar anggota terpilih selalu tampil walau hasil
    // pencarian berubah.
    const [dikenal, setDikenal] = useState<Record<number, CalonAnggota>>(() =>
        Object.fromEntries(anggota_terpilih.map((item) => [item.id, item])),
    );
    const penggunaId = auth.user?.id ?? 0;
    const kunci = kunciDraf('keluarga', penggunaId, keluarga?.id ?? null);
    const drafDimuat = useRef(false);

    /* Draf terikat akun dan versi; nomor KK tidak ikut disimpan. */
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
                    draf.versi === (keluarga?.versi ?? null) &&
                    draf.data &&
                    typeof draf.data === 'object'
                ) {
                    const bersih = { ...dataAwal(keluarga) };
                    for (const [kolom, nilai] of Object.entries(draf.data)) {
                        if (kolom === 'nomor_kk' || !(kolom in bersih)) {
                            continue;
                        }
                        if (
                            kolom === 'anggota_ids' &&
                            Array.isArray(nilai) &&
                            nilai.every((item) => typeof item === 'number')
                        ) {
                            bersih.anggota_ids = nilai;
                        } else if (
                            typeof nilai === 'string' ||
                            typeof nilai === 'boolean'
                        ) {
                            (bersih as Record<string, unknown>)[kolom] = nilai;
                        }
                    }
                    form.setData(bersih);
                    toast.info(
                        'Draf isian sebelumnya dimuat. Nomor KK perlu diisi ulang bila berubah.',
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
        const { nomor_kk: _nomorKk, ...isiDraf } = form.data;
        try {
            window.localStorage.setItem(
                kunci,
                JSON.stringify({
                    pengguna_id: penggunaId,
                    versi: keluarga?.versi ?? null,
                    data: isiDraf,
                }),
            );
        } catch {
            // Draf gagal disimpan tidak menghalangi pengiriman formulir.
        }
    }, [form.data, kunci, penggunaId, keluarga?.versi]);

    /* Autocomplete calon anggota ke server, NIK tetap tersamar. */
    useEffect(() => {
        setMencari(true);
        setGalatCari(false);
        const penunda = window.setTimeout(() => {
            cariServer<CalonAnggota>('/admin/keluarga/cari-anggota', {
                q: cariAnggota.trim(),
                ...(keluarga
                    ? { keluarga_id: String(keluarga.id) }
                    : {}),
            })
                .then((hasil) => {
                    setHasilCari(hasil);
                    setDikenal((sebelum) => ({
                        ...sebelum,
                        ...Object.fromEntries(
                            hasil.map((item) => [item.id, item]),
                        ),
                    }));
                })
                .catch(() => setGalatCari(true))
                .finally(() => setMencari(false));
        }, 300);
        return () => window.clearTimeout(penunda);
    }, [cariAnggota, keluarga]);

    const anggotaTerpilih = useMemo(
        () =>
            form.data.anggota_ids.map(
                (id) =>
                    dikenal[id] ?? {
                        id,
                        nama: `Penduduk terpilih (id ${id})`,
                        nik_masked: null,
                        anggota: true,
                    },
            ),
        [form.data.anggota_ids, dikenal],
    );

    const calonTampil = useMemo(() => {
        const terpilih = new Set(form.data.anggota_ids);
        return [
            ...anggotaTerpilih,
            ...hasilCari.filter((calon) => !terpilih.has(calon.id)),
        ];
    }, [anggotaTerpilih, hasilCari, form.data.anggota_ids]);

    function alihAnggota(id: number, terpilih: boolean) {
        const anggota = terpilih
            ? [...form.data.anggota_ids, id]
            : form.data.anggota_ids.filter((item) => item !== id);
        form.setData({
            ...form.data,
            anggota_ids: anggota,
            kepala_keluarga_id:
                !terpilih && form.data.kepala_keluarga_id === String(id)
                    ? ''
                    : form.data.kepala_keluarga_id,
        });
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        const angka = (nilai: string) => (nilai === '' ? null : Number(nilai));
        form.transform((data) => ({
            nomor_kk: data.nomor_kk === '' ? null : data.nomor_kk,
            kepala_keluarga_id: angka(data.kepala_keluarga_id),
            alamat: data.alamat,
            dusun_id: angka(data.dusun_id),
            rw_id: angka(data.rw_id),
            rt_id: angka(data.rt_id),
            domisili_luar: data.domisili_luar,
            anggota_ids: data.anggota_ids,
            ...(keluarga ? { _method: 'patch', versi: keluarga.versi } : {}),
        }));
        const pilihan = {
            preserveScroll: true,
            onSuccess: () => {
                window.localStorage.removeItem(kunci);
                toast.success(
                    keluarga
                        ? 'Data keluarga berhasil diperbarui.'
                        : 'Keluarga berhasil ditambahkan.',
                );
            },
            onError: (galatBaru: Record<string, string>) => {
                if (galatBaru.versi) {
                    toast.error(galatBaru.versi);
                }
            },
        };
        if (keluarga) {
            form.post(`/admin/keluarga/${keluarga.id}`, pilihan);
        } else {
            form.post('/admin/keluarga', pilihan);
        }
    }

    const judul = keluarga ? 'Ubah Keluarga' : 'Tambah Keluarga';

    return (
        <AdminLayout judul={judul}>
            <Head title={judul} />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                {judul}
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Nomor KK boleh kosong, tetapi bila diisi harus belum
                dipakai keluarga lain. Kepala keluarga, dusun, RW, RT,
                dan minimal kepala sebagai anggota wajib diisi. Isian
                tersimpan sebagai draf untuk akun Anda, kecuali nomor KK.
            </p>

            <form onSubmit={kirim} noValidate className="mt-6 flex flex-col gap-6">
                <section
                    aria-label="Data keluarga"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Data Keluarga</h2>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <Kolom
                            id="nomor_kk"
                            label="Nomor KK (opsional)"
                            galat={galat.nomor_kk}
                            bantuan="16 digit angka dan belum dipakai keluarga lain. Kosongkan bila belum ada KK."
                        >
                            <Input
                                id="nomor_kk"
                                inputMode="numeric"
                                autoComplete="off"
                                maxLength={16}
                                value={form.data.nomor_kk}
                                aria-invalid={Boolean(galat.nomor_kk)}
                                onChange={(e) =>
                                    form.setData(
                                        'nomor_kk',
                                        e.target.value.replace(/\D/g, ''),
                                    )
                                }
                            />
                        </Kolom>
                        <Kolom id="alamat" label="Alamat" galat={galat.alamat}>
                            <Input
                                id="alamat"
                                autoFocus
                                value={form.data.alamat}
                                aria-invalid={Boolean(galat.alamat)}
                                onChange={(e) =>
                                    form.setData('alamat', e.target.value)
                                }
                            />
                        </Kolom>
                    </div>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <PilihanWilayah
                            wilayah={wilayah}
                            nilai={form.data}
                            galat={galat}
                            onUbah={(nilai) =>
                                form.setData({ ...form.data, ...nilai })
                            }
                        />
                    </div>
                    <label className="mt-4 flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
                        <input
                            type="checkbox"
                            className="size-5 accent-primary"
                            checked={form.data.domisili_luar}
                            onChange={(e) =>
                                form.setData('domisili_luar', e.target.checked)
                            }
                        />
                        Keluarga berdomisili di luar desa
                    </label>
                    {/* Peringatan hanya bila nilai lama yang sudah
                        terisi berubah; melengkapi alamat atau wilayah
                        lama yang kosong bukan perubahan yang perlu
                        diperingatkan. */}
                    {keluarga &&
                        (((keluarga.alamat ?? '') !== '' &&
                            form.data.alamat !== keluarga.alamat) ||
                            (keluarga.dusun_id !== null &&
                                form.data.dusun_id !==
                                    String(keluarga.dusun_id)) ||
                            (keluarga.rw_id !== null &&
                                form.data.rw_id !== String(keluarga.rw_id)) ||
                            (keluarga.rt_id !== null &&
                                form.data.rt_id !== String(keluarga.rt_id))) && (
                            <p
                                role="status"
                                className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm leading-relaxed"
                            >
                                Alamat atau wilayah keluarga berubah.
                                Alamat dan wilayah tiap anggota tidak ikut
                                berubah; ubah data anggota satu per satu
                                bila mereka ikut pindah.
                            </p>
                        )}
                </section>

                <section
                    aria-label="Anggota keluarga"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
                >
                    <h2 className="text-lg font-bold">Anggota Keluarga</h2>
                    <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                        Calon anggota adalah penduduk aktif yang belum
                        terdaftar dalam keluarga, ditambah anggota keluarga
                        ini. Pilih minimal kepala keluarga sebagai
                        anggota. Cari dari nama atau NIK lengkap; hasil
                        dibatasi 20 nama dan anggota terpilih selalu
                        tampil. Terpilih{' '}
                        {form.data.anggota_ids.length} orang.
                    </p>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <Kolom id="cari_anggota" label="Cari calon anggota">
                            <Input
                                id="cari_anggota"
                                value={cariAnggota}
                                onChange={(e) => setCariAnggota(e.target.value)}
                                placeholder="Ketik nama, atau NIK lengkap 16 digit"
                            />
                        </Kolom>
                        <Kolom
                            id="kepala_keluarga_id"
                            label="Kepala keluarga"
                            galat={galat.kepala_keluarga_id}
                            bantuan="Wajib dipilih dari anggota yang dicentang. Bila kepala diganti, hubungan kepala lama otomatis menjadi Famili Lain."
                        >
                            <NativeSelect
                                id="kepala_keluarga_id"
                                value={form.data.kepala_keluarga_id}
                                aria-invalid={Boolean(galat.kepala_keluarga_id)}
                                onChange={(e) =>
                                    form.setData(
                                        'kepala_keluarga_id',
                                        e.target.value,
                                    )
                                }
                            >
                                <option value="">Pilih kepala keluarga</option>
                                {anggotaTerpilih.map((anggota) => (
                                    <option key={anggota.id} value={anggota.id}>
                                        {anggota.nama}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Kolom>
                    </div>
                    {galat.anggota_ids && (
                        <p role="alert" className="mt-3 text-sm text-destructive">
                            {galat.anggota_ids}
                        </p>
                    )}
                    <div className="mt-4 max-h-96 overflow-y-auto rounded-md border border-border">
                        {galatCari ? (
                            <DataState
                                keadaan="galat"
                                keterangan="Pencarian calon anggota gagal. Periksa koneksi lalu ubah kata pencarian untuk mencoba lagi."
                            />
                        ) : mencari && calonTampil.length === 0 ? (
                            <DataState keadaan="memuat" />
                        ) : calonTampil.length === 0 ? (
                            <DataState
                                keadaan="kosong"
                                judul="Tidak ada calon anggota yang cocok"
                                keterangan="Tambahkan data penduduk terlebih dahulu, lepaskan penduduk dari keluarganya, atau ubah kata pencarian."
                            />
                        ) : (
                            <ul className="flex flex-col">
                                {calonTampil.map((calon) => (
                                    <li
                                        key={calon.id}
                                        className="border-b border-border last:border-b-0"
                                    >
                                        <label className="flex min-h-11 cursor-pointer items-center gap-3 px-3 py-2">
                                            <input
                                                type="checkbox"
                                                className="size-5 shrink-0 accent-primary"
                                                checked={form.data.anggota_ids.includes(
                                                    calon.id,
                                                )}
                                                onChange={(e) =>
                                                    alihAnggota(
                                                        calon.id,
                                                        e.target.checked,
                                                    )
                                                }
                                            />
                                            <span className="min-w-0">
                                                <span className="block truncate font-medium">
                                                    {calon.nama}
                                                </span>
                                                <span className="block text-sm text-muted-foreground">
                                                    {calon.nik_masked
                                                        ? `NIK ${calon.nik_masked}`
                                                        : 'NIK tidak ditampilkan'}
                                                    {calon.anggota
                                                        ? ', anggota saat ini'
                                                        : ''}
                                                </span>
                                            </span>
                                        </label>
                                    </li>
                                ))}
                            </ul>
                        )}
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
                            : keluarga
                              ? 'Simpan Perubahan'
                              : 'Tambah Keluarga'}
                    </Button>
                    <Link
                        href={keluarga ? `/admin/keluarga/${keluarga.id}` : '/admin/keluarga'}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AdminLayout>
    );
}
