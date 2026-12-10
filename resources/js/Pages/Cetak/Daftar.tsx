import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, PrinterIcon } from 'lucide-react';
import { useState } from 'react';

import KopSurat, { type Kop } from '@/Components/KopSurat';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { PropsBersama } from '@/types';

interface Kolom {
    kunci: string;
    label: string;
    rata?: 'kiri' | 'tengah' | 'kanan';
}

interface CetakDaftarProps {
    kop: Kop;
    judul: string;
    kembali_href: string;
    kembali_label: string;
    orientasi: 'tegak' | 'mendatar';
    saring: string[];
    kolom: Kolom[];
    baris: Record<string, string | number | null>[];
    keterangan_jumlah: string;
    tanggal_label: string;
    penandatangan: { nama: string | null; jabatan: string };
    [key: string]: unknown;
}

type Kertas = 'A4' | 'F4';

const KUNCI_KERTAS = 'awandesa.kertas-daftar';

function kertasTersimpan(): Kertas {
    try {
        return window.localStorage.getItem(KUNCI_KERTAS) === 'F4'
            ? 'F4'
            : 'A4';
    } catch {
        return 'A4';
    }
}

const KELAS_SEL = 'border border-neutral-400 px-2 py-1.5 align-top';
const KELAS_KEPALA =
    'border border-neutral-400 bg-neutral-100 px-2 py-1.5 font-semibold';

function kelasRata(rata?: Kolom['rata']): string {
    return rata === 'tengah'
        ? 'text-center'
        : rata === 'kanan'
          ? 'text-right'
          : 'text-left';
}

/*
 * Cetak daftar bersama (Penduduk, Keluarga, Perangkat Desa,
 * Pengaduan): bar alat ringkas lengket, kertas selalu terang
 * berkop desa terlepas tema panel, pilihan A4/F4. Tabelnya hasil
 * filter daftar yang sama (server yang menyiapkan barisnya tanpa
 * nomor identitas utuh), keterangan saring dicetak di bawah
 * judul agar kertas jujur soal cakupannya. Kepala tabel berulang
 * di tiap halaman cetak, baris tidak terpotong antarhalaman.
 */
