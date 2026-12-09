import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface BerkasPengaman {
    nama: string;
    dibuat: string;
}

interface UpdateProps {
    versi_terpasang: string;
    daftar_pengaman: BerkasPengaman[];
    kunci_belum_ditanam: boolean;
    [key: string]: unknown;
}

export default function Update() {
    const { versi_terpasang, daftar_pengaman, kunci_belum_ditanam, flash } =
        usePage<PropsBersama & UpdateProps>().props;
    const form = useForm<{ paket: File | null; backup_pengaman: string }>({
        paket: null,
        backup_pengaman: '',
    });

    function pasang(event: FormEvent) {
        event.preventDefault();
        form.post('/pengaturan/update', {
            forceFormData: true,
            preserveScroll: true,
        });
    }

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

            {flash.status && (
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
                <ol className="mt-2 list-decimal space-y-1 pl-5 text-sm leading-relaxed text-muted-foreground">
                    <li>
                        Buat{' '}
                        <Link
                            href="/pengaturan/backup"
                            className="font-medium text-foreground underline"
                        >
                            backup pengaman
                        </Link>{' '}
                        (jenis pengaman, maksimal berumur 24 jam) dan unduh
                        salinannya ke luar hosting.
                    </li>
                    <li>
                        Unggah paket update dan pilih backup pengaman itu
                        di bawah ini.
                    </li>
                    <li>
                        Bila migrasi gagal, berkas lama dikembalikan
                        otomatis dan pesan galat menunjuk backup pengaman;
                        pulihkan data dari menu Backup &amp; Restore bila
                        diperlukan, lalu hubungi penyedia paket sebelum
                        mencoba lagi.
                    </li>
                </ol>

                <form onSubmit={pasang} className="mt-4 grid max-w-xl gap-4">
                    <div>
                        <Label htmlFor="paket-update">
                            Paket update (.zip)
                        </Label>
                        <Input
                            id="paket-update"
                            type="file"
                            accept=".zip"
                            onChange={(e) =>
                                form.setData(
                                    'paket',
                                    e.target.files?.[0] ?? null,
                                )
                            }
                        />
                        {form.errors.paket && (
                            <p
                                role="alert"
                                className="mt-1 text-sm text-destructive"
                            >
                                {form.errors.paket}
                            </p>
                        )}
                    </div>
                    <div>
                        <Label htmlFor="pengaman-update">
                            Backup pengaman keadaan saat ini
                        </Label>
                        <NativeSelect
                            id="pengaman-update"
                            value={form.data.backup_pengaman}
                            onChange={(e) =>
                                form.setData(
                                    'backup_pengaman',
                                    e.target.value,
                                )
                            }
                        >
                            <option value="">
                                Pilih backup pengaman (maks. 24 jam)
                            </option>
                            {daftar_pengaman.map((berkas) => (
                                <option key={berkas.nama} value={berkas.nama}>
                                    {berkas.nama}
                                </option>
                            ))}
                        </NativeSelect>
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
                        <Button type="submit" disabled={form.processing}>
                            Pasang update
                        </Button>
                    </div>
                </form>
            </section>
        </AdminLayout>
    );
}
