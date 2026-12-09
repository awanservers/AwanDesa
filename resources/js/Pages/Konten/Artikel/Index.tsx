import { Head, Link, router, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';

import { KontenNav } from '@/components/konten-nav';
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
import { NativeSelect } from '@/components/ui/native-select';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Artikel {
    id: number;
    judul: string;
    slug: string;
    status: 'draf' | 'terbit';
    terbit_publik: boolean;
    kategori: { id: number; nama: string } | null;
    foto_sampul_url: string | null;
    diterbitkan_pada: string | null;
}

interface IndexProps {
    artikel: Artikel[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

type SaringanStatus = 'semua' | 'terbit' | 'terjadwal' | 'draf';

function labelStatus(item: Artikel): { teks: string; variant: 'sukses' | 'outline' | 'secondary' } {
    if (item.status === 'draf') {
        return { teks: 'Draf', variant: 'outline' };
    }
    return item.terbit_publik
        ? { teks: 'Terbit', variant: 'sukses' }
        : { teks: 'Terjadwal', variant: 'secondary' };
}

export default function Index() {
    const { artikel, izin, flash } = usePage<PropsBersama & IndexProps>().props;
    const [cari, setCari] = useState('');
    const [status, setStatus] = useState<SaringanStatus>('semua');
    const [targetHapus, setTargetHapus] = useState<Artikel | null>(null);
    const [memproses, setMemproses] = useState(false);

    const tampil = useMemo(() => {
        const kata = cari.trim().toLowerCase();
        return artikel.filter((item) => {
            if (status === 'draf' && item.status !== 'draf') {
                return false;
            }
            if (status === 'terbit' && !item.terbit_publik) {
                return false;
            }
            if (
                status === 'terjadwal' &&
                !(item.status === 'terbit' && !item.terbit_publik)
            ) {
                return false;
            }
            return (
                kata === '' ||
                item.judul.toLowerCase().includes(kata) ||
                (item.kategori?.nama.toLowerCase().includes(kata) ?? false)
            );
        });
    }, [artikel, cari, status]);

    function hapus(item: Artikel) {
        setMemproses(true);
        router.delete(`/admin/konten/artikel/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success(`Artikel ${item.judul} berhasil dihapus.`);
            },
            onError: () => toast.error('Artikel tidak dapat dihapus.'),
            onFinish: () => setMemproses(false),
        });
    }

    return (
        <AdminLayout judul="Artikel">
            <Head title="Artikel" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Artikel
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Berita dan informasi desa untuk website publik.
                        Artikel draf dan yang terjadwal belum tampil ke
                        pengunjung.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {izin.tambah && (
                        <Link
                            href="/admin/konten/artikel/tambah"
                            className={buttonVariants()}
                        >
                            Tambah Artikel
                        </Link>
                    )}
                </div>
            </div>

            <KontenNav aktif="/admin/konten/artikel" />

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <div className="mt-6 flex flex-wrap gap-4">
                <div className="flex min-w-56 flex-1 flex-col gap-2 sm:max-w-md">
                    <Label htmlFor="cari-artikel">Cari judul atau kategori</Label>
                    <Input
                        id="cari-artikel"
                        value={cari}
                        onChange={(e) => setCari(e.target.value)}
                        placeholder="Misalnya gotong royong"
                    />
                </div>
                <div className="flex w-44 flex-col gap-2">
                    <Label htmlFor="saringan-status">Status</Label>
                    <NativeSelect
                        id="saringan-status"
                        value={status}
                        onChange={(e) =>
                            setStatus(e.target.value as SaringanStatus)
                        }
                    >
                        <option value="semua">Semua status</option>
                        <option value="terbit">Terbit</option>
                        <option value="terjadwal">Terjadwal</option>
                        <option value="draf">Draf</option>
                    </NativeSelect>
                </div>
            </div>

            <div className="mt-4 overflow-hidden rounded-lg border border-border">
                {tampil.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            artikel.length === 0
                                ? 'Belum ada artikel'
                                : 'Tidak ada artikel yang cocok'
                        }
                        keterangan={
                            artikel.length === 0
                                ? 'Tambahkan artikel pertama agar website publik desa mulai terisi.'
                                : 'Ubah kata pencarian atau saringan status untuk melihat artikel lain.'
                        }
                        aksi={
                            artikel.length === 0 && izin.tambah ? (
                                <Link
                                    href="/admin/konten/artikel/tambah"
                                    className={buttonVariants()}
                                >
                                    Tambah Artikel
                                </Link>
                            ) : artikel.length > 0 ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setCari('');
                                        setStatus('semua');
                                    }}
                                >
                                    Atur Ulang Saringan
                                </Button>
                            ) : undefined
                        }
                    />
                ) : (
                    <ul className="divide-y divide-border">
                        {tampil.map((item) => {
                            const label = labelStatus(item);
                            return (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-3"
                                >
                                    {item.foto_sampul_url && (
                                        <img
                                            src={item.foto_sampul_url}
                                            alt=""
                                            className="h-12 w-16 shrink-0 rounded-md object-cover"
                                        />
                                    )}
                                    <span className="min-w-0 flex-1 basis-56">
                                        <span className="block font-medium break-words">
                                            {item.judul}
                                        </span>
                                        <span className="block text-sm text-muted-foreground">
                                            {item.kategori
                                                ? item.kategori.nama
                                                : 'Tanpa kategori'}
                                            {item.diterbitkan_pada &&
                                                ` · ${item.diterbitkan_pada}`}
                                            {` · /artikel/${item.slug}`}
                                        </span>
                                    </span>
                                    <Badge variant={label.variant}>
                                        {label.teks}
                                    </Badge>
                                    <span className="flex flex-wrap gap-1">
                                        {izin.ubah && (
                                            <Link
                                                href={`/admin/konten/artikel/${item.id}/ubah`}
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
                                                onClick={() =>
                                                    setTargetHapus(item)
                                                }
                                            >
                                                Hapus
                                            </Button>
                                        )}
                                    </span>
                                </li>
                            );
                        })}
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
                            Hapus artikel {targetHapus?.judul}?
                        </DialogTitle>
                        <DialogDescription>
                            Artikel beserta foto sampulnya akan dihapus
                            permanen dan tidak lagi tampil di website
                            publik. Tindakan ini tercatat di audit log.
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
