import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { DialogHapus } from '@/components/dialog-hapus';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { formatTanggal, LABEL_STATUS_AKTIF } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface Anggota {
    id: number;
    nama: string;
    nik_masked: string | null;
    hubungan_keluarga: string | null;
    status_aktif: string;
    kepala: boolean;
}

interface DetailKeluarga {
    id: number;
    nomor_kk: string | null;
    kepala: string | null;
    alamat: string | null;
    domisili_luar: boolean;
    dusun: string | null;
    rw: string | null;
    rt: string | null;
    tanpa_kepala_sejak: string | null;
    versi: number;
    anggota: Anggota[];
}

interface DetailProps {
    keluarga: DetailKeluarga;
    izin: { ubah: boolean; hapus: boolean; penduduk_lihat: boolean };
    [key: string]: unknown;
}

export default function Detail() {
    const { keluarga, izin } = usePage<PropsBersama & DetailProps>().props;
    const [dialogHapus, setDialogHapus] = useState(false);
    const [menghapus, setMenghapus] = useState(false);
    const [galatHapus, setGalatHapus] = useState<string | undefined>();

    function hapus(alasan: string) {
        setMenghapus(true);
        setGalatHapus(undefined);
        router.delete(`/admin/keluarga/${keluarga.id}`, {
            data: { alasan_hapus: alasan, versi: keluarga.versi },
            onSuccess: () => toast.success('Data keluarga berhasil dihapus.'),
            onError: (galat) =>
                setGalatHapus(
                    galat.keluarga ?? galat.versi ?? galat.alasan_hapus ??
                        'Data keluarga tidak dapat dihapus.',
                ),
            onFinish: () => setMenghapus(false),
        });
    }

    return (
        <AdminLayout judul="Detail Keluarga">
            <Head title="Detail Keluarga" />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                        Keluarga {keluarga.kepala ?? 'tanpa kepala'}
                    </h1>
                    <p className="mt-2 leading-relaxed text-muted-foreground">
                        {keluarga.alamat ?? 'Alamat belum diisi'}
                        {keluarga.dusun
                            ? `, Dusun ${keluarga.dusun}, RW ${keluarga.rw ?? '-'}, RT ${keluarga.rt ?? '-'}`
                            : ''}
                        {keluarga.domisili_luar ? ', domisili luar desa' : ''}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link
                        href="/admin/keluarga"
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Kembali ke Daftar
                    </Link>
                    {izin.ubah && (
                        <Link
                            href={`/admin/keluarga/${keluarga.id}/ubah`}
                            className={buttonVariants()}
                        >
                            Ubah Data
                        </Link>
                    )}
                    {izin.hapus && (
                        <Button
                            type="button"
                            variant="destructive"
                            onClick={() => {
                                setGalatHapus(undefined);
                                setDialogHapus(true);
                            }}
                        >
                            Hapus Data
                        </Button>
                    )}
                </div>
            </div>

            {keluarga.tanpa_kepala_sejak && (
                <p
                    role="alert"
                    className="mt-4 rounded-md border border-destructive/50 bg-destructive/10 px-3 py-2 text-sm font-medium"
                >
                    Keluarga ini tanpa kepala keluarga sejak{' '}
                    {formatTanggal(keluarga.tanpa_kepala_sejak)}. Tunjuk kepala
                    baru lewat Ubah Data agar tanda ini selesai.
                </p>
            )}

            <p className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm">
                Nomor KK utuh: {keluarga.nomor_kk ?? 'belum ada nomor KK'}.
                Akses Anda ke halaman ini tercatat di audit log. NIK anggota
                tetap tersamar di sini.
            </p>

            <section aria-label="Anggota keluarga" className="mt-6">
                <h2 className="text-lg font-bold">
                    Anggota ({keluarga.anggota.length} orang)
                </h2>
                <div className="mt-3 overflow-hidden rounded-lg border border-border">
                    {keluarga.anggota.length === 0 ? (
                        <DataState
                            keadaan="kosong"
                            judul="Belum ada anggota"
                            keterangan={
                                izin.ubah
                                    ? 'Ubah data keluarga untuk memilih anggota dari data penduduk.'
                                    : 'Anggota belum dipilih. Minta operator berizin ubah untuk mengisinya.'
                            }
                            aksi={
                                izin.ubah ? (
                                    <Link
                                        href={`/admin/keluarga/${keluarga.id}/ubah`}
                                        className={buttonVariants()}
                                    >
                                        Pilih Anggota
                                    </Link>
                                ) : undefined
                            }
                        />
                    ) : (
                        <Table>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Nama</TableHead>
                                    <TableHead>NIK</TableHead>
                                    <TableHead>Hubungan Keluarga</TableHead>
                                    <TableHead>Status</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {keluarga.anggota.map((anggota) => (
                                    <TableRow key={anggota.id}>
                                        <TableCell className="font-medium">
                                            {izin.penduduk_lihat ? (
                                                <Link
                                                    href={`/admin/penduduk/${anggota.id}`}
                                                    className="text-primary underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
                                                >
                                                    {anggota.nama}
                                                </Link>
                                            ) : (
                                                anggota.nama
                                            )}
                                            {anggota.kepala && (
                                                <Badge
                                                    variant="secondary"
                                                    className="ml-2"
                                                >
                                                    Kepala keluarga
                                                </Badge>
                                            )}
                                        </TableCell>
                                        <TableCell>
                                            {anggota.nik_masked ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            {anggota.hubungan_keluarga ?? '-'}
                                        </TableCell>
                                        <TableCell>
                                            {LABEL_STATUS_AKTIF[
                                                anggota.status_aktif
                                            ] ?? anggota.status_aktif}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    )}
                </div>
            </section>

            <DialogHapus
                terbuka={dialogHapus}
                judul="Hapus data keluarga ini?"
                keterangan="Data dihapus lunak dan tetap tercatat di audit log. Keluarga yang masih memiliki anggota tidak dapat dihapus."
                memproses={menghapus}
                galat={galatHapus}
                onTutup={() => setDialogHapus(false)}
                onHapus={hapus}
            />
        </AdminLayout>
    );
}
