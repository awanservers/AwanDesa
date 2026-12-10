import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { PilihBerkas } from '@/components/pilih-berkas';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface RingkasImport {
    id: number;
    nama_berkas: string;
    mode_duplikat: string;
    buat_wilayah: boolean;
    buat_kategori: boolean;
    status: string;
    total_baris: number;
    baru: number;
    perbarui: number;
    dilewati: number;
    gagal: number;
    keluarga_baru: number;
    hasil_baru: number;
    hasil_perbarui: number;
    hasil_dilewati: number;
    hasil_gagal: number;
    hasil_keluarga_baru: number;
    jumlah_potongan: number;
    potongan_selesai: number;
    pesan_gagal: string | null;
    dibuat_pada: string | null;
    selesai_pada: string | null;
}

interface DetailImport extends RingkasImport {
    pemetaan: { field: string; kolom: string; judul_berkas: string | null }[];
    kesalahan: { baris: number; pesan: string }[];
    wilayah_baru: string[];
    kategori_baru: string[];
    peringatan: string[];
}

interface ImportProps {
    job: DetailImport | null;
    riwayat: RingkasImport[];
    batas: { maks_baris: number; maks_mb: number };
    errors: Record<string, string>;
    [key: string]: unknown;
}

const LABEL_STATUS: Record<string, string> = {
    pratinjau: 'Pratinjau',
    menunggu: 'Menunggu diproses',
    berjalan: 'Berjalan',
    selesai: 'Selesai',
    selesai_dengan_galat: 'Selesai dengan galat',
    gagal: 'Gagal',
    dibatalkan: 'Dibatalkan',
    kedaluwarsa: 'Kedaluwarsa',
};

function tokenXsrf(): string {
    const cocok = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return cocok?.[1] ? decodeURIComponent(cocok[1]) : '';
}

function Angka({ label, nilai }: { label: string; nilai: number }) {
    return (
        <div className="rounded-md border border-border bg-muted px-3 py-2">
            <p className="text-sm text-muted-foreground">{label}</p>
            <p className="text-xl font-bold tabular-nums">{nilai}</p>
        </div>
    );
}

