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

type StatusTampil = 'aktif' | 'belum_tampil' | 'kedaluwarsa';

interface Pengumuman {
    id: number;
    judul: string;
    isi: string;
    mulai_tampil_pada: string | null;
    berakhir_tampil_pada: string | null;
    status_tampil: StatusTampil;
}

interface IndexProps {
    pengumuman: Pengumuman[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

type SaringanStatus = 'semua' | StatusTampil;

const LABEL_STATUS: Record<
    StatusTampil,
    { teks: string; variant: 'sukses' | 'secondary' | 'outline' }
> = {
    aktif: { teks: 'Sedang tampil', variant: 'sukses' },
    belum_tampil: { teks: 'Belum tampil', variant: 'secondary' },
    kedaluwarsa: { teks: 'Kedaluwarsa', variant: 'outline' },
};

function teksMasaTampil(item: Pengumuman): string {
    if (item.mulai_tampil_pada && item.berakhir_tampil_pada) {
        return `Tampil ${item.mulai_tampil_pada} – ${item.berakhir_tampil_pada}`;
    }
    if (item.mulai_tampil_pada) {
        return `Tampil mulai ${item.mulai_tampil_pada}, tanpa batas akhir`;
    }
    if (item.berakhir_tampil_pada) {
        return `Tampil sampai ${item.berakhir_tampil_pada}`;
    }
    return 'Selalu tampil';
}

export default function Index() {
    const { pengumuman, izin, flash } =
        usePage<PropsBersama & IndexProps>().props;
    const [cari, setCari] = useState('');
    const [status, setStatus] = useState<SaringanStatus>('semua');
    const [targetHapus, setTargetHapus] = useState<Pengumuman | null>(null);
    const [memproses, setMemproses] = useState(false);

    const tampil = useMemo(() => {
        const kata = cari.trim().toLowerCase();
        return pengumuman.filter((item) => {
            if (status !== 'semua' && item.status_tampil !== status) {
                return false;
            }
            return kata === '' || item.judul.toLowerCase().includes(kata);
        });
    }, [pengumuman, cari, status]);

    function hapus(item: Pengumuman) {
        setMemproses(true);
        router.delete(`/admin/konten/pengumuman/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success(`Pengumuman ${item.judul} berhasil dihapus.`);
            },
            onError: () => toast.error('Pengumuman tidak dapat dihapus.'),
            onFinish: () => setMemproses(false),
        });
    }

    return (
        <AdminLayout judul="Pengumuman">
            <Head title="Pengumuman" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Pengumuman
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Pemberitahuan untuk warga di website publik.
                        Pengumuman yang belum mulai atau sudah kedaluwarsa
                        tidak tampil ke pengunjung.
                    </p>
                </div>
                {izin.tambah && (
                    <Link
                        href="/admin/konten/pengumuman/tambah"
                        className={buttonVariants()}
                    >
                        Tambah Pengumuman
                    </Link>
                )}
            </div>

            <KontenNav aktif="/admin/konten/pengumuman" />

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
                    <Label htmlFor="cari-pengumuman">Cari judul</Label>
                    <Input
                        id="cari-pengumuman"
                        value={cari}
                        onChange={(e) => setCari(e.target.value)}
                        placeholder="Misalnya pelayanan libur"
                    />
                </div>
                <div className="flex w-48 flex-col gap-2">
                    <Label htmlFor="saringan-status">Status tampil</Label>
                    <NativeSelect
                        id="saringan-status"
                        value={status}
                        onChange={(e) =>
                            setStatus(e.target.value as SaringanStatus)
                        }
                    >
                        <option value="semua">Semua status</option>
                        <option value="aktif">Sedang tampil</option>
                        <option value="belum_tampil">Belum tampil</option>
                        <option value="kedaluwarsa">Kedaluwarsa</option>
                    </NativeSelect>
                </div>
            </div>

            <div className="mt-4 overflow-hidden rounded-lg border border-border">
                {tampil.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            pengumuman.length === 0
                                ? 'Belum ada pengumuman'
                                : 'Tidak ada pengumuman yang cocok'
                        }
                        keterangan={
                            pengumuman.length === 0
                                ? 'Tambahkan pengumuman pertama, misalnya jadwal pelayanan atau kegiatan desa.'
                                : 'Ubah kata pencarian atau saringan status untuk melihat pengumuman lain.'
                        }
                        aksi={
                            pengumuman.length === 0 && izin.tambah ? (
                                <Link
                                    href="/admin/konten/pengumuman/tambah"
                                    className={buttonVariants()}
                                >
                                    Tambah Pengumuman
                                </Link>
                            ) : pengumuman.length > 0 ? (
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
                            const label = LABEL_STATUS[item.status_tampil];
                            return (
                                <li
                                    key={item.id}
                                    className="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-3"
                                >
                                    <span className="min-w-0 flex-1 basis-56">
                                        <span className="block font-medium break-words">
                                            {item.judul}
                                        </span>
                                        <span className="block text-sm text-muted-foreground">
                                            {teksMasaTampil(item)}
                                        </span>
                                        <span className="mt-1 line-clamp-2 block text-sm text-muted-foreground break-words">
                                            {item.isi}
                                        </span>
                                    </span>
                                    <Badge variant={label.variant}>
                                        {label.teks}
                                    </Badge>
                                    <span className="flex flex-wrap gap-1">
                                        {izin.ubah && (
                                            <Link
                                                href={`/admin/konten/pengumuman/${item.id}/ubah`}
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
                            Hapus pengumuman {targetHapus?.judul}?
                        </DialogTitle>
                        <DialogDescription>
                            Pengumuman ini akan dihapus permanen dan tidak
                            lagi tampil di website publik. Tindakan ini
                            tercatat di audit log.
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
