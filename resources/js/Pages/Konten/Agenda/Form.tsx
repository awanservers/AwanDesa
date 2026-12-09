import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Agenda {
    id: number;
    judul: string;
    mulai_pada: string;
    selesai_pada: string | null;
    lokasi: string | null;
    keterangan: string | null;
}

interface FormProps {
    agenda: Agenda | null;
    [key: string]: unknown;
}

const kelasTextarea =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30';

export default function Form() {
    const { agenda } = usePage<PropsBersama & FormProps>().props;
    const form = useForm({
        judul: agenda?.judul ?? '',
        mulai_pada: agenda?.mulai_pada ?? '',
        selesai_pada: agenda?.selesai_pada ?? '',
        lokasi: agenda?.lokasi ?? '',
        keterangan: agenda?.keterangan ?? '',
    });
    const galat = form.errors;

    function kirim(e: FormEvent) {
        e.preventDefault();
        if (agenda === null) {
            form.post('/admin/konten/agenda');
        } else {
            form.put(`/admin/konten/agenda/${agenda.id}`);
        }
    }

    return (
        <AdminLayout judul={agenda === null ? 'Tambah Agenda' : 'Ubah Agenda'}>
            <Head title={agenda === null ? 'Tambah Agenda' : 'Ubah Agenda'} />

            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                {agenda === null ? 'Tambah Agenda' : 'Ubah Agenda'}
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Kegiatan desa untuk halaman agenda website publik. Agenda
                yang sedang berlangsung tetap tampil sampai waktu
                selesainya lewat.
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
                        placeholder="Misalnya Musyawarah Dusun"
                    />
                </Kolom>

                <div className="grid gap-5 sm:grid-cols-2">
                    <Kolom
                        id="mulai_pada"
                        label="Waktu mulai (WIB)"
                        galat={galat.mulai_pada}
                    >
                        <Input
                            id="mulai_pada"
                            type="datetime-local"
                            value={form.data.mulai_pada}
                            required
                            aria-invalid={Boolean(galat.mulai_pada)}
                            aria-describedby={
                                galat.mulai_pada ? 'galat-mulai_pada' : undefined
                            }
                            onChange={(e) =>
                                form.setData('mulai_pada', e.target.value)
                            }
                        />
                    </Kolom>

                    <Kolom
                        id="selesai_pada"
                        label="Waktu selesai (WIB)"
                        galat={galat.selesai_pada}
                        bantuan="Boleh dikosongkan bila waktu selesai belum pasti. Isi untuk kegiatan berdurasi agar tetap tampil selama berlangsung."
                    >
                        <Input
                            id="selesai_pada"
                            type="datetime-local"
                            value={form.data.selesai_pada}
                            min={form.data.mulai_pada || undefined}
                            aria-invalid={Boolean(galat.selesai_pada)}
                            aria-describedby={
                                galat.selesai_pada
                                    ? 'galat-selesai_pada'
                                    : undefined
                            }
                            onChange={(e) =>
                                form.setData('selesai_pada', e.target.value)
                            }
                        />
                    </Kolom>
                </div>

                <Kolom
                    id="lokasi"
                    label="Lokasi"
                    galat={galat.lokasi}
                    bantuan="Boleh dikosongkan."
                >
                    <Input
                        id="lokasi"
                        value={form.data.lokasi}
                        maxLength={255}
                        aria-invalid={Boolean(galat.lokasi)}
                        aria-describedby={galat.lokasi ? 'galat-lokasi' : undefined}
                        onChange={(e) => form.setData('lokasi', e.target.value)}
                        placeholder="Misalnya Balai Desa"
                    />
                </Kolom>

                <Kolom
                    id="keterangan"
                    label="Keterangan"
                    galat={galat.keterangan}
                    bantuan="Boleh dikosongkan."
                >
                    <textarea
                        id="keterangan"
                        value={form.data.keterangan}
                        rows={4}
                        maxLength={5000}
                        aria-invalid={Boolean(galat.keterangan)}
                        aria-describedby={
                            galat.keterangan ? 'galat-keterangan' : undefined
                        }
                        className={kelasTextarea}
                        onChange={(e) =>
                            form.setData('keterangan', e.target.value)
                        }
                    />
                </Kolom>

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Menyimpan…'
                            : agenda === null
                              ? 'Simpan Agenda'
                              : 'Simpan Perubahan'}
                    </Button>
                    <Link
                        href="/admin/konten/agenda"
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AdminLayout>
    );
}
