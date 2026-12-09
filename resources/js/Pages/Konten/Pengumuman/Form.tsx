import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Pengumuman {
    id: number;
    judul: string;
    isi: string;
    mulai_tampil_pada: string | null;
    berakhir_tampil_pada: string | null;
}

interface FormProps {
    pengumuman: Pengumuman | null;
    [key: string]: unknown;
}

const kelasTextarea =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30';

export default function Form() {
    const { pengumuman } = usePage<PropsBersama & FormProps>().props;
    const form = useForm({
        judul: pengumuman?.judul ?? '',
        isi: pengumuman?.isi ?? '',
        mulai_tampil_pada: pengumuman?.mulai_tampil_pada ?? '',
        berakhir_tampil_pada: pengumuman?.berakhir_tampil_pada ?? '',
    });
    const galat = form.errors;

    function kirim(e: FormEvent) {
        e.preventDefault();
        if (pengumuman === null) {
            form.post('/admin/konten/pengumuman');
        } else {
            form.put(`/admin/konten/pengumuman/${pengumuman.id}`);
        }
    }

    return (
        <AdminLayout
            judul={pengumuman === null ? 'Tambah Pengumuman' : 'Ubah Pengumuman'}
        >
            <Head
                title={pengumuman === null ? 'Tambah Pengumuman' : 'Ubah Pengumuman'}
            />

            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                {pengumuman === null ? 'Tambah Pengumuman' : 'Ubah Pengumuman'}
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Pemberitahuan untuk warga di website publik. Atur masa
                tampilnya agar pengumuman berhenti tampil sendiri setelah
                tidak berlaku.
            </p>

            <form onSubmit={kirim} className="mt-6 flex max-w-3xl flex-col gap-5">
                <Kolom id="judul" label="Judul" galat={galat.judul}>
                    <Input
                        id="judul"
                        value={form.data.judul}
                        maxLength={200}
                        required
                        aria-invalid={Boolean(galat.judul)}
                        aria-describedby={galat.judul ? 'galat-judul' : undefined}
                        onChange={(e) => form.setData('judul', e.target.value)}
                        placeholder="Misalnya Pelayanan Libur Tahun Baru"
                    />
                </Kolom>

                <Kolom
                    id="isi"
                    label="Isi pengumuman"
                    galat={galat.isi}
                    bantuan="Pisahkan paragraf dengan baris kosong."
                >
                    <textarea
                        id="isi"
                        value={form.data.isi}
                        rows={8}
                        required
                        aria-invalid={Boolean(galat.isi)}
                        aria-describedby={galat.isi ? 'galat-isi' : undefined}
                        className={kelasTextarea}
                        onChange={(e) => form.setData('isi', e.target.value)}
                    />
                </Kolom>

                <div className="grid gap-5 sm:grid-cols-2">
                    <Kolom
                        id="mulai_tampil_pada"
                        label="Mulai tampil"
                        galat={galat.mulai_tampil_pada}
                        bantuan="Waktu Indonesia Barat (WIB). Kosongkan agar langsung tampil setelah disimpan."
                    >
                        <Input
                            id="mulai_tampil_pada"
                            type="datetime-local"
                            value={form.data.mulai_tampil_pada}
                            aria-invalid={Boolean(galat.mulai_tampil_pada)}
                            aria-describedby={
                                galat.mulai_tampil_pada
                                    ? 'galat-mulai_tampil_pada'
                                    : undefined
                            }
                            onChange={(e) =>
                                form.setData(
                                    'mulai_tampil_pada',
                                    e.target.value,
                                )
                            }
                        />
                    </Kolom>

                    <Kolom
                        id="berakhir_tampil_pada"
                        label="Berakhir tampil"
                        galat={galat.berakhir_tampil_pada}
                        bantuan="Waktu Indonesia Barat (WIB). Kosongkan agar tampil tanpa batas akhir."
                    >
                        <Input
                            id="berakhir_tampil_pada"
                            type="datetime-local"
                            value={form.data.berakhir_tampil_pada}
                            min={form.data.mulai_tampil_pada || undefined}
                            aria-invalid={Boolean(galat.berakhir_tampil_pada)}
                            aria-describedby={
                                galat.berakhir_tampil_pada
                                    ? 'galat-berakhir_tampil_pada'
                                    : undefined
                            }
                            onChange={(e) =>
                                form.setData(
                                    'berakhir_tampil_pada',
                                    e.target.value,
                                )
                            }
                        />
                    </Kolom>
                </div>

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Menyimpan…'
                            : pengumuman === null
                              ? 'Simpan Pengumuman'
                              : 'Simpan Perubahan'}
                    </Button>
                    <Link
                        href="/admin/konten/pengumuman"
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AdminLayout>
    );
}
