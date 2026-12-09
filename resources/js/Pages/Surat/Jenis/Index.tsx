import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import { Badge } from '@/components/ui/badge';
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
import { Label } from '@/components/ui/label';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface JenisSurat {
    id: number;
    nama: string;
    kode_klasifikasi: string;
    baku: boolean;
    izinkan_nonaktif: boolean;
    aktif: boolean;
    urutan: number;
    jumlah_field: number;
    jumlah_surat: number;
}

interface IndexProps {
    jenis: JenisSurat[];
    [key: string]: unknown;
}

type AksiKonfirmasi = 'nonaktifkan' | 'hapus';

interface TargetKonfirmasi {
    aksi: AksiKonfirmasi;
    jenis: JenisSurat;
}

export default function Index() {
    const { jenis, flash } = usePage<PropsBersama & IndexProps>().props;
    const [cari, setCari] = useState('');
    const [memuat, setMemuat] = useState(false);
    const [galatMuat, setGalatMuat] = useState(false);
    const [targetKonfirmasi, setTargetKonfirmasi] =
        useState<TargetKonfirmasi | null>(null);
    const [memproses, setMemproses] = useState(false);

    const tampil = useMemo(() => {
        const kata = cari.trim().toLowerCase();
        if (kata === '') {
            return jenis;
        }
        return jenis.filter(
            (item) =>
                item.nama.toLowerCase().includes(kata) ||
                item.kode_klasifikasi.toLowerCase().includes(kata),
        );
    }, [jenis, cari]);

    function muatUlang() {
        setGalatMuat(false);
        router.reload({
            onStart: () => setMemuat(true),
            onError: () => setGalatMuat(true),
            onFinish: () => setMemuat(false),
        });
    }

    function ubahAktif(item: JenisSurat, aktif: boolean) {
        setMemproses(true);
        router.post(
            `/surat/jenis/${item.id}/${aktif ? 'aktifkan' : 'nonaktifkan'}`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    setTargetKonfirmasi(null);
                    toast.success(
                        aktif
                            ? `Jenis surat ${item.nama} diaktifkan kembali.`
                            : `Jenis surat ${item.nama} dinonaktifkan.`,
                    );
                },
                onError: () =>
                    toast.error('Status jenis surat tidak dapat diubah.'),
                onFinish: () => setMemproses(false),
            },
        );
    }

    function hapus(item: JenisSurat) {
        setMemproses(true);
        router.delete(`/surat/jenis/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetKonfirmasi(null);
                toast.success(`Jenis surat ${item.nama} berhasil dihapus.`);
            },
            onError: (galat) =>
                toast.error(
                    galat.jenis ?? 'Jenis surat tidak dapat dihapus permanen.',
                ),
            onFinish: () => setMemproses(false),
        });
    }

    return (
        <AdminLayout judul="Jenis Surat">
            <Head title="Jenis Surat" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Jenis Surat
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Jenis surat yang dapat diterbitkan operator, beserta
                        redaksi dan isian tambahannya. Jenis yang sudah dipakai
                        surat tidak dapat dihapus permanen; nonaktifkan saja
                        agar arsip lama tetap utuh.
                    </p>
                </div>
                <Link href="/surat/jenis/tambah" className={buttonVariants()}>
                    Tambah Jenis Surat
                </Link>
            </div>

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <div className="mt-6 flex max-w-md flex-col gap-2">
                <Label htmlFor="cari-jenis">Cari nama atau kode klasifikasi</Label>
                <Input
                    id="cari-jenis"
                    value={cari}
                    onChange={(e) => setCari(e.target.value)}
                    placeholder="Misalnya domisili atau 470"
                />
            </div>

            <div className="mt-4 overflow-hidden rounded-lg border border-border">
                {galatMuat ? (
                    <DataState keadaan="galat" onCobaLagi={muatUlang} />
                ) : memuat ? (
                    <DataState
                        keadaan="memuat"
                        judul="Memuat jenis surat"
                        keterangan="Mohon tunggu sebentar."
                    />
                ) : tampil.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            jenis.length === 0
                                ? 'Belum ada jenis surat'
                                : 'Tidak ada jenis surat yang cocok'
                        }
                        keterangan={
                            jenis.length === 0
                                ? 'Tambahkan jenis surat pertama agar operator dapat menerbitkan surat.'
                                : 'Ubah kata pencarian untuk melihat jenis surat lain.'
                        }
                        aksi={
                            jenis.length === 0 ? (
                                <Link
                                    href="/surat/jenis/tambah"
                                    className={buttonVariants()}
                                >
                                    Tambah Jenis Surat
                                </Link>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setCari('')}
                                >
                                    Atur Ulang Pencarian
                                </Button>
                            )
                        }
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {tampil.map((item) => (
                            <li
                                key={item.id}
                                className="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-3"
                            >
                                <span className="min-w-0 flex-1 basis-56">
                                    <span className="block font-medium break-words">
                                        {item.nama}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        Kode {item.kode_klasifikasi} · urutan{' '}
                                        {item.urutan} · {item.jumlah_field}{' '}
                                        isian tambahan · dipakai{' '}
                                        {item.jumlah_surat} surat
                                        {item.izinkan_nonaktif &&
                                            ' · boleh untuk penduduk nonaktif'}
                                    </span>
                                    {item.jumlah_surat > 0 && (
                                        <span className="block text-sm text-muted-foreground">
                                            Sudah dipakai surat, hanya dapat
                                            dinonaktifkan.
                                        </span>
                                    )}
                                </span>
                                <span className="flex flex-wrap gap-1">
                                    <Badge
                                        variant={
                                            item.aktif
                                                ? 'secondary'
                                                : 'outline'
                                        }
                                    >
                                        {item.aktif ? 'Aktif' : 'Nonaktif'}
                                    </Badge>
                                    <Badge variant="outline">
                                        {item.baku ? 'Baku' : 'Buatan desa'}
                                    </Badge>
                                </span>
                                <span className="flex flex-wrap gap-1">
                                    <Link
                                        href={`/surat/jenis/${item.id}/ubah`}
                                        className={buttonVariants({
                                            variant: 'outline',
                                            size: 'sm',
                                        })}
                                    >
                                        Ubah
                                    </Link>
                                    {item.aktif ? (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            onClick={() =>
                                                setTargetKonfirmasi({
                                                    aksi: 'nonaktifkan',
                                                    jenis: item,
                                                })
                                            }
                                        >
                                            Nonaktifkan
                                        </Button>
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled={memproses}
                                            onClick={() =>
                                                ubahAktif(item, true)
                                            }
                                        >
                                            Aktifkan
                                        </Button>
                                    )}
                                    {item.jumlah_surat === 0 && (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            className="text-destructive hover:bg-destructive/10 hover:text-destructive"
                                            onClick={() =>
                                                setTargetKonfirmasi({
                                                    aksi: 'hapus',
                                                    jenis: item,
                                                })
                                            }
                                        >
                                            Hapus
                                        </Button>
                                    )}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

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
                                ? `Hapus jenis surat ${targetKonfirmasi.jenis.nama}?`
                                : `Nonaktifkan jenis surat ${targetKonfirmasi?.jenis.nama ?? ''}?`}
                        </DialogTitle>
                        <DialogDescription>
                            {targetKonfirmasi?.aksi === 'hapus'
                                ? targetKonfirmasi.jenis.baku
                                    ? 'Jenis baku ini belum dipakai surat dan akan dihapus permanen. Jenis ini tidak akan muncul lagi setelah update atau restore, dan tindakan ini tercatat di audit log.'
                                    : 'Jenis surat ini belum dipakai surat dan akan dihapus permanen. Tindakan ini tercatat di audit log.'
                                : 'Jenis surat tidak lagi ditawarkan saat membuat surat. Surat lama di arsip tetap utuh, dan jenis ini dapat diaktifkan kembali.'}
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
                                    hapus(targetKonfirmasi.jenis);
                                } else {
                                    ubahAktif(targetKonfirmasi.jenis, false);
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
