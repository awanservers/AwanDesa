import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeftIcon, CircleHelpIcon, PrinterIcon } from 'lucide-react';
import { useState } from 'react';

import KopSurat, { type Kop } from '@/Components/KopSurat';
import { Button } from '@/components/ui/button';
import { formatRupiah } from '@/lib/tipe-data';
import { cn } from '@/lib/utils';
import type { PropsBersama } from '@/types';

interface BarisLaporan {
    id: number;
    kode: string;
    nama: string;
    kategori_label: string;
    pencatatan_label?: string | null;
    jumlah: number;
    satuan: string;
    kondisi_label: string;
    lokasi: string | null;
    penanggung_jawab: string | null;
    tahun_perolehan: number | null;
    sumber_perolehan: string | null;
    nilai_perolehan: number;
}

interface CetakProps {
    kop: Kop;
    aset: BarisLaporan[];
    total: { jumlah_aset: number; total_unit: number; total_nilai: number };
    saring: string[];
    tanggal_label: string;
    penandatangan: { nama: string | null; jabatan: string };
    [key: string]: unknown;
}

type Kertas = 'A4' | 'F4';

const KUNCI_KERTAS = 'awandesa.kertas-laporan';

/*
 * @page mengikuti pilihan kertas operator, mendatar (landscape)
 * agar tabel aset muat tanpa huruf terlalu kecil. F4 (folio)
 * ditulis ukuran eksplisit 330 x 210 mm karena tidak punya kata
 * kunci ukuran yang didukung semua browser. Margin kertas datang
 * dari @page; padding kertas di layar hanya menirunya.
 */
const GAYA_PAGE: Record<Kertas, string> = {
    A4: '@page { size: A4 landscape; margin: 12mm 14mm; }',
    F4: '@page { size: 330mm 210mm; margin: 12mm 14mm; }',
};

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
    'border border-neutral-400 bg-neutral-100 px-2 py-1.5 text-left font-semibold';

/*
 * Cetak laporan inventaris aset desa (pola cetak surat): kertas
 * selalu terang kop desa terlepas tema panel, toolbar dan
 * petunjuk hanya tampil di layar. Tabelnya aset aktif hasil
 * saring daftar (server yang memaksa status aktif dan menghitung
 * total), keterangan saring dicetak di bawah judul agar kertas
 * jujur soal cakupannya, dan ada ruang tanda tangan kepala desa.
 * Kepala tabel berulang di tiap halaman cetak (thead), baris
 * total hanya sekali di akhir tabel, baris tidak terpotong
 * antarhalaman.
 */
