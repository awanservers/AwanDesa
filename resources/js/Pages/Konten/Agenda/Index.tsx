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

interface Agenda {
    id: number;
    judul: string;
    mulai_pada: string;
    selesai_pada: string | null;
    lokasi: string | null;
    keterangan: string | null;
    mendatang: boolean;
}

interface IndexProps {
    agenda: Agenda[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

type SaringanWaktu = 'semua' | 'mendatang' | 'lampau';

export default function Index() {
    const { agenda, izin, flash } = usePage<PropsBersama & IndexProps>().props;
    const [cari, setCari] = useState('');
    const [waktu, setWaktu] = useState<SaringanWaktu>('semua');
    const [targetHapus, setTargetHapus] = useState<Agenda | null>(null);
    const [memproses, setMemproses] = useState(false);

    const tampil = useMemo(() => {
        const kata = cari.trim().toLowerCase();
        return agenda.filter((item) => {
            if (waktu === 'mendatang' && !item.mendatang) {
                return false;
            }
            if (waktu === 'lampau' && item.mendatang) {
                return false;
            }
            return (
                kata === '' ||
                item.judul.toLowerCase().includes(kata) ||
                (item.lokasi?.toLowerCase().includes(kata) ?? false)
            );
        });
    }, [agenda, cari, waktu]);

    function hapus(item: Agenda) {
        setMemproses(true);
        router.delete(`/admin/konten/agenda/${item.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success(`Agenda ${item.judul} berhasil dihapus.`);
            },
            onError: () => toast.error('Agenda tidak dapat dihapus.'),
            onFinish: () => setMemproses(false),
        });
    }

    return (
        <AdminLayout judul="Agenda">
            <Head title="Agenda" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Agenda
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Kegiatan desa yang akan datang dan yang sudah
                        berlalu, untuk halaman agenda website publik.
                    </p>
                </div>
                {izin.tambah && (
                    <Link
                        href="/admin/konten/agenda/tambah"
                        className={buttonVariants()}
                    >
                        Tambah Agenda
                    </Link>
                )}
            </div>

            <KontenNav aktif="/admin/konten/agenda" />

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
                    <Label htmlFor="cari-agenda">Cari judul atau lokasi</Label>
                    <Input
                        id="cari-agenda"
                        value={cari}
                        onChange={(e) => setCari(e.target.value)}
                        placeholder="Misalnya musyawarah"
                    />
                </div>
                <div className="flex w-44 flex-col gap-2">
                    <Label htmlFor="saringan-waktu">Waktu</Label>
                    <NativeSelect
                        id="saringan-waktu"
                        value={waktu}
                        onChange={(e) =>
                            setWaktu(e.target.value as SaringanWaktu)
                        }
                    >
                        <option value="semua">Semua agenda</option>
                        <option value="mendatang">Mendatang</option>
                        <option value="lampau">Lampau</option>
                    </NativeSelect>
                </div>
            </div>

            <div className="mt-4 overflow-hidden rounded-lg border border-border">
                {tampil.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            agenda.length === 0
                                ? 'Belum ada agenda'
                                : 'Tidak ada agenda yang cocok'
                        }
                        keterangan={
                            agenda.length === 0
                                ? 'Tambahkan agenda pertama agar warga tahu kegiatan desa berikutnya.'
                                : 'Ubah kata pencarian atau saringan waktu untuk melihat agenda lain.'
                        }
                        aksi={
                            agenda.length === 0 && izin.tambah ? (
                                <Link
                                    href="/admin/konten/agenda/tambah"
                                    className={buttonVariants()}
                                >
                                    Tambah Agenda
                                </Link>
                            ) : agenda.length > 0 ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        setCari('');
                                        setWaktu('semua');
                                    }}
                                >
                                    Atur Ulang Saringan
                                </Button>
                            ) : undefined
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
                                        {item.judul}
                                    </span>
                                    <span className="block text-sm text-muted-foreground">
                                        {item.mulai_pada}
                                        {item.selesai_pada &&
                                            ` – ${item.selesai_pada}`}
                                        {item.lokasi && ` · ${item.lokasi}`}
                                    </span>
                                    {item.keterangan && (
                                        <span className="block text-sm text-muted-foreground break-words">
                                            {item.keterangan}
                                        </span>
                                    )}
                                </span>
                                <Badge
                                    variant={
                                        item.mendatang ? 'sukses' : 'outline'
                                    }
                                >
                                    {item.mendatang ? 'Mendatang' : 'Lampau'}
                                </Badge>
                                <span className="flex flex-wrap gap-1">
                                    {izin.ubah && (
                                        <Link
                                            href={`/admin/konten/agenda/${item.id}/ubah`}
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
                            </li>
                        ))}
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
                            Hapus agenda {targetHapus?.judul}?
                        </DialogTitle>
                        <DialogDescription>
                            Agenda ini akan dihapus permanen dan tidak lagi
                            tampil di website publik. Tindakan ini tercatat
                            di audit log.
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
