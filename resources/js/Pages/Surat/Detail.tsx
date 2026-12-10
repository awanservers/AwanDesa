import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, PrinterIcon, TriangleAlertIcon } from 'lucide-react';
import { useState } from 'react';

import KopSurat, { type Kop } from '@/Components/KopSurat';
import { Kolom } from '@/components/kolom-form';
import { Badge } from '@/components/ui/badge';
import { buttonVariants, Button } from '@/components/ui/button';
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

interface DetailSurat {
    id: number;
    nomor_lengkap: string | null;
    jenis_nama: string | null;
    kode_klasifikasi: string | null;
    nama_warga: string | null;
    sumber_manual: boolean;
    keperluan: string | null;
    isian_tambahan: { kunci: string; label: string; nilai: string }[];
    kop: Kop;
    isi_html: string;
    tanggal_label: string | null;
    penandatangan: {
        nama: string | null;
        jabatan: string | null;
        keterangan: string | null;
    };
    penerbit_nama: string | null;
    status: string;
    alasan_batal: string | null;
    dibatalkan_label: string | null;
}

interface DetailProps {
    surat: DetailSurat;
    izin: { tambah: boolean; ubah: boolean };
    [key: string]: unknown;
}

/*
 * Detail arsip surat: isi persis snapshot saat terbit, walau data
 * penduduk, template, atau identitas desa berubah sesudahnya.
 * Pembatalan beralasan wajib dan nomor tidak dipakai ulang;
 * cetak ulang memakai snapshot yang sama dan ditandai sebagai
 * cetakan arsip di layar cetak.
 */
