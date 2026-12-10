import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, PrinterIcon } from 'lucide-react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';

import { Button, buttonVariants } from '@/components/ui/button';
import type { PropsBersama } from '@/types';

interface LabelAset {
    id: number;
    kode: string;
    nama: string;
    kategori_label: string;
    pencatatan_label?: string | null;
    jumlah: number;
    satuan: string;
    url_detail: string;
}

interface LabelProps {
    nama_desa: string;
    aset: LabelAset[];
    [key: string]: unknown;
}

/*
 * Label QR inventaris untuk ditempel ke barang: QR membuka detail
 * aset di panel (login dan izin inventaris.lihat wajib, nilai aset
 * tidak ada di label maupun QR). Barang massal satu label kelompok
 * dengan jumlahnya. Cetak satu lembar banyak label sekaligus.
 */
export default function Label() {
    const { nama_desa, aset } = usePage<PropsBersama & LabelProps>().props;
    const [qr, setQr] = useState<Record<number, string>>({});

    useEffect(() => {
        let hidup = true;
        Promise.all(
            aset.map(async (a) => [
                a.id,
                await QRCode.toDataURL(a.url_detail, {
                    width: 240,
                    margin: 1,
                }),
            ]),
        ).then((pasangan) => {
            if (hidup) setQr(Object.fromEntries(pasangan));
        });
        return () => {
            hidup = false;
        };
    }, [aset]);

    return (
        <div className="min-h-screen bg-neutral-100 text-neutral-900 print:bg-white">
            <Head title="Label QR Inventaris" />
            <style>{'@page { size: A4; margin: 10mm; }'}</style>
            <div className="mx-auto max-w-5xl px-4 py-6 print:p-0">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 print:hidden">
                    <Link
                        href="/admin/inventaris"
                        className={buttonVariants({
                            variant: 'ghost',
                            size: 'sm',
                        })}
                    >
                        <ArrowLeftIcon className="size-4" aria-hidden="true" />
                        Kembali ke daftar aset
                    </Link>
                    <Button onClick={() => window.print()}>
                        <PrinterIcon className="size-4" aria-hidden="true" />
                        Cetak Label
                    </Button>
                </div>
                <p className="mb-4 text-sm text-neutral-600 print:hidden">
                    {`${aset.length} label. `}
                    Tempel ke barang; memindai QR membuka detail aset di
                    panel dan tetap wajib login berizin. Barang massal satu
                    label kelompok.
                </p>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 print:grid-cols-3">
                    {aset.map((a) => (
                        <div
                            key={a.id}
                            className="flex break-inside-avoid items-center gap-3 rounded-md border border-neutral-400 bg-white p-3"
                        >
                            {qr[a.id] ? (
                                <img
                                    src={qr[a.id]}
                                    alt={`QR ${a.kode}`}
                                    className="size-20 shrink-0"
                                />
                            ) : (
                                <div className="size-20 shrink-0 bg-neutral-100" />
                            )}
                            <div className="min-w-0">
                                <p className="text-xs text-neutral-600">
                                    {nama_desa}
                                </p>
                                <p className="font-mono text-sm font-bold break-all">
                                    {a.kode}
                                </p>
                                <p className="text-sm leading-snug break-words">
                                    {a.nama}
                                </p>
                                <p className="text-xs text-neutral-600">
                                    {`${a.kategori_label}${a.pencatatan_label ? ` · ${a.pencatatan_label}` : ''}${a.jumlah > 1 ? ` · ${a.jumlah} ${a.satuan} (kelompok)` : ''}`}
                                </p>
                            </div>
                        </div>
                    ))}
                </div>
                {aset.length === 0 && (
                    <p className="text-sm text-neutral-600">
                        Tidak ada aset aktif yang cocok dengan saringan.
                    </p>
                )}
            </div>
        </div>
    );
}
