import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { KontenNav } from '@/components/konten-nav';
import { Button, buttonVariants } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Kategori {
    id: number;
    nama: string;
    slug: string;
    urutan: number;
    jumlah_artikel: number;
}

interface KategoriProps {
    kategori: Kategori[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

export default function Kategori() {
    const { kategori, izin, flash } = usePage<PropsBersama & KategoriProps>().props;
    const formTambah = useForm({ nama: '', urutan: '' });
    const [targetUbah, setTargetUbah] = useState<Kategori | null>(null);
    const formUbah = useForm({ nama: '', urutan: '' });
    const [targetHapus, setTargetHapus] = useState<Kategori | null>(null);
    const [memprosesHapus, setMemprosesHapus] = useState(false);

    function tambah(e: FormEvent) {
        e.preventDefault();
        formTambah.post('/admin/konten/kategori', {
            preserveScroll: true,
            onSuccess: () => formTambah.reset(),
        });
    }

    function mulaiUbah(item: Kategori) {
        setTargetUbah(item);
        formUbah.setData({ nama: item.nama, urutan: String(item.urutan) });
        formUbah.clearErrors();
    }

    function simpanUbah(e: FormEvent) {
        e.preventDefault();
        if (targetUbah === null) {
            return;
        }
        formUbah.put(`/admin/konten/kategori/${targetUbah.id}`, {
            preserveScroll: true,
            onSuccess: () => setTargetUbah(null),
        });
    }

    function hapus(item: Kategori) {
        setMemprosesHapus(true);
        router.delete(`/admin/konten/kategori/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success(`Kategori ${item.nama} berhasil dihapus.`);
            },
            onError: () => toast.error('Kategori tidak dapat dihapus.'),
            onFinish: () => setMemprosesHapus(false),
        });
    }

    return (
        <AdminLayout judul="Kategori Artikel">
            <Head title="Kategori Artikel" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Kategori Artikel
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Kelompok artikel di website publik, misalnya Berita
                        Desa atau Kegiatan. Artikel boleh tanpa kategori.
                    </p>
                </div>
            </div>

            <KontenNav aktif="/admin/konten/kategori" />

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            {izin.tambah && (
                <form
                    onSubmit={tambah}
                    className="mt-6 flex max-w-2xl flex-wrap items-end gap-4"
                >
                    <Kolom
                        id="nama-baru"
                        label="Nama kategori baru"
                        galat={formTambah.errors.nama}
                        className="min-w-56 flex-1"
                    >
                        <Input
                            id="nama-baru"
                            value={formTambah.data.nama}
                            maxLength={100}
                            required
                            aria-invalid={Boolean(formTambah.errors.nama)}
                            aria-describedby={
                                formTambah.errors.nama
                                    ? 'galat-nama-baru'
                                    : undefined
                            }
                            onChange={(e) =>
                                formTambah.setData('nama', e.target.value)
                            }
                            placeholder="Misalnya Berita Desa"
                        />
                    </Kolom>
                    <Kolom
                        id="urutan-baru"
                        label="Urutan tampil"
                        galat={formTambah.errors.urutan}
                        className="w-32"
                    >
                        <Input
                            id="urutan-baru"
                            type="number"
                            min={0}
                            max={9999}
                            value={formTambah.data.urutan}
                            aria-invalid={Boolean(formTambah.errors.urutan)}
                            onChange={(e) =>
                                formTambah.setData('urutan', e.target.value)
                            }
                            placeholder="Otomatis"
                        />
                    </Kolom>
                    <Button type="submit" disabled={formTambah.processing}>
                        {formTambah.processing
                            ? 'Menambah…'
                            : 'Tambah Kategori'}
                    </Button>
                </form>
            )}

            <div className="mt-6 max-w-3xl overflow-hidden rounded-lg border border-border">
                {kategori.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul="Belum ada kategori artikel"
                        keterangan={
                            izin.tambah
                                ? 'Tambahkan kategori pertama, atau biarkan artikel tanpa kategori.'
                                : 'Artikel tetap dapat tampil tanpa kategori.'
                        }
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {kategori.map((item) =>
                            targetUbah?.id === item.id ? (
                                <li key={item.id} className="px-3 py-3">
                                    <form
                                        onSubmit={simpanUbah}
                                        className="flex flex-wrap items-end gap-4"
                                    >
                                        <Kolom
                                            id={`nama-${item.id}`}
                                            label="Nama kategori"
                                            galat={formUbah.errors.nama}
                                            className="min-w-56 flex-1"
                                        >
                                            <Input
                                                id={`nama-${item.id}`}
                                                value={formUbah.data.nama}
                                                maxLength={100}
                                                required
                                                aria-invalid={Boolean(
                                                    formUbah.errors.nama,
                                                )}
                                                onChange={(e) =>
                                                    formUbah.setData(
                                                        'nama',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Kolom>
                                        <Kolom
                                            id={`urutan-${item.id}`}
                                            label="Urutan tampil"
                                            galat={formUbah.errors.urutan}
                                            className="w-32"
                                        >
                                            <Input
                                                id={`urutan-${item.id}`}
                                                type="number"
                                                min={0}
                                                max={9999}
                                                required
                                                value={formUbah.data.urutan}
                                                aria-invalid={Boolean(
                                                    formUbah.errors.urutan,
                                                )}
                                                onChange={(e) =>
                                                    formUbah.setData(
                                                        'urutan',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                        </Kolom>
                                        <span className="flex flex-wrap gap-1">
                                            <Button
                                                type="submit"
                                                size="sm"
                                                disabled={formUbah.processing}
                                            >
                                                {formUbah.processing
                                                    ? 'Menyimpan…'
                                                    : 'Simpan'}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() =>
                                                    setTargetUbah(null)
                                                }
                                            >
                                                Batal
                                            </Button>
                                        </span>
                                    </form>
                                    <p className="mt-2 text-sm text-muted-foreground">
                                        Alamat saringan publik{' '}
                                        <span className="font-mono">
                                            ?kategori={item.slug}
                                        </span>{' '}
                                        tidak berubah walau nama diganti.
                                    </p>
                                </li>
                            ) : (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-3"
                                >
                                    <span className="min-w-0 flex-1 basis-56">
                                        <span className="block font-medium break-words">
                                            {item.nama}
                                        </span>
                                        <span className="block text-sm text-muted-foreground">
                                            Urutan {item.urutan} ·{' '}
                                            {item.jumlah_artikel} artikel ·{' '}
                                            <span className="font-mono">
                                                ?kategori={item.slug}
                                            </span>
                                        </span>
                                    </span>
                                    <span className="flex flex-wrap gap-1">
                                        {izin.ubah && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                onClick={() => mulaiUbah(item)}
                                            >
                                                Ubah
                                            </Button>
                                        )}
                                        {izin.hapus && (
                                            <Button
                                                type="button"
                                                variant="destructive-outline"
                                                size="sm"
                                                onClick={() =>
                                                    setTargetHapus(item)
                                                }
                                            >
                                                Hapus
                                            </Button>
                                        )}
                                    </span>
                                </li>
                            ),
                        )}
                    </ul>
                )}
            </div>

            <Dialog
                open={targetHapus !== null}
                onOpenChange={(buka) => {
                    if (!buka) {
                        setTargetHapus(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Hapus kategori {targetHapus?.nama}?
                        </DialogTitle>
                        <DialogDescription>
                            {targetHapus !== null &&
                            targetHapus.jumlah_artikel > 0
                                ? `${targetHapus.jumlah_artikel} artikel di kategori ini tidak ikut terhapus; artikel itu menjadi tanpa kategori. Tindakan ini tercatat di audit log.`
                                : 'Kategori ini akan dihapus permanen. Tindakan ini tercatat di audit log.'}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setTargetHapus(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={memprosesHapus}
                            onClick={() => {
                                if (targetHapus) {
                                    hapus(targetHapus);
                                }
                            }}
                        >
                            {memprosesHapus ? 'Menghapus…' : 'Hapus Permanen'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
