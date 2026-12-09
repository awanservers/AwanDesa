import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';

import { Kolom, PilihanWilayah } from '@/components/kolom-form';
import { DaftarRiwayat } from '@/components/riwayat-peristiwa';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { cariServer } from '@/lib/cari-server';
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
        form.post(`/penduduk/${pendudukId}/peristiwa/${item.id}/koreksi`, {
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
                    <Input
                        id={`koreksi-tanggal-${item.id}`}
                        type="date"
                        value={form.data.tanggal}
                        aria-invalid={Boolean(galat.tanggal)}
                        onChange={(e) => form.setData('tanggal', e.target.value)}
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
    const { penduduk, riwayat, adalah_kepala, calon_pengganti, wilayah, kategori, izin } =
        usePage<PropsBersama & PeristiwaProps>().props;
    const [koreksiId, setKoreksiId] = useState<number | null>(null);
    const pilihanJenis = JENIS_PER_STATUS[penduduk.status_aktif] ?? [];

    const hariIniLokal = () => {
        const kini = new Date();
        const dua = (n: number) => String(n).padStart(2, '0');
        return `${kini.getFullYear()}-${dua(kini.getMonth() + 1)}-${dua(kini.getDate())}`;
    };
    const form = useForm({
        // Default netral: operator memilih jenis dulu, bukan
        // langsung "Pindah keluar" yang rawan tercatat keliru.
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
        versi: penduduk.versi,
    });
    const galat = form.errors as Partial<Record<string, string>>;
    const jenis = form.data.jenis;
    const [kataCariKeluarga, setKataCariKeluarga] = useState('');
    const [hasilKeluarga, setHasilKeluarga] = useState<
        { id: number; nomor_kk_masked: string | null; kepala: string | null; alamat: string | null }[]
    >([]);
    const [keluargaTujuan, setKeluargaTujuan] = useState<string | null>(null);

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
            }>(
                `/penduduk/cari-keluarga?q=${encodeURIComponent(kataCariKeluarga.trim())}`,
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
        form.post(`/penduduk/${penduduk.id}/peristiwa`, {
            preserveScroll: true,
            onSuccess: (page) => {
                toast.success('Peristiwa berhasil dicatat.');
                // Form kembali bersih dan netral untuk catatan
                // berikutnya, dengan versi penduduk terbaru dari
                // server agar tidak ditolak sebagai data basi.
                const versiBaru = (
                    page.props.penduduk as { versi?: number } | undefined
                )?.versi;
                form.setDefaults({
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
                    versi: versiBaru ?? penduduk.versi,
                });
                form.resetAndClearErrors();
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
                                    ? 'secondary'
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
                    href={`/penduduk/${penduduk.id}`}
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
                                <Input
                                    id="tanggal"
                                    type="date"
                                    value={form.data.tanggal}
                                    aria-invalid={Boolean(galat.tanggal)}
                                    onChange={(e) =>
                                        form.setData('tanggal', e.target.value)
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
                                            : 'Kosongkan bila keluarga tidak berubah. Cari nama kepala, alamat, atau nomor KK lengkap.'
                                    }
                                >
                                    <Input
                                        id="keluarga_tujuan"
                                        value={kataCariKeluarga}
                                        placeholder="Ketik untuk mencari keluarga"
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
                                                            form.setData(
                                                                'keluarga_id',
                                                                String(item.id),
                                                            );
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
                                      <Button
                                          type="button"
                                          variant="outline"
                                          size="sm"
                                          className="mt-2"
                                          onClick={() => setKoreksiId(item.id)}
                                      >
                                          Koreksi
                                      </Button>
                                  )
                            : undefined
                    }
                />
            </section>
        </AdminLayout>
    );
}
