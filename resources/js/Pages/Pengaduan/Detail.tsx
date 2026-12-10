import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, MessageCircleIcon, PhoneIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { BadgeStatusPengaduan } from '@/components/badge-status-pengaduan';
import { Kolom } from '@/components/kolom-form';
import { buttonVariants, Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import { formatTanggalWaktu } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface DetailPengaduan {
    id: number;
    nama: string;
    hp: string;
    tautan_tel: string;
    tautan_wa: string;
    kategori: string;
    kategori_label: string;
    judul: string;
    isi: string;
    status: string;
    status_label: string;
    catatan_internal: string | null;
    foto_url: string | null;
    created_at: string | null;
    updated_at: string | null;
}

interface DetailProps {
    pengaduan: DetailPengaduan;
    status: { nilai: string; label: string }[];
    izin: { ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

const KELAS_TEXTAREA =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive disabled:cursor-not-allowed disabled:opacity-60 md:text-sm dark:bg-input/30';

/*
 * Detail pengaduan warga: isi lengkap dan foto lampiran, identitas
 * pengadu dengan tautan hubungi balik telepon/WhatsApp, serta
 * tindak lanjut (status dan catatan internal) untuk pemegang izin
 * pengaduan.ubah. Catatan internal tidak pernah tampil publik.
 */
export default function Detail() {
    const { pengaduan, status, izin, flash } =
        usePage<PropsBersama & DetailProps>().props;

    const form = useForm({
        status: pengaduan.status,
        catatan_internal: pengaduan.catatan_internal ?? '',
    });

    const [konfirmasiHapus, setKonfirmasiHapus] = useState(false);
    const [menghapus, setMenghapus] = useState(false);

    function hapus() {
        router.delete(`/admin/pengaduan/${pengaduan.id}`, {
            onStart: () => setMenghapus(true),
            onFinish: () => setMenghapus(false),
        });
    }

    function simpan(event: FormEvent) {
        event.preventDefault();
        form.put(`/admin/pengaduan/${pengaduan.id}`, {
            preserveScroll: true,
        });
    }

    return (
        <AdminLayout judul="Detail Pengaduan">
            <Head title={pengaduan.judul} />

            <Link
                href="/admin/pengaduan"
                className={buttonVariants({ variant: 'ghost', size: 'sm' })}
            >
                <ArrowLeftIcon className="size-4" aria-hidden="true" />
                Kembali ke daftar pengaduan
            </Link>

            <div className="mt-3 flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                        {pengaduan.judul}
                    </h1>
                    <p className="mt-2 text-muted-foreground">
                        Kategori {pengaduan.kategori_label} · masuk{' '}
                        {formatTanggalWaktu(pengaduan.created_at)}
                    </p>
                </div>
                <BadgeStatusPengaduan
                    status={pengaduan.status}
                    label={pengaduan.status_label}
                />
            </div>

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <div className="mt-6 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <section
                    aria-labelledby="isi-pengaduan"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                >
                    <h2 id="isi-pengaduan" className="text-base font-semibold">
                        Isi pengaduan
                    </h2>
                    <p className="mt-3 leading-relaxed whitespace-pre-wrap break-words">
                        {pengaduan.isi}
                    </p>

                    {pengaduan.foto_url && (
                        <figure className="mt-5">
                            <a
                                href={pengaduan.foto_url}
                                target="_blank"
                                rel="noreferrer"
                                className="block overflow-hidden rounded-lg border border-border"
                                aria-label="Buka foto lampiran pengaduan ukuran penuh"
                            >
                                <img
                                    src={pengaduan.foto_url}
                                    alt={`Foto lampiran pengaduan ${pengaduan.judul}`}
                                    width={1200}
                                    height={900}
                                    className="aspect-[4/3] w-full object-cover"
                                />
                            </a>
                            <figcaption className="mt-2 text-sm text-muted-foreground">
                                Foto lampiran dari pengadu. Ketuk untuk
                                membuka ukuran penuh.
                            </figcaption>
                        </figure>
                    )}
                </section>

                <div className="grid gap-4">
                    <section
                        aria-labelledby="pengadu"
                        className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                    >
                        <h2 id="pengadu" className="text-base font-semibold">
                            Pengadu
                        </h2>
                        <dl className="mt-3 grid gap-2 text-sm">
                            <div>
                                <dt className="text-muted-foreground">Nama</dt>
                                <dd className="font-medium break-words">
                                    {pengaduan.nama}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-muted-foreground">
                                    Nomor HP
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {pengaduan.hp}
                                </dd>
                            </div>
                        </dl>
                        <div className="mt-4 grid grid-cols-2 gap-2">
                            <a
                                href={pengaduan.tautan_tel}
                                className={buttonVariants({
                                    variant: 'outline',
                                })}
                            >
                                <PhoneIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                Telepon
                            </a>
                            <a
                                href={pengaduan.tautan_wa}
                                target="_blank"
                                rel="noreferrer"
                                className={buttonVariants()}
                            >
                                <MessageCircleIcon
                                    className="size-4"
                                    aria-hidden="true"
                                />
                                WhatsApp
                            </a>
                        </div>
                        <p className="mt-3 text-sm text-muted-foreground">
                            Hubungi pengadu untuk menindaklanjuti atau
                            meminta keterangan tambahan.
                        </p>
                    </section>

                    <section
                        aria-labelledby="tindak-lanjut"
                        className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                    >
                        <h2
                            id="tindak-lanjut"
                            className="text-base font-semibold"
                        >
                            Tindak lanjut
                        </h2>
                        {izin.ubah ? (
                            <form onSubmit={simpan} className="mt-3 grid gap-4">
                                <Kolom
                                    id="status"
                                    label="Status pengaduan"
                                    galat={form.errors.status}
                                >
                                    <NativeSelect
                                        id="status"
                                        value={form.data.status}
                                        aria-invalid={Boolean(
                                            form.errors.status,
                                        )}
                                        aria-describedby={
                                            form.errors.status
                                                ? 'galat-status'
                                                : undefined
                                        }
                                        onChange={(e) =>
                                            form.setData(
                                                'status',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        {status.map((item) => (
                                            <option
                                                key={item.nilai}
                                                value={item.nilai}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </NativeSelect>
                                </Kolom>
                                <Kolom
                                    id="catatan_internal"
                                    label="Catatan internal (opsional)"
                                    bantuan="Hanya untuk petugas panel, tidak tampil publik dan tidak terkirim ke pengadu."
                                    galat={form.errors.catatan_internal}
                                >
                                    <textarea
                                        id="catatan_internal"
                                        rows={4}
                                        maxLength={5000}
                                        value={form.data.catatan_internal}
                                        aria-invalid={Boolean(
                                            form.errors.catatan_internal,
                                        )}
                                        aria-describedby={
                                            form.errors.catatan_internal
                                                ? 'galat-catatan_internal'
                                                : undefined
                                        }
                                        onChange={(e) =>
                                            form.setData(
                                                'catatan_internal',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Misalnya sudah diteruskan ke petugas kebersihan."
                                        className={KELAS_TEXTAREA}
                                    />
                                </Kolom>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'Menyimpan…'
                                        : 'Simpan Tindak Lanjut'}
                                </Button>
                            </form>
                        ) : (
                            <div className="mt-3 grid gap-2 text-sm">
                                <p>
                                    Status saat ini:{' '}
                                    <span className="font-medium">
                                        {pengaduan.status_label}
                                    </span>
                                </p>
                                {pengaduan.catatan_internal ? (
                                    <p className="leading-relaxed whitespace-pre-wrap break-words">
                                        {pengaduan.catatan_internal}
                                    </p>
                                ) : (
                                    <p className="text-muted-foreground">
                                        Belum ada catatan internal.
                                    </p>
                                )}
                                <p className="text-muted-foreground">
                                    Akun ini hanya dapat melihat pengaduan.
                                    Minta izin ubah pengaduan ke admin untuk
                                    menindaklanjuti.
                                </p>
                            </div>
                        )}
                    </section>

                    {izin.hapus && (
                        <section
                            aria-labelledby="hapus-pengaduan"
                            className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                        >
                            <h2
                                id="hapus-pengaduan"
                                className="text-base font-semibold"
                            >
                                Hapus pengaduan
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                Untuk pengaduan spam atau salah kirim.
                                Pengaduan dan foto lampirannya dihapus
                                permanen dan tercatat di audit log.
                            </p>
                            {konfirmasiHapus ? (
                                <div className="mt-3 grid gap-2">
                                    <p className="text-sm font-medium">
                                        Yakin hapus pengaduan ini?
                                    </p>
                                    <div className="flex flex-wrap gap-2">
                                        <Button
                                            type="button"
                                            variant="destructive"
                                            disabled={menghapus}
                                            onClick={hapus}
                                        >
                                            {menghapus
                                                ? 'Menghapus…'
                                                : 'Ya, Hapus Permanen'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={menghapus}
                                            onClick={() =>
                                                setKonfirmasiHapus(false)
                                            }
                                        >
                                            Batal
                                        </Button>
                                    </div>
                                </div>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="mt-3"
                                    onClick={() => setKonfirmasiHapus(true)}
                                >
                                    Hapus Pengaduan Spam
                                </Button>
                            )}
                        </section>
                    )}
                </div>
            </div>
        </AdminLayout>
    );
}
