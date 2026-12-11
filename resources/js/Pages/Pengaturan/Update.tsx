import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { LoaderCircleIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import {
    GerbangKonfirmasiSandi,
    konfirmasiSandiBerlaku,
} from '@/components/konfirmasi-sandi';
import { PilihBerkas } from '@/components/pilih-berkas';
import { StatusProses } from '@/components/status-proses';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface BerkasPengaman {
    nama: string;
    dibuat: string;
    dibuat_label: string;
    umur_label: string;
    dapat_dipilih_pengaman: boolean;
    versi_app: string;
}

interface UpdateProps {
    versi_terpasang: string;
    daftar_pengaman: BerkasPengaman[];
    kunci_belum_ditanam: boolean;
    konfirmasi_sandi_berlaku_sampai: number | null;
    [key: string]: unknown;
}

export default function Update() {
    const {
        versi_terpasang,
        daftar_pengaman,
        kunci_belum_ditanam,
        konfirmasi_sandi_berlaku_sampai,
        flash,
    } =
        usePage<PropsBersama & UpdateProps>().props;
    const form = useForm<{ paket: File | null; backup_pengaman: string }>({
        paket: null,
        backup_pengaman: '',
    });
    // Persen unggahan dari Inertia; 100 berarti paket sudah di server
    // dan pemasangan/migrasi yang sedang berjalan.
    const [persenUnggah, setPersenUnggah] = useState<number | null>(null);
    const sandiTerkonfirmasi = konfirmasiSandiBerlaku(
        konfirmasi_sandi_berlaku_sampai,
    );
    const adaPengamanDapatDipilih = daftar_pengaman.some(
        (b) => b.dapat_dipilih_pengaman,
    );

    function pasang(event: FormEvent) {
        event.preventDefault();
        // Konfirmasi bisa kedaluwarsa selagi halaman terbuka: arahkan
        // konfirmasi dulu, jangan mulai unggahan yang pasti batal.
        if (!konfirmasiSandiBerlaku(konfirmasi_sandi_berlaku_sampai)) {
            router.visit('/admin/konfirmasi-kata-sandi?tujuan=update');
            return;
        }
        // Validasi sebelum kirim: kekurangan ditunjuk langsung di
        // kolomnya, bukan sesudah unggahan besar ditolak server.
        let sah = true;
        if (!form.data.paket) {
            form.setError(
                'paket',
                'Paket update belum dipilih. Klik "Pilih berkas" lalu pilih paket update (.zip) resmi.',
            );
            sah = false;
        }
        const pengamanTerpilih = daftar_pengaman.find(
            (b) => b.nama === form.data.backup_pengaman,
        );
        if (!form.data.backup_pengaman || !pengamanTerpilih?.dapat_dipilih_pengaman) {
            form.setError(
                'backup_pengaman',
                daftar_pengaman.length === 0
                    ? 'Backup pengaman belum ada. Buat dulu di menu Backup & Restore (jenis pengaman), lalu kembali ke halaman ini dan pilih backup itu.'
                    : !adaPengamanDapatDipilih
                      ? 'Backup pengaman yang ada tidak bisa dipilih (sudah berumur lebih dari 24 jam atau umurnya tidak diketahui). Buat backup pengaman baru di menu Backup & Restore, lalu kembali ke halaman ini dan pilih backup itu.'
                      : 'Backup pengaman belum dipilih. Pilih backup pengaman berumur maksimal 24 jam sebelum memasang update.',
            );
            sah = false;
        }
        if (!sah) {
            return;
        }
        setPersenUnggah(0);
        form.post('/admin/pengaturan/update', {
            forceFormData: true,
            preserveScroll: true,
            onProgress: (kemajuan) =>
                setPersenUnggah(
                    kemajuan?.percentage != null
                        ? Math.round(kemajuan.percentage)
                        : null,
                ),
            onFinish: () => setPersenUnggah(null),
        });
    }

    const daftarGalat = Object.values(form.errors).filter(Boolean);
    const tahap =
        persenUnggah !== null && persenUnggah < 100
            ? `Mengunggah paket update… ${persenUnggah}%`
            : 'Paket terunggah. Memeriksa tanda tangan, memasang berkas, dan menjalankan migrasi…';

    return (
        <AdminLayout judul="Update Aplikasi">
            <Head title="Update Aplikasi" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Update Aplikasi
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Versi terpasang: {versi_terpasang}. Update dipasang dari
                paket zip resmi; tanda tangan dan checksum setiap berkas
                diperiksa, lalu migrasi database dijalankan. Paket versi
                yang sama atau lebih lama ditolak.
            </p>

            {kunci_belum_ditanam && (
                <p
                    role="alert"
                    className="mt-4 rounded-md border border-destructive px-3 py-2 text-sm text-destructive"
                >
                    Kunci publik rilis belum ditanam di aplikasi ini,
                    sehingga update manual belum dapat dipakai.
                </p>
            )}

            {flash.status && !form.processing && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <section
                aria-labelledby="judul-langkah"
                className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground"
            >
                <h2 id="judul-langkah" className="text-lg font-semibold">
                    Langkah update
                </h2>
                {/* Dua kolom sejajar: langkah di kiri, isian di kanan,
                    agar kartu tidak separuh kosong dan tombol tidak
                    menggantung di bawah dropdown lebar penuh. */}
                <div className="mt-4 grid items-start gap-6 lg:grid-cols-2">
                    <div>
                        <ol className="mt-2 list-decimal space-y-1 pl-5 text-sm leading-relaxed text-muted-foreground">
                            <li>
                                Buat{' '}
                                <Link
                                    href="/admin/pengaturan/backup"
                                    className="font-medium text-foreground underline"
                                >
                                    backup pengaman
                                </Link>{' '}
                                (jenis pengaman, maksimal berumur 24 jam) dan unduh
                                salinannya ke luar hosting.
                            </li>
                            <li>
                                Konfirmasi kata sandi bila diminta, lalu unggah
                                paket update dan pilih backup pengaman itu pada
                                formulir ini.
                            </li>
                            <li>
                                Bila migrasi gagal, berkas lama dikembalikan
                                otomatis dan pesan galat menunjuk backup pengaman;
                                pulihkan data dari menu Backup &amp; Restore bila
                                diperlukan, lalu hubungi penyedia paket sebelum
                                mencoba lagi.
                            </li>
                        </ol>

                        {!adaPengamanDapatDipilih && (
                            <p
                                role="alert"
                                className="mt-4 rounded-md border border-destructive px-3 py-2 text-sm text-destructive"
                            >
                                {daftar_pengaman.length === 0
                                    ? 'Belum ada backup pengaman di server, jadi update belum dapat dipasang. Buat dulu di '
                                    : 'Backup pengaman yang ada tidak bisa dipilih (sudah berumur lebih dari 24 jam atau umurnya tidak diketahui), jadi update belum dapat dipasang. Buat backup pengaman baru di '}
                                <Link
                                    href="/admin/pengaturan/backup"
                                    className="font-medium underline"
                                >
                                    menu Backup &amp; Restore
                                </Link>{' '}
                                (jenis pengaman), lalu kembali ke halaman ini.
                            </p>
                        )}
                    </div>

                    <form onSubmit={pasang} className="grid content-start gap-4">
                        {daftarGalat.length > 0 && !form.processing && (
                            <div
                                role="alert"
                                className="rounded-md border border-destructive px-3 py-2 text-sm text-destructive"
                            >
                                <p className="font-medium">
                                    Update belum dipasang:
                                </p>
                                <ul className="mt-1 list-disc space-y-1 pl-5">
                                    {daftarGalat.map((pesan) => (
                                        <li key={pesan}>{pesan}</li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        {!sandiTerkonfirmasi && (
                            <GerbangKonfirmasiSandi
                                tujuan="update"
                                aksi="memilih dan mengunggah paket update"
                            />
                        )}
                        <div>
                            <Label htmlFor="paket-update">
                                Paket update (.zip)
                            </Label>
                            <div className="mt-1">
                                <PilihBerkas
                                    id="paket-update"
                                    accept=".zip"
                                    berkas={form.data.paket}
                                    disabled={form.processing || !sandiTerkonfirmasi}
                                    teksKosong="Belum ada paket dipilih"
                                    onPilih={(berkas) => {
                                        form.setData('paket', berkas);
                                        form.clearErrors('paket');
                                    }}
                                />
                            </div>
                            {form.errors.paket && (
                                <p
                                    role="alert"
                                    className="mt-1 text-sm text-destructive"
                                >
                                    {form.errors.paket}
                                </p>
                            )}
                        </div>
                        <div className="grid items-end gap-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                            <div className="min-w-0">
                                <Label htmlFor="pengaman-update">
                                    Backup pengaman sebelum update
                                </Label>
                                <NativeSelect
                                    id="pengaman-update"
                                    value={form.data.backup_pengaman}
                                    disabled={form.processing || !sandiTerkonfirmasi}
                                    aria-invalid={!!form.errors.backup_pengaman}
                                    onChange={(e) => {
                                        form.setData(
                                            'backup_pengaman',
                                            e.target.value,
                                        );
                                        form.clearErrors('backup_pengaman');
                                    }}
                                >
                                    <option value="">
                                        Pilih backup pengaman (maks. 24 jam)
                                    </option>
                                    {daftar_pengaman.map((berkas) => (
                                        <option
                                            key={berkas.nama}
                                            value={berkas.nama}
                                            disabled={
                                                !berkas.dapat_dipilih_pengaman
                                            }
                                        >
                                            {`${berkas.dibuat_label} · umur ${berkas.umur_label} · versi ${berkas.versi_app}${berkas.dapat_dipilih_pengaman ? '' : berkas.umur_label === 'umur tidak diketahui' ? ' · tidak bisa dipilih, umur tidak diketahui' : ' · tidak bisa dipilih, lebih dari 24 jam'}`}
                                        </option>
                                    ))}
                                </NativeSelect>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Hanya backup pengaman berumur maksimal
                                    24 jam yang bisa dipilih. Periksa
                                    tanggal dan versinya: backup dari
                                    versi sebelumnya bukan keadaan aplikasi
                                    saat ini.
                                </p>
                                {form.errors.backup_pengaman && (
                                    <p
                                        role="alert"
                                        className="mt-1 text-sm text-destructive"
                                    >
                                        {form.errors.backup_pengaman}
                                    </p>
                                )}
                            </div>
                            <div>
                                <Button
                                    type="submit"
                                    disabled={form.processing || !sandiTerkonfirmasi}
                                    className="w-full sm:w-auto"
                                >
                                    {form.processing && (
                                        <LoaderCircleIcon
                                            aria-hidden
                                            className="animate-spin"
                                        />
                                    )}
                                    {form.processing
                                        ? 'Memasang update…'
                                        : 'Pasang update'}
                                </Button>
                            </div>
                        </div>
                        {form.processing && (
                            <StatusProses
                                tahap={tahap}
                                persen={
                                    persenUnggah !== null && persenUnggah < 100
                                        ? persenUnggah
                                        : null
                                }
                            />
                        )}
                    </form>
                </div>
            </section>
        </AdminLayout>
    );
}