export default function Cetak() {
    const { kop, aset, total, saring, tanggal_label, penandatangan } =
        usePage<PropsBersama & CetakProps>().props;
    const [kertas, setKertas] = useState<Kertas>(kertasTersimpan);
    const [bantuan, setBantuan] = useState(false);

    function pilihKertas(pilihan: Kertas) {
        setKertas(pilihan);
        try {
            window.localStorage.setItem(KUNCI_KERTAS, pilihan);
        } catch {
            // Pilihan tetap berlaku untuk halaman ini.
        }
    }

    return (
        <div className="min-h-screen bg-background text-foreground print:min-h-0 print:bg-white">
            <Head title="Cetak inventaris" />
            {/* print-color-adjust: exact memaksa garis ganda kop
                dan latar kepala tabel tetap tercetak pada setelan
                Chrome bawaan tanpa background graphics. */}
            <style>{`${GAYA_PAGE[kertas]}
@media print {
    html, body { background: #ffffff !important; }
    article, article * {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
    thead { display: table-header-group; }
    /* tfoot bawaan browser dicetak berulang di kaki tiap
       halaman; baris total hanya boleh tampil sekali di akhir
       tabel, jadi saat cetak ia kelompok baris biasa. */
    tfoot { display: table-row-group; }
    tr { break-inside: avoid; }
}`}</style>

            {/* Bar alat ringkas lengket, pola yang sama dengan
                cetak daftar dan cetak surat: kembali, judul,
                kertas, cetak. Petunjuk orientasi dan header/footer
                cukup di ikon bantuan. */}
            <div className="sticky top-0 z-20 border-b border-border bg-background/95 backdrop-blur print:hidden">
                <div className="mx-auto flex w-full max-w-[297mm] flex-wrap items-center gap-2 px-4 py-2.5 sm:flex-nowrap sm:gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="shrink-0"
                        asChild
                    >
                        <Link
                            href="/admin/inventaris"
                            aria-label="Kembali ke daftar aset"
                        >
                            <ArrowLeftIcon aria-hidden="true" />
                            <span className="hidden sm:inline">Kembali</span>
                        </Link>
                    </Button>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-base font-bold tracking-tight">
                            Cetak inventaris
                        </h1>
                        <p className="truncate text-xs text-muted-foreground tabular-nums">
                            {`${total.jumlah_aset} aset aktif · ${total.total_unit} unit · ${formatRupiah(total.total_nilai)}${saring.length > 0 ? ` · ${saring.join(' · ')}` : ' · semua aset aktif'}`}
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
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="shrink-0"
                        aria-label="Bantuan cetak"
                        aria-expanded={bantuan}
                        title="Bantuan cetak"
                        onClick={() => setBantuan((b) => !b)}
                    >
                        <CircleHelpIcon aria-hidden="true" />
                    </Button>
                </div>

                {bantuan && (
                    <div className="mx-auto w-full max-w-[297mm] px-4 pb-3">
                        <p className="rounded-lg border border-border bg-card p-3 text-sm leading-relaxed">
                            Pada dialog cetak, pilih kertas {kertas} dan
                            orientasi mendatar (landscape), lalu matikan
                            &ldquo;Header dan footer&rdquo;. Simpan PDF
                            memakai dialog yang sama. Petunjuk ini tidak
                            ikut tercetak.
                        </p>
                    </div>
                )}
            </div>

            <main className="px-4 pt-4 pb-10 print:p-0">
                {/* Kertas selalu terang, seperti hasil cetak. */}
                <article
                    aria-label="Lembar laporan inventaris aset desa"
                    className="mx-auto w-full max-w-[297mm] overflow-x-auto bg-white p-5 text-black shadow-sm sm:px-[14mm] sm:py-[12mm] print:max-w-none print:overflow-visible print:p-0 print:shadow-none"
                >
                    <KopSurat kop={kop} />
                    <h2 className="mt-6 text-center text-base font-bold tracking-wide uppercase underline sm:text-lg print:mt-4">
                        Laporan Inventaris Aset Desa
                    </h2>
                    <p className="mt-1 text-center text-sm">
                        {`${saring.length > 0 ? `Aset aktif hasil saring: ${saring.join(' · ')}` : 'Semua aset aktif'} · ${tanggal_label}`}
                    </p>

                    <table className="mt-5 w-full border-collapse text-[10pt] leading-snug print:mt-4">
                        <thead>
                            <tr>
                                <th scope="col" className={cn(KELAS_KEPALA, 'text-center')}>
                                    No
                                </th>
                                <th scope="col" className={KELAS_KEPALA}>
                                    Kode
                                </th>
                                <th scope="col" className={KELAS_KEPALA}>
                                    Nama Aset
                                </th>
                                <th scope="col" className={KELAS_KEPALA}>
                                    Kategori
                                </th>
                                <th scope="col" className={cn(KELAS_KEPALA, 'text-center')}>
                                    Jumlah
                                </th>
                                <th scope="col" className={KELAS_KEPALA}>
                                    Kondisi
                                </th>
                                <th scope="col" className={KELAS_KEPALA}>
                                    Lokasi
                                </th>
                                <th scope="col" className={KELAS_KEPALA}>
                                    Penanggung Jawab
                                </th>
                                <th scope="col" className={cn(KELAS_KEPALA, 'text-center')}>
                                    Tahun
                                </th>
                                <th scope="col" className={KELAS_KEPALA}>
                                    Sumber
                                </th>
                                <th scope="col" className={cn(KELAS_KEPALA, 'text-right')}>
                                    Nilai Perolehan
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {aset.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={11}
                                        className={cn(KELAS_SEL, 'py-6 text-center')}
                                    >
                                        Tidak ada aset aktif yang cocok
                                        dengan saring ini.
                                    </td>
                                </tr>
                            ) : (
                                aset.map((baris, indeks) => (
                                    <tr key={baris.id}>
                                        <td className={cn(KELAS_SEL, 'text-center whitespace-nowrap tabular-nums')}>
                                            {indeks + 1}
                                        </td>
                                        <td className={cn(KELAS_SEL, 'whitespace-nowrap tabular-nums')}>
                                            {baris.kode}
                                        </td>
                                        <td className={cn(KELAS_SEL, 'font-medium')}>
                                            {baris.nama}
                                        </td>
                                        <td className={KELAS_SEL}>
                                            {baris.kategori_label}
                                            {baris.pencatatan_label && (
                                                <span className="block text-[9pt] text-neutral-600">
                                                    {baris.pencatatan_label}
                                                </span>
                                            )}
                                        </td>
                                        <td className={cn(KELAS_SEL, 'text-center whitespace-nowrap tabular-nums')}>
                                            {`${baris.jumlah} ${baris.satuan}`}
                                        </td>
                                        <td className={KELAS_SEL}>
                                            {baris.kondisi_label}
                                        </td>
                                        <td className={KELAS_SEL}>
                                            {baris.lokasi ?? '-'}
                                        </td>
                                        <td className={KELAS_SEL}>
                                            {baris.penanggung_jawab ?? '-'}
                                        </td>
                                        <td className={cn(KELAS_SEL, 'text-center whitespace-nowrap tabular-nums')}>
                                            {baris.tahun_perolehan ?? '-'}
                                        </td>
                                        <td className={KELAS_SEL}>
                                            {baris.sumber_perolehan ?? '-'}
                                        </td>
                                        <td className={cn(KELAS_SEL, 'text-right whitespace-nowrap tabular-nums')}>
                                            {formatRupiah(
                                                baris.nilai_perolehan,
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                        <tfoot>
                            <tr className="font-bold">
                                <td
                                    colSpan={10}
                                    className={cn(KELAS_SEL, 'bg-neutral-100 text-right')}
                                >
                                    {`Total ${total.jumlah_aset} aset aktif (${total.total_unit} unit)`}
                                </td>
                                <td
                                    className={cn(
                                        KELAS_SEL,
                                        'bg-neutral-100 text-right whitespace-nowrap tabular-nums',
                                    )}
                                >
                                    {formatRupiah(total.total_nilai)}
                                </td>
                            </tr>
                        </tfoot>
                    </table>

                    <div className="mt-8 flex justify-end break-inside-avoid print:mt-6">
                        <div className="w-fit max-w-full text-[11pt]">
                            <p className="whitespace-nowrap">
                                {`${kop.nama_desa ?? 'Desa'}, ${tanggal_label}`}
                            </p>
                            <p>{penandatangan.jabatan}</p>
                            <div aria-hidden="true" className="h-20 print:h-16" />
                            <p className="font-bold underline">
                                {penandatangan.nama ?? '…………………………'}
                            </p>
                        </div>
                    </div>
                </article>
            </main>
        </div>
    );
}
