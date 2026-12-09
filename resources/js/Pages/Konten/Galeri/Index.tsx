import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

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
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Galeri {
    id: number;
    foto_url: string;
    keterangan: string | null;
    urutan: number;
}

interface IndexProps {
    galeri: Galeri[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

export default function Index() {
    const { galeri, izin, flash } = usePage<PropsBersama & IndexProps>().props;
    const [targetHapus, setTargetHapus] = useState<Galeri | null>(null);
    const [memproses, setMemproses] = useState(false);

    function hapus(item: Galeri) {
        setMemproses(true);
        router.delete(`/admin/konten/galeri/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success('Foto galeri berhasil dihapus.');
            },
            onError: () => toast.error('Foto galeri tidak dapat dihapus.'),
            onFinish: () => setMemproses(false),
        });
    }

    return (
        <AdminLayout judul="Galeri">
            <Head title="Galeri" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Galeri
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Foto kegiatan desa untuk website publik, tampil
                        mengikuti urutan yang diatur di sini.
                    </p>
                </div>
                {izin.tambah && (
                    <Link
                        href="/admin/konten/galeri/tambah"
                        className={buttonVariants()}
                    >
                        Tambah Foto
                    </Link>
                )}
            </div>

            <KontenNav aktif="/admin/konten/galeri" />

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            {galeri.length === 0 ? (
                <div className="mt-6 overflow-hidden rounded-lg border border-border">
                    <DataState
                        keadaan="kosong"
                        judul="Belum ada foto galeri"
                        keterangan={
                            izin.tambah
                                ? 'Tambahkan foto kegiatan pertama agar galeri website publik mulai terisi.'
                                : 'Foto kegiatan desa akan tampil di sini setelah ditambahkan operator konten.'
                        }
                        aksi={
                            izin.tambah ? (
                                <Link
                                    href="/admin/konten/galeri/tambah"
                                    className={buttonVariants()}
                                >
                                    Tambah Foto
                                </Link>
                            ) : undefined
                        }
                    />
                </div>
            ) : (
                <ul className="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {galeri.map((item) => (
                        <li
                            key={item.id}
                            className="overflow-hidden rounded-lg border border-border"
                        >
                            <img
                                src={item.foto_url}
                                alt={item.keterangan ?? 'Foto galeri desa'}
                                className="aspect-[4/3] w-full object-cover"
                                loading="lazy"
                            />
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-3">
                                <span className="min-w-0 flex-1 basis-40">
                                    <span className="block font-medium break-words">
                                        {item.keterangan ?? 'Tanpa keterangan'}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        Urutan {item.urutan}
                                    </span>
                                </span>
                                <span className="flex flex-wrap gap-1">
                                    {izin.ubah && (
                                        <Link
                                            href={`/admin/konten/galeri/${item.id}/ubah`}
                                            className={buttonVariants({
                                                variant: 'outline',
                                                size: 'sm',
                                            })}
                                        >
                                            Ubah
                                        </Link>
                                    )}
                                    {izin.hapus && (
                                        <Button
                                            type="button"
                                            variant="destructive-outline"
                                            size="sm"
                                            onClick={() => setTargetHapus(item)}
                                        >
                                            Hapus
                                        </Button>
                                    )}
                                </span>
                            </div>
                        </li>
                    ))}
                </ul>
            )}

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
                        <DialogTitle>Hapus foto galeri ini?</DialogTitle>
                        <DialogDescription>
                            {targetHapus?.keterangan
                                ? `Foto "${targetHapus.keterangan}" akan dihapus permanen dan tidak lagi tampil di website publik. Tindakan ini tercatat di audit log.`
                                : 'Foto ini akan dihapus permanen dan tidak lagi tampil di website publik. Tindakan ini tercatat di audit log.'}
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
                            disabled={memproses}
                            onClick={() => {
                                if (targetHapus) {
                                    hapus(targetHapus);
                                }
                            }}
                        >
                            {memproses ? 'Menghapus…' : 'Hapus Permanen'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
