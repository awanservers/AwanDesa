import { Head, Link, useForm, usePage } from '@inertiajs/react';
import type { FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { PilihBerkas } from '@/components/pilih-berkas';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Artikel {
    id: number;
    judul: string;
    slug: string;
    kategori_artikel_id: number | null;
    ringkasan: string | null;
    isi: string;
    status: 'draf' | 'terbit';
    diterbitkan_pada: string | null;
    foto_sampul_url: string | null;
}

interface FormProps {
    artikel: Artikel | null;
    kategori: { id: number; nama: string }[];
    [key: string]: unknown;
}

interface DataForm {
    judul: string;
    kategori_artikel_id: string;
    ringkasan: string;
    isi: string;
    status: 'draf' | 'terbit';
    diterbitkan_pada: string;
    foto_sampul: File | null;
    hapus_foto_sampul: boolean;
}

const kelasTextarea =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30';

export default function Form() {
    const { artikel, kategori } = usePage<PropsBersama & FormProps>().props;
    const form = useForm<DataForm>({
        judul: artikel?.judul ?? '',
        kategori_artikel_id:
            artikel?.kategori_artikel_id != null
                ? String(artikel.kategori_artikel_id)
                : '',
        ringkasan: artikel?.ringkasan ?? '',
        isi: artikel?.isi ?? '',
        status: artikel?.status ?? 'draf',
        diterbitkan_pada: artikel?.diterbitkan_pada ?? '',
        foto_sampul: null,
        hapus_foto_sampul: false,
    });
    const galat = form.errors;

    function kirim(e: FormEvent) {
        e.preventDefault();
        // POST multipart untuk tambah maupun ubah: PHP tidak membaca
        // berkas unggahan pada PUT murni.
        const tujuan =
            artikel === null
                ? '/admin/konten/artikel'
                : `/admin/konten/artikel/${artikel.id}`;
        form.post(tujuan, { forceFormData: true });
    }

    return (
        <AdminLayout
            judul={artikel === null ? 'Tambah Artikel' : 'Ubah Artikel'}
        >
            <Head
                title={artikel === null ? 'Tambah Artikel' : 'Ubah Artikel'}
            />

            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                {artikel === null ? 'Tambah Artikel' : 'Ubah Artikel'}
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                {artikel === null
                    ? 'Tulis berita atau informasi desa. Simpan sebagai draf bila belum siap tampil di website publik.'
                    : 'Perubahan artikel terbit langsung tampil di website publik setelah disimpan.'}
            </p>
            {artikel !== null && (
                <p className="mt-2 text-sm text-muted-foreground">
                    Alamat publik:{' '}
                    <span className="font-mono break-all">
                        /artikel/{artikel.slug}
                    </span>{' '}
                    (tidak berubah walau judul diganti)
                </p>
            )}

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
                        placeholder="Misalnya Gotong Royong Membersihkan Sungai"
                    />
                </Kolom>

                <div className="grid gap-5 sm:grid-cols-2">
                    <Kolom
                        id="kategori_artikel_id"
                        label="Kategori"
                        galat={galat.kategori_artikel_id}
                        bantuan="Boleh dikosongkan; artikel tetap tampil di daftar publik."
                    >
                        <NativeSelect
                            id="kategori_artikel_id"
                            value={form.data.kategori_artikel_id}
                            aria-invalid={Boolean(galat.kategori_artikel_id)}
                            onChange={(e) =>
                                form.setData(
                                    'kategori_artikel_id',
                                    e.target.value,
                                )
                            }
                        >
                            <option value="">Tanpa kategori</option>
                            {kategori.map((item) => (
                                <option key={item.id} value={item.id}>
                                    {item.nama}
                                </option>
                            ))}
                        </NativeSelect>
                    </Kolom>

                    <Kolom id="status" label="Status" galat={galat.status}>
                        <NativeSelect
                            id="status"
                            value={form.data.status}
                            aria-invalid={Boolean(galat.status)}
                            onChange={(e) =>
                                form.setData(
                                    'status',
                                    e.target.value as DataForm['status'],
                                )
                            }
                        >
                            <option value="draf">Draf (belum tampil)</option>
                            <option value="terbit">Terbit</option>
                        </NativeSelect>
                    </Kolom>
                </div>

                <Kolom
                    id="diterbitkan_pada"
                    label="Tanggal dan jam terbit"
                    galat={galat.diterbitkan_pada}
                    bantuan="Waktu Indonesia Barat (WIB). Kosongkan bila terbit sekarang. Tanggal mendatang berarti artikel terjadwal dan baru tampil pada waktunya."
                >
                    <Input
                        id="diterbitkan_pada"
                        type="datetime-local"
                        value={form.data.diterbitkan_pada}
                        aria-invalid={Boolean(galat.diterbitkan_pada)}
                        aria-describedby={
                            galat.diterbitkan_pada
                                ? 'galat-diterbitkan_pada'
                                : undefined
                        }
                        onChange={(e) =>
                            form.setData('diterbitkan_pada', e.target.value)
                        }
                    />
                </Kolom>

                <Kolom
                    id="ringkasan"
                    label="Ringkasan"
                    galat={galat.ringkasan}
                    bantuan="Satu-dua kalimat untuk daftar artikel dan pratinjau tautan. Boleh dikosongkan."
                >
                    <textarea
                        id="ringkasan"
                        value={form.data.ringkasan}
                        rows={2}
                        maxLength={500}
                        aria-invalid={Boolean(galat.ringkasan)}
                        aria-describedby={
                            galat.ringkasan ? 'galat-ringkasan' : undefined
                        }
                        className={kelasTextarea}
                        onChange={(e) =>
                            form.setData('ringkasan', e.target.value)
                        }
                    />
                </Kolom>

                <Kolom
                    id="isi"
                    label="Isi artikel"
                    galat={galat.isi}
                    bantuan="Pisahkan paragraf dengan baris kosong. Tulis **tebal** atau *miring* untuk penekanan; HTML tidak dipakai."
                >
                    <textarea
                        id="isi"
                        value={form.data.isi}
                        rows={14}
                        required
                        aria-invalid={Boolean(galat.isi)}
                        aria-describedby={galat.isi ? 'galat-isi' : undefined}
                        className={kelasTextarea}
                        onChange={(e) => form.setData('isi', e.target.value)}
                    />
                </Kolom>

                <Kolom
                    id="foto_sampul"
                    label="Foto sampul"
                    galat={galat.foto_sampul}
                    bantuan="JPG, PNG, atau WebP maksimal 5 MB. Foto diolah ulang sebelum tampil publik sehingga data lokasi di dalamnya hilang."
                >
                    {artikel?.foto_sampul_url &&
                        !form.data.hapus_foto_sampul &&
                        form.data.foto_sampul === null && (
                            <img
                                src={artikel.foto_sampul_url}
                                alt="Foto sampul saat ini"
                                className="max-h-48 w-full max-w-md rounded-lg object-cover"
                            />
                        )}
                    <PilihBerkas
                        id="foto_sampul"
                        accept="image/jpeg,image/png,image/webp"
                        berkas={form.data.foto_sampul}
                        teksKosong={
                            artikel?.foto_sampul_url
                                ? 'Foto sampul saat ini tetap dipakai'
                                : 'Belum ada foto sampul dipilih'
                        }
                        ariaInvalid={Boolean(galat.foto_sampul)}
                        ariaDescribedBy={
                            galat.foto_sampul ? 'galat-foto_sampul' : undefined
                        }
                        onPilih={(berkas) => {
                            form.setData('foto_sampul', berkas);
                            if (berkas !== null) {
                                form.setData('hapus_foto_sampul', false);
                            }
                        }}
                    />
                    {artikel?.foto_sampul_url && (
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

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Menyimpan…'
                            : artikel === null
                              ? 'Simpan Artikel'
                              : 'Simpan Perubahan'}
                    </Button>
                    <Link
                        href="/admin/konten/artikel"
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AdminLayout>
    );
}
