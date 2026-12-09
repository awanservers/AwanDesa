import { Head, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { KontenNav } from '@/components/konten-nav';
import { PilihBerkas } from '@/components/pilih-berkas';
import { Button } from '@/components/ui/button';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface SambutanProps {
    nama_kepala_desa: string | null;
    sambutan_kepala_desa: string | null;
    foto_sampul_url: string | null;
    izin: { ubah: boolean };
    [key: string]: unknown;
}

interface DataForm {
    sambutan_kepala_desa: string;
    foto_sampul: File | null;
    hapus_foto_sampul: boolean;
}

const kelasTextarea =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive disabled:cursor-not-allowed disabled:opacity-60 md:text-sm dark:bg-input/30';

export default function Sambutan() {
    const { nama_kepala_desa, sambutan_kepala_desa, foto_sampul_url, izin, flash } =
        usePage<PropsBersama & SambutanProps>().props;
    const form = useForm<DataForm>({
        sambutan_kepala_desa: sambutan_kepala_desa ?? '',
        foto_sampul: null,
        hapus_foto_sampul: false,
    });
    const galat = form.errors;

    function kirim(e: FormEvent) {
        e.preventDefault();
        // POST multipart: PHP tidak membaca berkas unggahan pada PUT
        // murni.
        form.post('/admin/konten/sambutan', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                form.setData('foto_sampul', null);
                form.setData('hapus_foto_sampul', false);
            },
        });
    }

    return (
        <AdminLayout judul="Sambutan & Foto Sampul">
            <Head title="Sambutan & Foto Sampul" />

            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Sambutan &amp; Foto Sampul
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Sambutan kepala desa dan foto sampul yang tampil di
                beranda website publik.
                {nama_kepala_desa
                    ? ` Sambutan ditampilkan atas nama ${nama_kepala_desa}.`
                    : ' Nama kepala desa belum diisi di pengaturan desa.'}
            </p>

            <KontenNav aktif="/admin/konten/sambutan" />

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            {!izin.ubah && (
                <p className="mt-4 max-w-3xl rounded-md border border-border bg-muted px-3 py-2 text-sm">
                    Anda dapat melihat sambutan dan foto sampul saat ini,
                    tetapi tidak memiliki izin mengubah konten.
                </p>
            )}

            <form onSubmit={kirim} className="mt-6 flex max-w-3xl flex-col gap-5">
                <Kolom
                    id="sambutan_kepala_desa"
                    label="Sambutan kepala desa"
                    galat={galat.sambutan_kepala_desa}
                    bantuan="Pisahkan paragraf dengan baris kosong. Kosongkan bila beranda tidak menampilkan sambutan."
                >
                    <textarea
                        id="sambutan_kepala_desa"
                        value={form.data.sambutan_kepala_desa}
                        rows={8}
                        maxLength={5000}
                        disabled={!izin.ubah}
                        aria-invalid={Boolean(galat.sambutan_kepala_desa)}
                        aria-describedby={
                            galat.sambutan_kepala_desa
                                ? 'galat-sambutan_kepala_desa'
                                : undefined
                        }
                        className={kelasTextarea}
                        onChange={(e) =>
                            form.setData('sambutan_kepala_desa', e.target.value)
                        }
                        placeholder="Misalnya Selamat datang di website resmi desa kami."
                    />
                </Kolom>

                <Kolom
                    id="foto_sampul"
                    label="Foto sampul beranda"
                    galat={galat.foto_sampul}
                    bantuan="JPG, PNG, atau WebP maksimal 5 MB. Foto mendatar tampil paling baik. Foto diolah ulang sebelum tampil publik sehingga data lokasi di dalamnya hilang."
                >
                    {foto_sampul_url &&
                        !form.data.hapus_foto_sampul &&
                        form.data.foto_sampul === null && (
                            <img
                                src={foto_sampul_url}
                                alt="Foto sampul beranda saat ini"
                                className="aspect-[21/9] w-full max-w-2xl rounded-lg object-cover"
                            />
                        )}
                    {izin.ubah && (
                        <PilihBerkas
                            id="foto_sampul"
                            accept="image/jpeg,image/png,image/webp"
                            berkas={form.data.foto_sampul}
                            teksKosong={
                                foto_sampul_url
                                    ? 'Foto sampul saat ini tetap dipakai'
                                    : 'Belum ada foto sampul dipilih'
                            }
                            ariaInvalid={Boolean(galat.foto_sampul)}
                            ariaDescribedBy={
                                galat.foto_sampul
                                    ? 'galat-foto_sampul'
                                    : undefined
                            }
                            onPilih={(berkas) => {
                                form.setData('foto_sampul', berkas);
                                if (berkas !== null) {
                                    form.setData('hapus_foto_sampul', false);
                                }
                            }}
                        />
                    )}
                    {izin.ubah && foto_sampul_url && (
                        <label className="flex min-h-11 items-center gap-2 text-sm">
                            <input
                                type="checkbox"
                                checked={form.data.hapus_foto_sampul}
                                className="size-4 accent-primary"
                                onChange={(e) => {
                                    form.setData(
                                        'hapus_foto_sampul',
                                        e.target.checked,
                                    );
                                    if (e.target.checked) {
                                        form.setData('foto_sampul', null);
                                    }
                                }}
                            />
                            Hapus foto sampul saat ini
                        </label>
                    )}
                </Kolom>

                {izin.ubah && (
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Menyimpan…'
                                : 'Simpan Sambutan & Sampul'}
                        </Button>
                    </div>
                )}
            </form>
        </AdminLayout>
    );
}
