import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

import { DialogHapus } from '@/components/dialog-hapus';
import { DaftarRiwayat } from '@/components/riwayat-peristiwa';
import { Badge } from '@/components/ui/badge';
import { Button, buttonVariants } from '@/components/ui/button';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import {
    formatTanggal,
    LABEL_STATUS_AKTIF,
    type RiwayatPeristiwa,
} from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface DetailPenduduk {
    id: number;
    nama: string;
    nik: string;
    jenis_kelamin: string;
    tempat_lahir: string;
    tanggal_lahir: string | null;
    agama: string | null;
    pendidikan: string | null;
    pekerjaan: string | null;
    status_perkawinan: string | null;
    hubungan_keluarga: string | null;
    status_domisili: string | null;
    golongan_darah: string | null;
    disabilitas: string | null;
    nomor_kk: string | null;
    keluarga_id: number | null;
    dusun: string | null;
    rw: string | null;
    rt: string | null;
    alamat: string | null;
    domisili_luar: boolean;
    punya_ktp: boolean;
    punya_kk: boolean;
    nama_ayah: string | null;
    nama_ibu: string | null;
    telepon: string | null;
    foto_url: string | null;
    status_aktif: string;
    versi: number;
}

interface DetailProps {
    penduduk: DetailPenduduk;
    riwayat: RiwayatPeristiwa[];
    izin: { ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

function Baris({ label, nilai }: { label: string; nilai: string }) {
    return (
        <div className="grid gap-1 border-b border-border py-3 last:border-b-0 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-x-6">
            <dt className="text-sm font-medium text-muted-foreground">{label}</dt>
            <dd className="font-medium break-words">{nilai}</dd>
        </div>
    );
}

export default function Detail() {
    const { penduduk, riwayat, izin } =
        usePage<PropsBersama & DetailProps>().props;
    const [dialogHapus, setDialogHapus] = useState(false);
    const [menghapus, setMenghapus] = useState(false);
    const [galatHapus, setGalatHapus] = useState<string | undefined>();

    function hapus(alasan: string) {
        setMenghapus(true);
        setGalatHapus(undefined);
        router.delete(`/admin/penduduk/${penduduk.id}`, {
            data: { alasan_hapus: alasan, versi: penduduk.versi },
            onSuccess: () => toast.success('Data penduduk berhasil dihapus.'),
            onError: (galat) =>
                setGalatHapus(
                    galat.penduduk ?? galat.versi ?? galat.alasan_hapus ??
                        'Data penduduk tidak dapat dihapus.',
                ),
            onFinish: () => setMenghapus(false),
        });
    }

    const yaTidak = (nilai: boolean) => (nilai ? 'Ya' : 'Tidak');

    return (
        <AdminLayout judul="Detail Penduduk">
            <Head title={`Penduduk ${penduduk.nama}`} />
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div className="flex items-start gap-4">
                    {penduduk.foto_url && (
                        <img
                            src={penduduk.foto_url}
                            alt={`Foto ${penduduk.nama}`}
                            width={96}
                            height={96}
                            className="size-24 shrink-0 rounded-md border border-border object-cover"
                        />
                    )}
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                            {penduduk.nama}
                        </h1>
                        <p className="mt-2 flex flex-wrap items-center gap-2 text-muted-foreground">
                            <Badge
                                variant={
                                    penduduk.status_aktif === 'aktif'
                                        ? 'sukses'
                                        : 'outline'
                                }
                            >
                                {LABEL_STATUS_AKTIF[penduduk.status_aktif] ??
                                    penduduk.status_aktif}
                            </Badge>
                            <span>
                                {penduduk.status_domisili ?? '-'}
                                {penduduk.domisili_luar
                                    ? ', domisili luar desa'
                                    : ''}
                            </span>
                        </p>
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link
                        href="/admin/penduduk"
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        Kembali ke Daftar
                    </Link>
                    <Link
                        href={`/admin/penduduk/${penduduk.id}/peristiwa`}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        {izin.ubah ? 'Catat Peristiwa' : 'Riwayat Peristiwa'}
                    </Link>
                    {izin.ubah && (
                        <Link
                            href={`/admin/penduduk/${penduduk.id}/ubah`}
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

            <p className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm">
                Halaman ini menampilkan NIK dan nomor KK utuh. Akses Anda ke
                halaman ini tercatat di audit log.
            </p>

            <section
                aria-label="Data penduduk"
                className="mt-6 rounded-lg border border-border bg-card px-4 text-card-foreground sm:px-6"
            >
                <dl>
                    <Baris label="NIK" nilai={penduduk.nik} />
                    <Baris
                        label="Nomor KK"
                        nilai={penduduk.nomor_kk ?? 'Belum terdaftar dalam KK'}
                    />
                    {penduduk.keluarga_id !== null && (
                        <div className="grid gap-1 border-b border-border py-3 sm:grid-cols-[12rem_minmax(0,1fr)] sm:gap-x-6">
                            <dt className="text-sm font-medium text-muted-foreground">
                                Keluarga
                            </dt>
                            <dd>
                                <Link
                                    href={`/admin/keluarga/${penduduk.keluarga_id}`}
                                    className="font-medium text-primary underline decoration-primary/40 underline-offset-4 hover:decoration-primary"
                                >
                                    Lihat data keluarga
                                </Link>
                            </dd>
                        </div>
                    )}
                    <Baris
                        label="Jenis kelamin"
                        nilai={
                            penduduk.jenis_kelamin === 'L'
                                ? 'Laki-laki'
                                : 'Perempuan'
                        }
                    />
                    <Baris
                        label="Tempat, tanggal lahir"
                        nilai={`${penduduk.tempat_lahir}, ${formatTanggal(penduduk.tanggal_lahir)}`}
                    />
                    <Baris label="Agama" nilai={penduduk.agama ?? '-'} />
                    <Baris label="Pendidikan" nilai={penduduk.pendidikan ?? '-'} />
                    <Baris label="Pekerjaan" nilai={penduduk.pekerjaan ?? '-'} />
                    <Baris
                        label="Status perkawinan"
                        nilai={penduduk.status_perkawinan ?? '-'}
                    />
                    <Baris
                        label="Hubungan keluarga"
                        nilai={penduduk.hubungan_keluarga ?? '-'}
                    />
                    <Baris
                        label="Golongan darah"
                        nilai={penduduk.golongan_darah ?? '-'}
                    />
                    <Baris label="Disabilitas" nilai={penduduk.disabilitas ?? '-'} />
                    <Baris
                        label="Wilayah"
                        nilai={`Dusun ${penduduk.dusun ?? '-'}, RW ${penduduk.rw ?? '-'}, RT ${penduduk.rt ?? '-'}`}
                    />
                    <Baris label="Alamat" nilai={penduduk.alamat ?? '-'} />
                    <Baris label="Memiliki KTP" nilai={yaTidak(penduduk.punya_ktp)} />
                    <Baris label="Memiliki KK" nilai={yaTidak(penduduk.punya_kk)} />
                    <Baris label="Nama ayah" nilai={penduduk.nama_ayah ?? '-'} />
                    <Baris label="Nama ibu" nilai={penduduk.nama_ibu ?? '-'} />
                    <Baris label="Telepon" nilai={penduduk.telepon ?? '-'} />
                </dl>
            </section>

            <section
                aria-label="Riwayat peristiwa"
                className="mt-6 rounded-lg border border-border bg-card px-4 text-card-foreground sm:px-6"
            >
                <h2 className="pt-4 text-lg font-bold">Riwayat Peristiwa</h2>
                <DaftarRiwayat riwayat={riwayat} kelasKosong="py-6" />
            </section>

            <DialogHapus
                terbuka={dialogHapus}
                judul={`Hapus data ${penduduk.nama}?`}
                keterangan="Data dihapus lunak dan tetap tercatat di audit log. Kepala keluarga tidak dapat dihapus sebelum kepalanya diganti."
                memproses={menghapus}
                galat={galatHapus}
                onTutup={() => setDialogHapus(false)}
                onHapus={hapus}
            />
        </AdminLayout>
    );
}
