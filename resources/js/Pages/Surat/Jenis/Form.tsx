import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { useRef, type FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { Button, buttonVariants } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface FieldTambahan {
    kunci: string;
    label: string;
    tipe: string;
    wajib: boolean;
}

interface DataJenis {
    id: number;
    kunci_baku: string | null;
    baku: boolean;
    nama: string;
    kode_klasifikasi: string;
    template_redaksi: string;
    field_tambahan: FieldTambahan[];
    izinkan_nonaktif: boolean;
    aktif: boolean;
    urutan: number;
    jumlah_surat: number;
}

interface Placeholder {
    nama: string;
    label: string;
}

interface FormProps {
    jenis: DataJenis | null;
    placeholder: Placeholder[];
    [key: string]: unknown;
}

interface DataForm {
    nama: string;
    kode_klasifikasi: string;
    template_redaksi: string;
    field_tambahan: FieldTambahan[];
    izinkan_nonaktif: boolean;
    aktif: boolean;
    urutan: string;
    [key: string]: string | boolean | FieldTambahan[];
}

const REDAKSI_AWAL = [
    'Yang bertanda tangan di bawah ini, Kepala Desa {{nama_desa}}, Kecamatan {{kecamatan}}, Kabupaten {{kabupaten}}, menerangkan bahwa:',
    'Nama: {{nama}}\nNIK: {{nik}}\nAlamat: {{alamat}}, Dusun {{dusun}}, RT {{rt}}/RW {{rw}}, Desa {{nama_desa}}',
    'Yang bersangkutan adalah benar penduduk Desa {{nama_desa}}.',
    'Surat keterangan ini dibuat untuk keperluan {{keperluan}}.',
    'Demikian surat keterangan ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.',
].join('\n\n');

function dataAwal(jenis: DataJenis | null): DataForm {
    return {
        nama: jenis?.nama ?? '',
        kode_klasifikasi: jenis?.kode_klasifikasi ?? '',
        template_redaksi: jenis?.template_redaksi ?? REDAKSI_AWAL,
        field_tambahan: jenis?.field_tambahan ?? [],
        izinkan_nonaktif: jenis?.izinkan_nonaktif ?? false,
        aktif: jenis?.aktif ?? true,
        urutan: jenis ? String(jenis.urutan) : '',
    };
}

/** Kunci field dari label: huruf kecil, angka, garis bawah. */
function kunciDariLabel(label: string): string {
    return label
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+|_+$/g, '')
        .slice(0, 50);
}

