import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Kategori {
    id: number;
    nama: string;
    urutan: number;
    aktif: boolean;
    jumlah_terpakai: number;
}

interface GrupJenis {
    jenis: string;
    label: string;
    kategori: Kategori[];
}

interface KategoriProps {
    jenis: GrupJenis[];
    izin: { ubah: boolean };
    [key: string]: unknown;
}

interface TargetForm {
    id: number | null;
    jenis: string;
    labelJenis: string;
}

type AksiKonfirmasi = 'nonaktifkan' | 'hapus';

interface TargetKonfirmasi {
    aksi: AksiKonfirmasi;
    kategori: Kategori;
}

export default function KategoriMaster() {
    const { jenis, izin } = usePage<PropsBersama & KategoriProps>().props;
    const [targetForm, setTargetForm] = useState<TargetForm | null>(null);
    const [targetKonfirmasi, setTargetKonfirmasi] =
        useState<TargetKonfirmasi | null>(null);
    const [memproses, setMemproses] = useState(false);
    const form = useForm({ jenis: '', nama: '', urutan: '' });
    const galat = form.errors as Partial<Record<string, string>>;

    function bukaTambah(grup: GrupJenis) {
        setTargetForm({ id: null, jenis: grup.jenis, labelJenis: grup.label });
        form.setData({ jenis: grup.jenis, nama: '', urutan: '' });
        form.clearErrors();
    }

    function bukaUbah(grup: GrupJenis, kategori: Kategori) {
        setTargetForm({
            id: kategori.id,
            jenis: grup.jenis,
            labelJenis: grup.label,
        });
        form.setData({
            jenis: grup.jenis,
            nama: kategori.nama,
            urutan: String(kategori.urutan),
        });
        form.clearErrors();
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        if (!targetForm) {
            return;
        }
        const pilihan = {
            preserveScroll: true,
            onSuccess: () => {
                setTargetForm(null);
                toast.success(
                    targetForm.id === null
                        ? 'Kategori berhasil ditambahkan.'
                        : 'Kategori berhasil diperbarui.',
                );
            },
        };
        if (targetForm.id === null) {
            form.transform((data) => ({
                jenis: data.jenis,
                nama: data.nama,
                urutan: data.urutan === '' ? null : Number(data.urutan),
            }));
            form.post('/admin/pengaturan/kategori', pilihan);
        } else {
            form.transform((data) => ({
                nama: data.nama,
                urutan: Number(data.urutan),
            }));
            form.put(`/admin/pengaturan/kategori/${targetForm.id}`, pilihan);
        }
    }

    function ubahAktif(kategori: Kategori, aktif: boolean) {
        setMemproses(true);
        router.post(
            `/admin/pengaturan/kategori/${kategori.id}/${aktif ? 'aktifkan' : 'nonaktifkan'}`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setTargetKonfirmasi(null);
                    toast.success(
                        aktif
                            ? `Kategori ${kategori.nama} diaktifkan kembali.`
                            : `Kategori ${kategori.nama} dinonaktifkan.`,
                    );
                },
                onError: () =>
                    toast.error('Kategori tidak dapat diubah statusnya.'),
                onFinish: () => setMemproses(false),
            },
        );
    }

    function hapus(kategori: Kategori) {
        setMemproses(true);
        router.delete(`/admin/pengaturan/kategori/${kategori.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetKonfirmasi(null);
                toast.success(`Kategori ${kategori.nama} berhasil dihapus.`);
            },
            onError: (galatHapus) =>
                toast.error(
                    galatHapus.kategori ??
                        'Kategori tidak dapat dihapus permanen.',
                ),
            onFinish: () => setMemproses(false),
        });
    }

    return (
        <AdminLayout judul="Kategori Master">
            <Head title="Kategori Master" />

            <div>
                <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                    Kategori Master
                </h1>
                <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                    Pilihan kategori pada data penduduk, per jenis. Kategori
                    yang sudah dipakai penduduk tidak dapat dihapus permanen;
                    nonaktifkan saja agar tidak lagi ditawarkan pada formulir
                    dan import, sementara statistik dan data lama tetap utuh.
                </p>
            </div>

            {/* Jangkar ke tiap kelompok: halaman berisi delapan kelompok
                panjang, jadi operator tidak perlu menggulir dari atas.
                Satu baris yang bisa digeser mendatar di HP dan menempel
                di bawah bilah atas saat halaman digulir. */}
            <nav
                aria-label="Kelompok kategori"
                className="sticky top-16 z-20 mt-6 rounded-md border border-border bg-background px-2 py-2"
            >
                <ul className="flex gap-1 overflow-x-auto">
                    {jenis.map((grup) => (
                        <li key={grup.jenis} className="shrink-0">
                            <a
                                href={`#kategori-${grup.jenis}`}
                                className="inline-flex min-h-11 items-center rounded-md px-3 text-sm font-medium whitespace-nowrap hover:bg-accent hover:text-accent-foreground"
                            >
                                {grup.label}
                            </a>
                        </li>
                    ))}
                </ul>
            </nav>

            <div className="mt-6 flex flex-col gap-8">
                {jenis.map((grup) => (
                    <section
                        key={grup.jenis}
                        id={`kategori-${grup.jenis}`}
                        aria-label={grup.label}
                        className="scroll-mt-36"
                    >
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 className="text-lg font-bold">{grup.label}</h2>
                            {izin.ubah && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => bukaTambah(grup)}
                                >
                                    Tambah {grup.label}
                                </Button>
                            )}
                        </div>
                        {grup.kategori.length === 0 ? (
                            <p className="mt-2 text-sm text-muted-foreground">
                                Belum ada kategori {grup.label.toLowerCase()}.
                            </p>
                        ) : (
                            <ul className="mt-2 divide-y divide-border rounded-md border border-border">
                                {grup.kategori.map((kategori) => (
                                    <li
                                        key={kategori.id}
                                        // Kolom badge dan aksi lebarnya tetap,
                                        // jadi badge dan tombol Ubah sejajar
                                        // lurus di semua baris, ada Hapus atau
                                        // tidak. Di HP aksi turun ke baris
                                        // kedua dengan kolom yang sama.
                                        className={
                                            izin.ubah
                                                ? 'grid grid-cols-[minmax(0,1fr)_5rem] items-center gap-x-3 gap-y-2 px-3 py-2 sm:grid-cols-[minmax(0,1fr)_5rem_16rem]'
                                                : 'grid grid-cols-[minmax(0,1fr)_5rem] items-center gap-x-3 gap-y-2 px-3 py-2'
                                        }
                                    >
                                        <span className="min-w-0 flex-1">
                                            <span className="block truncate font-medium">
                                                {kategori.nama}
                                            </span>
                                            <span className="block text-sm text-muted-foreground">
                                                Urutan {kategori.urutan} · dipakai{' '}
                                                {kategori.jumlah_terpakai} data
                                                penduduk
                                            </span>
                                        </span>
                                        <Badge
                                            className="w-full"
                                            variant={
                                                kategori.aktif
                                                    ? 'sukses'
                                                    : 'outline'
                                            }
                                        >
                                            {kategori.aktif
                                                ? 'Aktif'
                                                : 'Nonaktif'}
                                        </Badge>
                                        {izin.ubah && (
                                            <span className="col-span-2 grid grid-cols-[4rem_7.25rem_4.25rem] gap-1 sm:col-span-1">
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    className="w-full"
                                                    onClick={() =>
                                                        bukaUbah(grup, kategori)
                                                    }
                                                >
                                                    Ubah
                                                </Button>
                                                {kategori.aktif ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="w-full"
                                                        onClick={() =>
                                                            setTargetKonfirmasi(
                                                                {
                                                                    aksi: 'nonaktifkan',
                                                                    kategori,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Nonaktifkan
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        className="w-full"
                                                        disabled={memproses}
                                                        onClick={() =>
                                                            ubahAktif(
                                                                kategori,
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        Aktifkan
                                                    </Button>
                                                )}
                                                {kategori.jumlah_terpakai ===
                                                0 ? (
                                                    <Button
                                                        type="button"
                                                        variant="destructive-outline"
                                                        size="sm"
                                                        className="w-full"
                                                        onClick={() =>
                                                            setTargetKonfirmasi(
                                                                {
                                                                    aksi: 'hapus',
                                                                    kategori,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        Hapus
                                                    </Button>
                                                ) : (
                                                    // Slot kosong: tanpa Hapus,
                                                    // kolom lain tidak bergeser.
                                                    <span aria-hidden="true" />
                                                )}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
            </div>

            <Dialog
                open={targetForm !== null}
                onOpenChange={(buka) => {
                    if (!buka) {
                        setTargetForm(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {targetForm?.id === null
                                ? `Tambah Kategori ${targetForm.labelJenis}`
                                : `Ubah Kategori ${targetForm?.labelJenis ?? ''}`}
                        </DialogTitle>
                        <DialogDescription>
                            Nama tampil pada formulir penduduk, template
                            import, dan statistik. Jenis kategori tidak dapat
                            diganti.
                        </DialogDescription>
                    </DialogHeader>
                    <form onSubmit={kirim} className="flex flex-col gap-4">
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="nama-kategori">Nama kategori</Label>
                            <Input
                                id="nama-kategori"
                                value={form.data.nama}
                                onChange={(e) =>
                                    form.setData('nama', e.target.value)
                                }
                                maxLength={100}
                                required
                            />
                            {galat.nama && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {galat.nama}
                                </p>
                            )}
                        </div>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="urutan-kategori">
                                Urutan tampil
                            </Label>
                            <Input
                                id="urutan-kategori"
                                type="number"
                                min={0}
                                max={9999}
                                value={form.data.urutan}
                                onChange={(e) =>
                                    form.setData('urutan', e.target.value)
                                }
                                placeholder={
                                    targetForm?.id === null
                                        ? 'Kosongkan untuk urutan terakhir'
                                        : undefined
                                }
                                required={targetForm?.id !== null}
                            />
                            {galat.urutan && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {galat.urutan}
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setTargetForm(null)}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Menyimpan…'
                                    : targetForm?.id === null
                                      ? 'Tambah Kategori'
                                      : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={targetKonfirmasi !== null}
                onOpenChange={(buka) => {
                    if (!buka) {
                        setTargetKonfirmasi(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {targetKonfirmasi?.aksi === 'hapus'
                                ? `Hapus kategori ${targetKonfirmasi.kategori.nama}?`
                                : `Nonaktifkan kategori ${targetKonfirmasi?.kategori.nama ?? ''}?`}
                        </DialogTitle>
                        <DialogDescription>
                            {targetKonfirmasi?.aksi === 'hapus'
                                ? 'Kategori ini belum dipakai data penduduk dan akan dihapus permanen. Tindakan ini tercatat di audit log.'
                                : 'Kategori tidak lagi ditawarkan pada formulir dan import. Data penduduk lama dan statistik tetap memakai kategori ini, dan kategori dapat diaktifkan kembali.'}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setTargetKonfirmasi(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant={
                                targetKonfirmasi?.aksi === 'hapus'
                                    ? 'destructive'
                                    : 'default'
                            }
                            disabled={memproses}
                            onClick={() => {
                                if (!targetKonfirmasi) {
                                    return;
                                }
                                if (targetKonfirmasi.aksi === 'hapus') {
                                    hapus(targetKonfirmasi.kategori);
                                } else {
                                    ubahAktif(
                                        targetKonfirmasi.kategori,
                                        false,
                                    );
                                }
                            }}
                        >
                            {memproses
                                ? 'Memproses…'
                                : targetKonfirmasi?.aksi === 'hapus'
                                  ? 'Hapus Permanen'
                                  : 'Nonaktifkan'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