export default function Detail() {
    const { surat, izin } =
        usePage<PropsBersama & DetailProps>().props;
    const [dialogBatal, setDialogBatal] = useState(false);
    const [alasan, setAlasan] = useState('');
    const [galatBatal, setGalatBatal] = useState<string | undefined>();
    const [memproses, setMemproses] = useState(false);
    const dibatalkan = surat.status === 'dibatalkan';

    function batalkan() {
        if (alasan.trim() === '') {
            setGalatBatal('Alasan pembatalan wajib diisi.');
            return;
        }
        setMemproses(true);
        setGalatBatal(undefined);
        router.post(
            `/admin/surat/${surat.id}/batal`,
            { alasan_batal: alasan },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDialogBatal(false);
                    setAlasan('');
                    toast.success(
                        `Surat nomor ${surat.nomor_lengkap ?? ''} berhasil dibatalkan.`,
                    );
                },
                onError: (galat) =>
                    setGalatBatal(
                        galat.alasan_batal ??
                            galat.surat ??
                            'Surat tidak dapat dibatalkan.',
                    ),
                onFinish: () => setMemproses(false),
            },
        );
    }

    const rincian: { label: string; nilai: string }[] = [
        { label: 'Nama warga', nilai: surat.nama_warga ?? '-' },
        {
            label: 'Sumber data warga',
            nilai: surat.sumber_manual
                ? 'Isian manual (belum tercatat sebagai penduduk)'
                : 'Data penduduk tercatat',
        },
        { label: 'Keperluan', nilai: surat.keperluan ?? '-' },
        { label: 'Tanggal terbit', nilai: surat.tanggal_label ?? '-' },
        { label: 'Operator penerbit', nilai: surat.penerbit_nama ?? '-' },
        {
            label: 'Penandatangan',
            nilai: [
                surat.penandatangan.keterangan,
                surat.penandatangan.jabatan,
                surat.penandatangan.nama,
            ]
                .filter(Boolean)
                .join(' · ') || '-',
        },
        ...surat.isian_tambahan.map((isian) => ({
            label: isian.label,
            nilai: isian.nilai === '' ? '-' : isian.nilai,
        })),
    ];

    return (
        <AdminLayout judul="Detail Surat">
            <Head
                title={`Detail ${surat.jenis_nama ?? 'Surat'} ${surat.nomor_lengkap ?? ''}`.trim()}
            />

            <Link
                href="/admin/surat"
                className={buttonVariants({ variant: 'outline', size: 'sm' })}
            >
                <ArrowLeftIcon aria-hidden="true" />
                Kembali ke Arsip Surat
            </Link>

            <div className="mt-3 flex flex-wrap items-start justify-between gap-4">
                <div className="min-w-0">
                    <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                        {surat.jenis_nama ?? 'Surat'}
                    </h1>
                    <p className="mt-2 leading-relaxed text-muted-foreground">
                        Nomor {surat.nomor_lengkap ?? '-'}
                        {surat.kode_klasifikasi
                            ? ` · kode klasifikasi ${surat.kode_klasifikasi}`
                            : ''}
                    </p>
                    <div className="mt-3 flex flex-wrap gap-1">
                        <Badge
                            variant={
                                surat.status === 'terbit'
                                    ? 'sukses'
                                    : 'destructive'
                            }
                        >
                            {surat.status === 'terbit'
                                ? 'Terbit'
                                : dibatalkan
                                  ? 'Dibatalkan'
                                  : 'Tidak dikenal'}
                        </Badge>
                        {surat.sumber_manual && (
                            <Badge variant="outline">Sumber manual</Badge>
                        )}
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    <Link
                        href={`/admin/surat/${surat.id}/cetak?dari=arsip`}
                        className={buttonVariants({ variant: 'outline' })}
                    >
                        <PrinterIcon aria-hidden="true" />
                        Cetak Ulang
                    </Link>
                    {izin.tambah && (
                        <Link href="/admin/surat/buat" className={buttonVariants()}>
                            Buat Surat
                        </Link>
                    )}
                    {izin.ubah && !dibatalkan && (
                        <Button
                            type="button"
                            variant="outline"
                            className="border-destructive text-destructive hover:bg-destructive/10 hover:text-destructive"
                            onClick={() => {
                                setGalatBatal(undefined);
                                setDialogBatal(true);
                            }}
                        >
                            Batalkan Surat
                        </Button>
                    )}
                </div>
            </div>


            {dibatalkan && (
                <p
                    role="alert"
                    className="mt-4 flex items-start gap-2 rounded-lg border border-destructive p-3 text-sm text-destructive"
                >
                    <TriangleAlertIcon
                        aria-hidden="true"
                        className="mt-0.5 size-4 shrink-0"
                    />
                    Surat ini sudah dibatalkan
                    {surat.dibatalkan_label
                        ? ` pada ${surat.dibatalkan_label}`
                        : ''}
                    {surat.alasan_batal
                        ? ` dengan alasan: ${surat.alasan_batal}.`
                        : '.'}{' '}
                    Nomornya tidak dipakai ulang dan QR verifikasi
                    menunjukkan status dibatalkan.
                </p>
            )}

            <section
                aria-label="Rincian arsip surat"
                className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-6"
            >
                <h2 className="text-lg font-bold">Rincian Arsip</h2>
                <dl className="mt-4 grid gap-x-6 gap-y-4 sm:grid-cols-2">
                    {rincian.map((baris, indeks) => (
                        <div
                            key={`${indeks}-${baris.label}`}
                            className="min-w-0"
                        >
                            <dt className="text-sm text-muted-foreground">
                                {baris.label}
                            </dt>
                            <dd className="mt-1 font-medium break-words">
                                {baris.nilai}
                            </dd>
                        </div>
                    ))}
                </dl>
            </section>

            <section aria-label="Isi surat saat terbit" className="mt-6">
                <h2 className="text-lg font-bold">Isi Surat Saat Terbit</h2>
                <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                    Tampilan di bawah adalah snapshot persis saat surat
                    diterbitkan. Perubahan data penduduk, redaksi jenis
                    surat, atau identitas desa sesudahnya tidak mengubah
                    arsip ini.
                </p>
                {/* Kertas selalu terang, sama seperti hasil cetak. */}
                <article
                    aria-label="Lembar surat arsip"
                    className="mt-4 w-full max-w-[210mm] overflow-hidden rounded-lg border border-border bg-white p-5 text-black sm:px-[18mm] sm:py-[15mm]"
                >
                    <KopSurat kop={surat.kop} />
                    <h3 className="mt-6 text-center text-base font-bold tracking-wide uppercase underline sm:text-lg">
                        {surat.jenis_nama}
                    </h3>
                    <p className="mt-1 text-center text-sm">
                        Nomor: {surat.nomor_lengkap}
                    </p>
                    {/* isi_html snapshot hasil RenderSurat server:
                        template dan nilai isian selalu di-escape di
                        sana saat surat diterbitkan. */}
                    <div
                        className="isi-surat mt-6 text-[11.5pt] leading-relaxed break-words"
                        dangerouslySetInnerHTML={{ __html: surat.isi_html }}
                    />
                    <div className="mt-8 flex justify-end">
                        <div className="w-fit max-w-full">
                            <p className="whitespace-nowrap">
                                {surat.kop.nama_desa ?? 'Desa'},{' '}
                                {surat.tanggal_label}
                            </p>
                            {surat.penandatangan.keterangan && (
                                <p>{surat.penandatangan.keterangan}</p>
                            )}
                            <p>{surat.penandatangan.jabatan}</p>
                            <div aria-hidden="true" className="h-20" />
                            <p className="font-bold underline">
                                {surat.penandatangan.nama}
                            </p>
                        </div>
                    </div>
                </article>
            </section>

            <Dialog
                open={dialogBatal}
                onOpenChange={(buka) => {
                    if (!buka && !memproses) {
                        setDialogBatal(false);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Batalkan surat nomor {surat.nomor_lengkap}?
                        </DialogTitle>
                        <DialogDescription>
                            Surat tetap tersimpan di arsip dengan status
                            dibatalkan, nomornya tidak dipakai ulang, dan QR
                            verifikasi akan menunjukkan status dibatalkan.
                            Tindakan ini tercatat di audit log dan tidak dapat
                            dibatalkan kembali.
                        </DialogDescription>
                    </DialogHeader>
                    <Kolom
                        id="alasan_batal"
                        label="Alasan pembatalan"
                        bantuan="Contoh: salah ketik nama warga, keperluan berubah, atau surat diterbitkan dua kali."
                        galat={galatBatal}
                    >
                        <textarea
                            id="alasan_batal"
                            rows={3}
                            maxLength={1000}
                            value={alasan}
                            aria-invalid={Boolean(galatBatal)}
                            onChange={(e) => setAlasan(e.target.value)}
                            className="w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                        />
                    </Kolom>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={memproses}
                            onClick={() => setDialogBatal(false)}
                        >
                            Kembali
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={memproses}
                            onClick={batalkan}
                        >
                            {memproses ? 'Memproses…' : 'Batalkan Surat'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
