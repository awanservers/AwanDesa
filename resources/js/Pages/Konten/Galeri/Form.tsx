import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { PilihBerkas } from '@/components/pilih-berkas';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Galeri {
    id: number;
    foto_url: string;
    keterangan: string | null;
    urutan: number;
}

interface FormProps {
    galeri: Galeri | null;
    [key: string]: unknown;
}

interface DataForm {
    foto: File | null;
    keterangan: string;
    urutan: string;
}

export default function Form() {
    const { galeri } = usePage<PropsBersama & FormProps>().props;
    const form = useForm<DataForm>({
        foto: null,
        keterangan: galeri?.keterangan ?? '',
        urutan: galeri === null ? '' : String(galeri.urutan),
    });
    const galat = form.errors;

    function kirim(e: FormEvent) {
        e.preventDefault();
        // POST multipart untuk tambah maupun ubah: PHP tidak membaca
        // berkas unggahan pada PUT murni.
        const tujuan =
            galeri === null
                ? '/admin/konten/galeri'
                : `/admin/konten/galeri/${galeri.id}`;
        form.post(tujuan, { forceFormData: true });
    }

    return (
        <AdminLayout judul={galeri === null ? 'Tambah Foto Galeri' : 'Ubah Foto Galeri'}>
            <Head title={galeri === null ? 'Tambah Foto Galeri' : 'Ubah Foto Galeri'} />

            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                {galeri === null ? 'Tambah Foto Galeri' : 'Ubah Foto Galeri'}
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                {galeri === null
                    ? 'Unggah foto kegiatan desa. Foto diolah ulang sebelum tampil publik sehingga data lokasi di dalamnya hilang.'
                    : 'Ganti foto, keterangan, atau urutan tampilnya di website publik.'}
            </p>

            <form onSubmit={kirim} className="mt-6 flex max-w-3xl flex-col gap-5">
                <Kolom
                    id="foto"
                    label="Foto"
                    galat={galat.foto}
                    bantuan="JPG, PNG, atau WebP maksimal 5 MB."
                >
                    {galeri !== null && form.data.foto === null && (
                        <img
                            src={galeri.foto_url}
                            alt={galeri.keterangan ?? 'Foto galeri saat ini'}
                            className="max-h-64 w-full max-w-md rounded-lg object-cover"
                        />
                    )}
                    <PilihBerkas
                        id="foto"
                        accept="image/jpeg,image/png,image/webp"
                        berkas={form.data.foto}
                        teksKosong={
                            galeri === null
                                ? 'Belum ada foto dipilih'
                                : 'Foto saat ini tetap dipakai'
                        }
                        ariaInvalid={Boolean(galat.foto)}
                        ariaDescribedBy={galat.foto ? 'galat-foto' : undefined}
                        onPilih={(berkas) => form.setData('foto', berkas)}
                    />
                </Kolom>

                <Kolom
                    id="keterangan"
                    label="Keterangan"
                    galat={galat.keterangan}
                    bantuan="Satu kalimat tentang kegiatan pada foto. Boleh dikosongkan."
                >
                    <Input
                        id="keterangan"
                        value={form.data.keterangan}
                        maxLength={255}
                        aria-invalid={Boolean(galat.keterangan)}
                        aria-describedby={
                            galat.keterangan ? 'galat-keterangan' : undefined
                        }
                        onChange={(e) =>
                            form.setData('keterangan', e.target.value)
                        }
                        placeholder="Misalnya Panen raya di sawah dusun dua"
                    />
                </Kolom>

                <Kolom
                    id="urutan"
                    label="Urutan tampil"
                    galat={galat.urutan}
                    bantuan={
                        galeri === null
                            ? 'Angka kecil tampil lebih dulu. Kosongkan agar foto ini tampil sesudah foto terakhir.'
                            : 'Angka kecil tampil lebih dulu.'
                    }
                    className="w-40"
                >
                    <Input
                        id="urutan"
                        type="number"
                        min={0}
                        max={9999}
                        required={galeri !== null}
                        value={form.data.urutan}
                        aria-invalid={Boolean(galat.urutan)}
                        aria-describedby={galat.urutan ? 'galat-urutan' : undefined}
                        onChange={(e) => form.setData('urutan', e.target.value)}
                        placeholder={galeri === null ? 'Otomatis' : undefined}
                    />
                </Kolom>

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Menyimpan…'
                            : galeri === null
                              ? 'Simpan Foto'
                              : 'Simpan Perubahan'}
                    </Button>
                    <Link
                        href="/admin/konten/galeri"
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AdminLayout>
    );
}