export default function Form() {
    const { jenis, placeholder } = usePage<PropsBersama & FormProps>().props;
    const form = useForm<DataForm>(dataAwal(jenis));
    const galat = form.errors as Partial<Record<string, string>>;
    const redaksiRef = useRef<HTMLTextAreaElement>(null);
    const baku = jenis?.baku ?? false;

    function sisipPlaceholder(nama: string) {
        const sisipan = `{{${nama}}}`;
        const area = redaksiRef.current;
        const teks = form.data.template_redaksi;
        if (!area) {
            form.setData('template_redaksi', teks + sisipan);
            return;
        }
        const mulai = area.selectionStart ?? teks.length;
        const akhir = area.selectionEnd ?? teks.length;
        form.setData(
            'template_redaksi',
            teks.slice(0, mulai) + sisipan + teks.slice(akhir),
        );
        // Kembalikan fokus dan letakkan kursor sesudah sisipan,
        // setelah React menggambar ulang nilai textarea.
        requestAnimationFrame(() => {
            area.focus();
            const posisi = mulai + sisipan.length;
            area.setSelectionRange(posisi, posisi);
        });
    }

    function ubahField(indeks: number, perubahan: Partial<FieldTambahan>) {
        form.setData(
            'field_tambahan',
            form.data.field_tambahan.map((field, i) =>
                i === indeks ? { ...field, ...perubahan } : field,
            ),
        );
    }

    function ubahLabelField(indeks: number, label: string) {
        const field = form.data.field_tambahan[indeks];
        if (!field) {
            return;
        }
        // Kunci field yang sudah tersimpan tidak ikut berubah
        // saat label diganti, agar placeholder di redaksi tidak
        // yatim. Field baru kuncinya mengikuti label.
        const kunciLama = (jenis?.field_tambahan ?? []).some(
            (lama) => lama.kunci !== '' && lama.kunci === field.kunci,
        );
        const kunciOtomatis =
            !kunciLama &&
            (field.kunci === '' || field.kunci === kunciDariLabel(field.label));
        ubahField(indeks, {
            label,
            kunci: kunciOtomatis ? kunciDariLabel(label) : field.kunci,
        });
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            nama: data.nama,
            kode_klasifikasi: data.kode_klasifikasi,
            template_redaksi: data.template_redaksi,
            field_tambahan: data.field_tambahan,
            izinkan_nonaktif: data.izinkan_nonaktif,
            aktif: data.aktif,
            urutan: data.urutan === '' ? null : Number(data.urutan),
        }));
        const pilihan = {
            onSuccess: () =>
                toast.success(
                    jenis === null
                        ? 'Jenis surat berhasil ditambahkan.'
                        : 'Jenis surat berhasil diperbarui.',
                ),
            onError: () =>
                toast.error(
                    'Jenis surat belum tersimpan. Periksa isian yang ditandai.',
                ),
        };
        if (jenis === null) {
            form.post('/admin/surat/jenis', pilihan);
        } else {
            form.put(`/admin/surat/jenis/${jenis.id}`, pilihan);
        }
    }

    const placeholderField = form.data.field_tambahan.filter((field) =>
        /^[a-z0-9_]+$/.test(field.kunci),
    );

    return (
        <AdminLayout
            judul={jenis === null ? 'Tambah Jenis Surat' : 'Ubah Jenis Surat'}
        >
            <Head
                title={
                    jenis === null ? 'Tambah Jenis Surat' : 'Ubah Jenis Surat'
                }
            />

            <div className="min-w-0">
                <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                    {jenis === null
                        ? 'Tambah Jenis Surat'
                        : `Ubah ${jenis.nama}`}
                </h1>
                <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                    Redaksi ditulis sebagai teks biasa. Penanda seperti{' '}
                    {'{{nama}}'} diganti data warga saat surat diterbitkan;
                    klik penanda di daftar untuk menyisipkannya ke redaksi.
                </p>
            </div>

            {baku && (
                <p
                    role="note"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    Ini jenis surat baku dari aplikasi. Nama, kode, redaksi,
                    dan isian tambahan dapat diubah, tetapi aturan penduduk
                    nonaktifnya terkunci:{' '}
                    {jenis?.izinkan_nonaktif
                        ? 'jenis ini memang ditujukan untuk penduduk nonaktif (meninggal atau pindah).'
                        : 'jenis ini hanya untuk penduduk aktif.'}
                </p>
            )}

            <form onSubmit={kirim} className="mt-6 flex flex-col gap-6">
                <section
                    aria-label="Identitas jenis surat"
                    className="grid gap-4 rounded-lg border border-border bg-card p-4 text-card-foreground sm:grid-cols-2"
                >
                    <Kolom id="nama" label="Nama jenis surat" galat={galat.nama}>
                        <Input
                            id="nama"
                            value={form.data.nama}
                            onChange={(e) =>
                                form.setData('nama', e.target.value)
                            }
                            maxLength={150}
                            required
                            aria-invalid={Boolean(galat.nama)}
                        />
                    </Kolom>
                    <Kolom
                        id="kode_klasifikasi"
                        label="Kode klasifikasi"
                        galat={galat.kode_klasifikasi}
                        bantuan="Dipakai pada nomor surat, misalnya 470 atau 503."
                    >
                        <Input
                            id="kode_klasifikasi"
                            value={form.data.kode_klasifikasi}
                            onChange={(e) =>
                                form.setData(
                                    'kode_klasifikasi',
                                    e.target.value,
                                )
                            }
                            maxLength={20}
                            required
                            aria-invalid={Boolean(galat.kode_klasifikasi)}
                        />
                    </Kolom>
                    <Kolom
                        id="urutan"
                        label="Urutan tampil"
                        galat={galat.urutan}
                        bantuan={
                            jenis === null
                                ? 'Kosongkan untuk urutan terakhir.'
                                : undefined
                        }
                    >
                        <Input
                            id="urutan"
                            type="number"
                            min={0}
                            max={9999}
                            value={form.data.urutan}
                            onChange={(e) =>
                                form.setData('urutan', e.target.value)
                            }
                            aria-invalid={Boolean(galat.urutan)}
                        />
                    </Kolom>
                    <div className="flex flex-col justify-end gap-1">
                        <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                            <input
                                type="checkbox"
                                className="size-5 shrink-0 accent-primary"
                                checked={form.data.aktif}
                                onChange={(e) =>
                                    form.setData('aktif', e.target.checked)
                                }
                            />
                            Aktif, ditawarkan saat membuat surat
                        </label>
                        <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                            <input
                                type="checkbox"
                                className="size-5 shrink-0 accent-primary disabled:opacity-50"
                                checked={form.data.izinkan_nonaktif}
                                disabled={baku}
                                onChange={(e) =>
                                    form.setData(
                                        'izinkan_nonaktif',
                                        e.target.checked,
                                    )
                                }
                            />
                            Boleh untuk penduduk nonaktif (meninggal/pindah)
                            {baku && ' — terkunci untuk jenis baku'}
                        </label>
                    </div>
                </section>

                <section
                    aria-label="Isian tambahan"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-lg font-bold">Isian Tambahan</h2>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={form.data.field_tambahan.length >= 20}
                            title={
                                form.data.field_tambahan.length >= 20
                                    ? 'Maksimal 20 isian tambahan'
                                    : undefined
                            }
                            onClick={() =>
                                form.setData('field_tambahan', [
                                    ...form.data.field_tambahan,
                                    {
                                        kunci: '',
                                        label: '',
                                        tipe: 'teks',
                                        wajib: true,
                                    },
                                ])
                            }
                        >
                            Tambah Isian
                        </Button>
                    </div>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Isian khusus jenis ini, misalnya nama usaha. Isian yang
                        dipakai di redaksi harus wajib diisi.
                    </p>
                    {galat.field_tambahan && (
                        <p role="alert" className="mt-2 text-sm text-destructive">
                            {galat.field_tambahan}
                        </p>
                    )}
                    {form.data.field_tambahan.length === 0 ? (
                        <p className="mt-3 text-sm text-muted-foreground">
                            Belum ada isian tambahan. Jenis surat ini hanya
                            memakai data warga dan keperluan.
                        </p>
                    ) : (
                        <ul className="mt-3 flex flex-col gap-4">
                            {form.data.field_tambahan.map((field, indeks) => (
                                <li
                                    key={indeks}
                                    className="grid gap-3 rounded-md border border-border p-3 sm:grid-cols-2 lg:grid-cols-4"
                                >
                                    <Kolom
                                        id={`field-label-${indeks}`}
                                        label="Label isian"
                                        galat={
                                            galat[
                                                `field_tambahan.${indeks}.label`
                                            ]
                                        }
                                    >
                                        <Input
                                            id={`field-label-${indeks}`}
                                            value={field.label}
                                            onChange={(e) =>
                                                ubahLabelField(
                                                    indeks,
                                                    e.target.value,
                                                )
                                            }
                                            maxLength={100}
                                            placeholder="Misalnya Nama usaha"
                                        />
                                    </Kolom>
                                    <Kolom
                                        id={`field-kunci-${indeks}`}
                                        label="Kunci placeholder"
                                        galat={
                                            galat[
                                                `field_tambahan.${indeks}.kunci`
                                            ]
                                        }
                                        bantuan={
                                            field.kunci
                                                ? `Di redaksi: {{isian_${field.kunci}}}`
                                                : 'Huruf kecil, angka, garis bawah.'
                                        }
                                    >
                                        <Input
                                            id={`field-kunci-${indeks}`}
                                            value={field.kunci}
                                            onChange={(e) =>
                                                ubahField(indeks, {
                                                    kunci: e.target.value,
                                                })
                                            }
                                            maxLength={50}
                                            autoCapitalize="none"
                                            spellCheck={false}
                                        />
                                    </Kolom>
                                    <Kolom
                                        id={`field-tipe-${indeks}`}
                                        label="Tipe isian"
                                        galat={
                                            galat[
                                                `field_tambahan.${indeks}.tipe`
                                            ]
                                        }
                                    >
                                        <NativeSelect
                                            id={`field-tipe-${indeks}`}
                                            value={field.tipe}
                                            onChange={(e) =>
                                                ubahField(indeks, {
                                                    tipe: e.target.value,
                                                })
                                            }
                                        >
                                            <option value="teks">Teks</option>
                                            <option value="tanggal">
                                                Tanggal
                                            </option>
                                            <option value="angka">Angka</option>
                                            <option value="jam">Jam</option>
                                        </NativeSelect>
                                    </Kolom>
                                    <div className="flex flex-wrap items-end gap-1">
                                        <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                                            <input
                                                type="checkbox"
                                                className="size-5 shrink-0 accent-primary"
                                                checked={field.wajib}
                                                onChange={(e) =>
                                                    ubahField(indeks, {
                                                        wajib: e.target.checked,
                                                    })
                                                }
                                            />
                                            Wajib diisi
                                        </label>
                                        <Button
                                            type="button"
                                            variant="destructive-outline"
                                            size="sm"
                                            onClick={() =>
                                                form.setData(
                                                    'field_tambahan',
                                                    form.data.field_tambahan.filter(
                                                        (_, i) => i !== indeks,
                                                    ),
                                                )
                                            }
                                        >
                                            Hapus Isian
                                        </Button>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section
                    aria-label="Redaksi surat"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground"
                >
                    <Label htmlFor="template_redaksi">Redaksi surat</Label>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Pisahkan paragraf dengan baris kosong. Klik penanda
                        berikut untuk menyisipkannya pada posisi kursor.
                    </p>
                    <div className="mt-3 flex flex-wrap gap-2">
                        {placeholder.map((item) => (
                            <Button
                                key={item.nama}
                                type="button"
                                variant="outline"
                                size="sm"
                                className="h-auto min-h-11 whitespace-normal"
                                onClick={() => sisipPlaceholder(item.nama)}
                                aria-label={`Sisipkan penanda ${item.label}`}
                            >
                                <span className="font-mono break-all">
                                    {`{{${item.nama}}}`}
                                </span>
                                <span className="text-muted-foreground">
                                    {item.label}
                                </span>
                            </Button>
                        ))}
                        {placeholderField.map((field) => (
                            <Button
                                key={`isian-${field.kunci}`}
                                type="button"
                                variant="secondary"
                                size="sm"
                                className="h-auto min-h-11 whitespace-normal"
                                onClick={() =>
                                    sisipPlaceholder(`isian_${field.kunci}`)
                                }
                                aria-label={`Sisipkan penanda isian ${field.label || field.kunci}`}
                            >
                                <span className="font-mono break-all">
                                    {`{{isian_${field.kunci}}}`}
                                </span>
                                <span>{field.label || field.kunci}</span>
                            </Button>
                        ))}
                    </div>
                    <textarea
                        ref={redaksiRef}
                        id="template_redaksi"
                        value={form.data.template_redaksi}
                        onChange={(e) =>
                            form.setData('template_redaksi', e.target.value)
                        }
                        rows={16}
                        required
                        aria-invalid={Boolean(galat.template_redaksi)}
                        aria-describedby={
                            galat.template_redaksi
                                ? 'galat-template_redaksi'
                                : undefined
                        }
                        className="mt-3 w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 font-mono text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                    />
                    {galat.template_redaksi && (
                        <p
                            id="galat-template_redaksi"
                            role="alert"
                            className="mt-2 text-sm text-destructive"
                        >
                            {galat.template_redaksi}
                        </p>
                    )}
                </section>

                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Menyimpan…'
                            : jenis === null
                              ? 'Tambah Jenis Surat'
                              : 'Simpan Perubahan'}
                    </Button>
                    <Link
                        href="/admin/surat/jenis"
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Batal
                    </Link>
                </div>
            </form>
        </AdminLayout>
    );
}