export default function Daftar() {
    const props = usePage<PropsBersama & CetakDaftarProps>().props;
    const [kertas, setKertas] = useState<Kertas>(kertasTersimpan);
    const mendatar = props.orientasi === 'mendatar';

    function pilihKertas(pilihan: Kertas) {
        setKertas(pilihan);
        try {
            window.localStorage.setItem(KUNCI_KERTAS, pilihan);
        } catch {
            // Pilihan tetap berlaku untuk halaman ini.
        }
    }

    const gayaPage =
        kertas === 'A4'
            ? `@page { size: A4 ${mendatar ? 'landscape' : 'portrait'}; margin: 12mm 14mm; }`
            : mendatar
              ? '@page { size: 330mm 210mm; margin: 12mm 14mm; }'
              : '@page { size: 210mm 330mm; margin: 12mm 14mm; }';

    return (
        <div className="min-h-screen bg-background text-foreground print:min-h-0 print:bg-white">
            <Head title={`Cetak ${props.judul}`} />
            <style>{`${gayaPage}
@media print {
    html, body { background: #ffffff !important; }
    article, article * {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    thead { display: table-header-group; }
    tr { break-inside: avoid; }
}`}</style>

            <div className="sticky top-0 z-20 border-b border-border bg-background/95 backdrop-blur print:hidden">
                <div
                    className={cn(
                        'mx-auto flex w-full flex-wrap items-center gap-2 px-4 py-2.5 sm:flex-nowrap sm:gap-3',
                        mendatar ? 'max-w-[297mm]' : 'max-w-[210mm]',
                    )}
                >
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="shrink-0"
                        asChild
                    >
                        <Link
                            href={props.kembali_href}
                            aria-label={props.kembali_label}
                        >
                            <ArrowLeftIcon aria-hidden="true" />
                            <span className="hidden sm:inline">Kembali</span>
                        </Link>
                    </Button>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-base font-bold tracking-tight">
                            Cetak {props.judul.toLowerCase()}
                        </h1>
                        <p className="truncate text-xs text-muted-foreground tabular-nums">
                            {props.keterangan_jumlah}
                            {props.saring.length > 0
                                ? ` · ${props.saring.join(' · ')}`
                                : ''}
                        </p>
                    </div>
                    <div
                        role="radiogroup"
                        aria-label="Ukuran kertas"
                        className="flex shrink-0 overflow-hidden rounded-lg border border-border"
                    >
                        {(['A4', 'F4'] as Kertas[]).map((pilihan) => (
                            <button
                                key={pilihan}
                                type="button"
                                role="radio"
                                aria-checked={kertas === pilihan}
                                onClick={() => pilihKertas(pilihan)}
                                className={cn(
                                    'min-h-9 px-3.5 text-sm font-semibold whitespace-nowrap transition-colors focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none',
                                    kertas === pilihan
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-card hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                                {pilihan}
                            </button>
                        ))}
                    </div>
                    <Button
                        type="button"
                        size="sm"
                        className="shrink-0 whitespace-nowrap"
                        onClick={() => window.print()}
                    >
                        <PrinterIcon aria-hidden="true" />
                        <span className="sm:hidden">Cetak</span>
                        <span className="hidden sm:inline">
                            Cetak / Simpan PDF
                        </span>
                    </Button>
                </div>
            </div>

            <main className="px-4 pt-4 pb-10 print:p-0">
                {/* Kertas selalu terang, seperti hasil cetak. */}
                <article
                    aria-label={`Lembar ${props.judul.toLowerCase()}`}
                    className={cn(
                        'mx-auto w-full overflow-x-auto bg-white p-5 text-black shadow-sm sm:px-[14mm] sm:py-[12mm] print:max-w-none print:overflow-visible print:p-0 print:shadow-none',
                        mendatar ? 'max-w-[297mm]' : 'max-w-[210mm]',
                    )}
                >
                    <KopSurat kop={props.kop} />
                    <h2 className="mt-6 text-center text-base font-bold tracking-wide uppercase underline sm:text-lg print:mt-4">
                        {props.judul}
                    </h2>
                    <p className="mt-1 text-center text-sm">
                        {`${props.saring.length > 0 ? `Hasil saring: ${props.saring.join(' · ')}` : 'Semua data'} · ${props.tanggal_label}`}
                    </p>

                    <table className="mt-5 w-full border-collapse text-[10pt] leading-snug print:mt-4">
                        <thead>
                            <tr>
                                <th
                                    scope="col"
                                    className={cn(
                                        KELAS_KEPALA,
                                        'text-center',
                                    )}
                                >
                                    No
                                </th>
                                {props.kolom.map((kolom) => (
                                    <th
                                        key={kolom.kunci}
                                        scope="col"
                                        className={cn(
                                            KELAS_KEPALA,
                                            kelasRata(kolom.rata),
                                        )}
                                    >
                                        {kolom.label}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {props.baris.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={props.kolom.length + 1}
                                        className={cn(
                                            KELAS_SEL,
                                            'py-6 text-center',
                                        )}
                                    >
                                        Tidak ada data yang cocok dengan
                                        saring ini.
                                    </td>
                                </tr>
                            ) : (
                                props.baris.map((baris, indeks) => (
                                    <tr key={indeks}>
                                        <td
                                            className={cn(
                                                KELAS_SEL,
                                                'text-center whitespace-nowrap tabular-nums',
                                            )}
                                        >
                                            {indeks + 1}
                                        </td>
                                        {props.kolom.map((kolom) => (
                                            <td
                                                key={kolom.kunci}
                                                className={cn(
                                                    KELAS_SEL,
                                                    kelasRata(kolom.rata),
                                                    kolom.rata === 'tengah' &&
                                                        'tabular-nums',
                                                )}
                                            >
                                                {baris[kolom.kunci] ?? '-'}
                                            </td>
                                        ))}
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>

                    <p className="mt-3 text-sm">
                        Jumlah: {props.keterangan_jumlah}.
                    </p>

                    <div className="mt-8 flex justify-end break-inside-avoid print:mt-6">
                        <div className="w-fit max-w-full text-[11pt]">
                            <p className="whitespace-nowrap">
                                {`${props.kop.nama_desa ?? 'Desa'}, ${props.tanggal_label}`}
                            </p>
                            <p>{props.penandatangan.jabatan}</p>
                            <div
                                aria-hidden="true"
                                className="h-20 print:h-16"
                            />
                            <p className="font-bold underline">
                                {props.penandatangan.nama ??
                                    '…………………………'}
                            </p>
                        </div>
                    </div>
                </article>
            </main>
        </div>
    );
}