export default function Import() {
    const { job, riwayat, batas, flash, errors } = usePage<
        PropsBersama & ImportProps
    >().props;
    const form = useForm<{
        berkas: File | null;
        mode_duplikat: string;
        buat_wilayah: boolean;
        buat_kategori: boolean;
    }>({
        berkas: null,
        mode_duplikat: 'lewati',
        buat_wilayah: false,
        buat_kategori: false,
    });
    const [menjalankan, setMenjalankan] = useState(false);
    const [potonganLokal, setPotonganLokal] = useState<number | null>(null);
    const [galatRantai, setGalatRantai] = useState<string | null>(null);
    const [membatalkan, setMembatalkan] = useState(false);

    const sedangBerjalan =
        job !== null && (job.status === 'menunggu' || job.status === 'berjalan');

    // Tanpa queue worker: UI memanggil endpoint potongan berantai
    // fetch per indeks sampai selesai. Endpoint menjawab JSON
    // progres, bukan redirect (redirect URL http lama di belakang
    // Cloudflare Tunnel diblokir browser dan rantai macet diam).
    // Membuka ulang halaman melanjutkan dari potongan berikutnya
    // karena endpoint idempoten. Kegagalan tampil sebagai pesan,
    // bukan diam di persen yang sama.
    const rantaiBerjalan = useRef<number | null>(null);
    useEffect(() => {
        if (!job || !sedangBerjalan) {
            return;
        }
        if (rantaiBerjalan.current === job.id) {
            return;
        }
        rantaiBerjalan.current = job.id;
        let dibatalkan = false;
        setGalatRantai(null);
        (async () => {
            try {
                let indeks = job.potongan_selesai;
                while (indeks < job.jumlah_potongan) {
                    const respons = await fetch(
                        `/admin/penduduk/import/${job.id}/potongan/${indeks}`,
                        {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-XSRF-TOKEN': tokenXsrf(),
                            },
                        },
                    );
                    const isi: unknown = await respons
                        .json()
                        .catch(() => null);
                    if (!respons.ok) {
                        const pesan =
                            isi && typeof isi === 'object'
                                ? ((isi as { pesan?: string }).pesan ?? null)
                                : null;
                        throw new Error(
                            pesan ??
                                (respons.status === 419
                                    ? 'Sesi berakhir. Muat ulang halaman untuk melanjutkan import.'
                                    : `Import gagal pada potongan ${indeks + 1} (${respons.status}). Muat ulang halaman untuk memeriksa statusnya.`),
                        );
                    }
                    const hasil = isi as {
                        status: string;
                        potongan_selesai: number;
                        selesai: boolean;
                    };
                    if (dibatalkan) {
                        return;
                    }
                    setPotonganLokal(hasil.potongan_selesai);
                    if (hasil.selesai) {
                        break;
                    }
                    indeks = hasil.potongan_selesai;
                }
                if (!dibatalkan) {
                    setPotonganLokal(null);
                    router.reload();
                }
            } catch (e) {
                if (!dibatalkan) {
                    setGalatRantai(
                        e instanceof Error
                            ? e.message
                            : 'Import gagal diproses. Muat ulang halaman untuk memeriksa statusnya.',
                    );
                    router.reload();
                }
            } finally {
                if (rantaiBerjalan.current === job.id) {
                    rantaiBerjalan.current = null;
                }
            }
        })();
        return () => {
            dibatalkan = true;
        };
    }, [job, sedangBerjalan]);

    function unggah(event: FormEvent) {
        event.preventDefault();
        form.post('/admin/penduduk/import', { forceFormData: true });
    }

    function jalankan() {
        if (!job) {
            return;
        }
        setMenjalankan(true);
        router.post(
            `/admin/penduduk/import/${job.id}/jalankan`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setMenjalankan(false),
            },
        );
    }

    function batalkan() {
        if (!job) {
            return;
        }
        setMembatalkan(true);
        router.delete(`/admin/penduduk/import/${job.id}`, {
            onFinish: () => setMembatalkan(false),
        });
    }

    return (
        <AdminLayout judul="Import Penduduk">
            <Head title="Import Penduduk" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Import Penduduk dari Excel
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Unggah berkas .xlsx, periksa pratinjau dan galat per
                        baris, lalu jalankan import. Data yang tidak ada di
                        berkas tidak pernah dihapus.
                    </p>
                </div>
                <Link
                    href="/admin/penduduk"
                    className={buttonVariants({ variant: 'outline' })}
                >
                    Kembali ke Penduduk
                </Link>
            </div>

            {galatRantai && (
                <p
                    role="alert"
                    className="mt-4 rounded-md border border-destructive px-3 py-2 text-sm text-destructive"
                >
                    {galatRantai}
                </p>
            )}
            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}
            {errors.jalankan && (
                <p
                    role="alert"
                    className="mt-4 rounded-md border border-destructive px-3 py-2 text-sm text-destructive"
                >
                    {errors.jalankan}
                </p>
            )}

            <section
                aria-labelledby="judul-template"
                className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground"
            >
                <h2 id="judul-template" className="text-lg font-semibold">
                    1. Siapkan berkas
                </h2>
                <p className="mt-1 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Unduh template resmi berisi kolom, contoh, dan petunjuk.
                    NIK dan Nomor KK wajib disimpan sebagai Teks 16 digit
                    agar tidak rusak menjadi notasi ilmiah. Satu berkas
                    maksimal {batas.maks_baris} baris dan {batas.maks_mb} MB.
                </p>
                <a
                    href="/admin/penduduk/import/template"
                    className={`${buttonVariants({ variant: 'outline' })} mt-3`}
                >
                    Unduh Template Excel
                </a>
            </section>

            <form
                onSubmit={unggah}
                className="mt-4 rounded-lg border border-border bg-card p-4 text-card-foreground"
            >
                <h2 className="text-lg font-semibold">2. Unggah dan pratinjau</h2>
                <div className="mt-4 grid gap-4">
                    <Kolom
                        id="berkas"
                        label="Berkas Excel (.xlsx)"
                        galat={form.errors.berkas}
                        bantuan="Berkas disimpan sementara di penyimpanan privat dan dibersihkan setelah import selesai, gagal, atau dibatalkan."
                    >
                        <PilihBerkas
                            id="berkas"
                            accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                            berkas={form.data.berkas}
                            ariaInvalid={Boolean(form.errors.berkas)}
                            teksKosong="Belum ada berkas Excel dipilih"
                            onPilih={(berkas) =>
                                form.setData('berkas', berkas)
                            }
                        />
                    </Kolom>

                    <fieldset>
                        <legend className="text-sm font-medium">
                            Bila NIK sudah terdaftar
                        </legend>
                        <div className="mt-2 grid gap-2 sm:grid-cols-2">
                            <label className="flex min-h-11 cursor-pointer items-start gap-2 rounded-md border border-border px-3 py-2">
                                <input
                                    type="radio"
                                    name="mode_duplikat"
                                    value="lewati"
                                    checked={form.data.mode_duplikat === 'lewati'}
                                    onChange={() =>
                                        form.setData('mode_duplikat', 'lewati')
                                    }
                                    className="mt-1"
                                />
                                <span>
                                    <span className="font-medium">Lewati</span>
                                    <span className="block text-sm text-muted-foreground">
                                        Data lama tidak diubah. Aman untuk
                                        import ulang berkas yang sama.
                                    </span>
                                </span>
                            </label>
                            <label className="flex min-h-11 cursor-pointer items-start gap-2 rounded-md border border-border px-3 py-2">
                                <input
                                    type="radio"
                                    name="mode_duplikat"
                                    value="timpa"
                                    checked={form.data.mode_duplikat === 'timpa'}
                                    onChange={() =>
                                        form.setData('mode_duplikat', 'timpa')
                                    }
                                    className="mt-1"
                                />
                                <span>
                                    <span className="font-medium">Timpa</span>
                                    <span className="block text-sm text-muted-foreground">
                                        Data lama diperbarui dari berkas,
                                        termasuk pindah keluarga. Status
                                        meninggal atau pindah tidak diubah.
                                    </span>
                                </span>
                            </label>
                        </div>
                        {form.errors.mode_duplikat && (
                            <p role="alert" className="mt-1 text-sm text-destructive">
                                {form.errors.mode_duplikat}
                            </p>
                        )}
                    </fieldset>

                    <div className="grid gap-2">
                        <label className="flex min-h-11 cursor-pointer items-start gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.buat_wilayah}
                                onChange={(e) =>
                                    form.setData('buat_wilayah', e.target.checked)
                                }
                                className="mt-1"
                            />
                            <span>
                                Buat dusun, RW, dan RT yang belum ada
                                <span className="block text-sm text-muted-foreground">
                                    Tanpa pilihan ini, wilayah tidak dikenal
                                    menjadi galat baris. Yang akan dibuat
                                    terlihat di pratinjau.
                                </span>
                            </span>
                        </label>
                        <label className="flex min-h-11 cursor-pointer items-start gap-2">
                            <input
                                type="checkbox"
                                checked={form.data.buat_kategori}
                                onChange={(e) =>
                                    form.setData('buat_kategori', e.target.checked)
                                }
                                className="mt-1"
                            />
                            <span>
                                Buat kategori yang belum ada
                                <span className="block text-sm text-muted-foreground">
                                    Misalnya pekerjaan baru. Tanpa pilihan ini,
                                    kategori tidak dikenal menjadi galat baris.
                                </span>
                            </span>
                        </label>
                    </div>

                    <div>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Membaca berkas...'
                                : 'Unggah dan Lihat Pratinjau'}
                        </Button>
                    </div>
                </div>
            </form>

            {job && (
                <section
                    aria-labelledby="judul-pratinjau"
                    className="mt-4 rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 id="judul-pratinjau" className="text-lg font-semibold">
                            3. Pratinjau dan hasil: {job.nama_berkas}
                        </h2>
                        <Badge
                            variant={
                                job.status === 'selesai'
                                    ? 'sukses'
                                    : job.status === 'gagal' ||
                                        job.status === 'dibatalkan'
                                      ? 'destructive'
                                      : 'outline'
                            }
                        >
                            {LABEL_STATUS[job.status] ?? job.status}
                        </Badge>
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Mode duplikat:{' '}
                        {job.mode_duplikat === 'timpa' ? 'Timpa' : 'Lewati'}
                        {job.buat_wilayah ? ', buat wilayah baru' : ''}
                        {job.buat_kategori ? ', buat kategori baru' : ''}.
                    </p>

                    <div className="mt-4 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
                        <Angka label="Total baris" nilai={job.total_baris} />
                        <Angka label="Baru" nilai={job.baru} />
                        <Angka label="Perbarui" nilai={job.perbarui} />
                        <Angka label="Dilewati" nilai={job.dilewati} />
                        <Angka label="Gagal" nilai={job.gagal} />
                        <Angka label="Keluarga baru" nilai={job.keluarga_baru} />
                    </div>

                    {job.peringatan.length > 0 && (
                        <div className="mt-4 rounded-md border border-border bg-muted px-3 py-2">
                            <h3 className="font-medium">Peringatan pratinjau</h3>
                            <ul className="mt-1 list-disc pl-5 text-sm text-muted-foreground">
                                {job.peringatan.map((pesan) => (
                                    <li key={pesan}>{pesan}</li>
                                ))}
                            </ul>
                        </div>
                    )}

                    {(job.wilayah_baru.length > 0 ||
                        job.kategori_baru.length > 0) && (
                        <div className="mt-4 grid gap-4 sm:grid-cols-2">
                            {job.wilayah_baru.length > 0 && (
                                <div>
                                    <h3 className="font-medium">
                                        Wilayah yang akan dibuat
                                    </h3>
                                    <ul className="mt-1 list-disc pl-5 text-sm text-muted-foreground">
                                        {job.wilayah_baru.map((nama) => (
                                            <li key={nama}>{nama}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                            {job.kategori_baru.length > 0 && (
                                <div>
                                    <h3 className="font-medium">
                                        Kategori yang akan dibuat
                                    </h3>
                                    <ul className="mt-1 list-disc pl-5 text-sm text-muted-foreground">
                                        {job.kategori_baru.map((nama) => (
                                            <li key={nama}>{nama}</li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>
                    )}

                    {job.kesalahan.length > 0 && (
                        <div className="mt-4">
                            <h3 className="font-medium">
                                Galat per baris ({job.gagal} baris gagal
                                {job.kesalahan.length < job.gagal
                                    ? `, ditampilkan ${job.kesalahan.length} galat pertama`
                                    : ''}
                                )
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Baris gagal tidak diimport. Baris lain tetap
                                dapat dijalankan, atau batalkan dan perbaiki
                                berkasnya terlebih dahulu.
                            </p>
                            <div className="mt-2 max-h-80 overflow-auto rounded-md border border-border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead className="w-20">Baris</TableHead>
                                            <TableHead>Pesan</TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {job.kesalahan.map((galat, i) => (
                                            <TableRow key={`${galat.baris}-${i}`}>
                                                <TableCell className="tabular-nums">
                                                    {galat.baris}
                                                </TableCell>
                                                <TableCell>{galat.pesan}</TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        </div>
                    )}

                    <details className="mt-4">
                        <summary className="min-h-11 cursor-pointer py-2 font-medium">
                            Pemetaan kolom berkas
                        </summary>
                        <div className="overflow-x-auto rounded-md border border-border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Kolom AwanDesa</TableHead>
                                        <TableHead>Judul kolom berkas</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {job.pemetaan.map((peta) => (
                                        <TableRow key={peta.field}>
                                            <TableCell>{peta.kolom}</TableCell>
                                            <TableCell>
                                                {peta.judul_berkas ?? (
                                                    <span className="text-muted-foreground">
                                                        Tidak ada di berkas
                                                    </span>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                    </details>

                    {job.status === 'pratinjau' && (
                        <div className="mt-4 flex flex-wrap gap-2">
                            <Button
                                type="button"
                                onClick={jalankan}
                                disabled={menjalankan || membatalkan}
                            >
                                {menjalankan
                                    ? 'Menjalankan...'
                                    : 'Jalankan Import'}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={batalkan}
                                disabled={menjalankan || membatalkan}
                            >
                                {membatalkan ? 'Membatalkan...' : 'Batalkan'}
                            </Button>
                        </div>
                    )}

                    {sedangBerjalan && (
                        <div className="mt-4">
                            <p role="status" className="text-sm text-muted-foreground">
                                Memproses potongan{' '}
                                {potonganLokal ?? job.potongan_selesai} dari{' '}
                                {job.jumlah_potongan}. Jangan tutup halaman ini
                                sebelum selesai; membuka ulang halaman akan
                                melanjutkan potongan berikutnya.
                            </p>
                            <div
                                className="mt-2 h-2 overflow-hidden rounded-full bg-muted"
                                role="progressbar"
                                aria-valuemin={0}
                                aria-valuemax={job.jumlah_potongan}
                                aria-valuenow={potonganLokal ?? job.potongan_selesai}
                                aria-label="Kemajuan potongan import"
                            >
                                <div
                                    className="h-full bg-primary transition-all"
                                    style={{
                                        width: `${job.jumlah_potongan > 0 ? ((potonganLokal ?? job.potongan_selesai) / job.jumlah_potongan) * 100 : 0}%`,
                                    }}
                                />
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                className="mt-3"
                                onClick={batalkan}
                                disabled={membatalkan}
                            >
                                {membatalkan
                                    ? 'Membatalkan...'
                                    : 'Batalkan Import'}
                            </Button>
                        </div>
                    )}

                    {(job.status === 'selesai' ||
                        job.status === 'selesai_dengan_galat' ||
                        job.status === 'gagal') && (
                        <div className="mt-4">
                            <h3 className="font-medium">Laporan hasil</h3>
                            <div className="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5">
                                <Angka label="Ditambahkan" nilai={job.hasil_baru} />
                                <Angka
                                    label="Diperbarui"
                                    nilai={job.hasil_perbarui}
                                />
                                <Angka
                                    label="Dilewati"
                                    nilai={job.hasil_dilewati}
                                />
                                <Angka label="Gagal" nilai={job.hasil_gagal} />
                                <Angka
                                    label="Keluarga dibuat"
                                    nilai={job.hasil_keluarga_baru}
                                />
                            </div>
                            {job.pesan_gagal && (
                                <p
                                    role="alert"
                                    className="mt-3 rounded-md border border-destructive px-3 py-2 text-sm text-destructive"
                                >
                                    {job.pesan_gagal}
                                </p>
                            )}
                            <p className="mt-2 text-sm text-muted-foreground">
                                Berkas unggahan sudah dibersihkan dari
                                penyimpanan privat.
                            </p>
                        </div>
                    )}
                </section>
            )}

            <section
                aria-labelledby="judul-riwayat"
                className="mt-4 rounded-lg border border-border bg-card p-4 text-card-foreground"
            >
                <h2 id="judul-riwayat" className="text-lg font-semibold">
                    Riwayat import terakhir
                </h2>
                {riwayat.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">
                        Belum ada import. Unggah berkas pertama melalui
                        formulir di atas.
                    </p>
                ) : (
                    <div className="mt-3 overflow-x-auto rounded-md border border-border">
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Berkas</TableHead>
                                    <TableHead>Status</TableHead>
                                    <TableHead>Baris</TableHead>
                                    <TableHead>Hasil</TableHead>
                                    <TableHead>Waktu</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {riwayat.map((item) => (
                                    <TableRow key={item.id}>
                                        <TableCell>
                                            <Link
                                                href={`/admin/penduduk/import/${item.id}`}
                                                className="font-medium text-primary underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
                                            >
                                                {item.nama_berkas}
                                            </Link>
                                        </TableCell>
                                        <TableCell>
                                            {LABEL_STATUS[item.status] ??
                                                item.status}
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {item.total_baris}
                                        </TableCell>
                                        <TableCell className="tabular-nums">
                                            {item.hasil_baru} baru,{' '}
                                            {item.hasil_perbarui} perbarui,{' '}
                                            {item.hasil_dilewati} dilewati,{' '}
                                            {item.hasil_gagal} gagal
                                        </TableCell>
                                        <TableCell>
                                            {item.selesai_pada ??
                                                item.dibuat_pada ??
                                                '-'}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </section>
        </AdminLayout>
    );
}
