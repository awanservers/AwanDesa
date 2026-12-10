import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeftIcon,
    CircleHelpIcon,
    FilePlus2Icon,
    PrinterIcon,
    TriangleAlertIcon,
} from 'lucide-react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';

import KopSurat, { type Kop } from '@/Components/KopSurat';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';

interface Props {
    kop: Kop;
    jenis_nama: string | null;
    nomor_lengkap: string | null;
    tanggal_label: string | null;
    isi_html: string;
    nama_warga: string | null;
    sumber_manual: boolean;
    penandatangan: {
        nama: string | null;
        jabatan: string | null;
        keterangan: string | null;
    };
    kode_verifikasi: string;
    url_verifikasi: string;
    status: string;
    alasan_batal: string | null;
    dari_arsip: boolean;
    boleh_buat: boolean;
}

type Kertas = 'A4' | 'F4';

const KUNCI_KERTAS = 'awandesa.kertas-surat';

/*
 * @page mengikuti pilihan kertas operator. F4 (folio) tidak punya
 * kata kunci ukuran yang didukung semua browser, jadi ditulis
 * sebagai ukuran eksplisit 210 x 330 mm. Margin kertas datang dari
 * @page; padding kertas di layar hanya menirunya.
 */
const GAYA_PAGE: Record<Kertas, string> = {
    A4: '@page { size: A4 portrait; margin: 15mm 18mm; }',
    F4: '@page { size: 210mm 330mm; margin: 15mm 18mm; }',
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

/*
 * Halaman cetak surat dari snapshot beku (server yang menjamin
 * isinya persis saat terbit). Kertas selalu terang terlepas tema
 * panel; toolbar dan petunjuk hanya tampil di layar. QR dibuat
 * lokal di browser dari URL verifikasi, tanpa layanan luar, dan
 * tidak memuat NIK. Surat dibatalkan dicetak dengan tanda
 * DIBATALKAN jelas di kertas (watermark melintang + stempel di
 * bawah nomor beserta alasan), bukan hanya banner layar, agar
 * cetakan ulangnya tidak beredar sebagai surat sah. Cetak ulang
 * dari arsip ditandai sebagai cetakan arsip di layar saja.
 *
 * Pas satu halaman: area cetak A4 sesudah margin @page hanya
 * 267 mm, sedangkan jarak layar (leading 1,625, mt besar, ruang
 * tanda tangan h-20, footer mt-10) membuat surat baku 270 mm
 * sehingga footer QR terdorong ke halaman 2. Karena itu jarak
 * cetak dirapatkan lewat varian print: (leading 1,5, margin
 * antarblok lebih kecil, ruang tanda tangan h-16, QR 20 mm)
 * tanpa mengecilkan huruf isi 11,5pt. Pembungkus min-h-screen
 * juga dimatikan saat cetak (100vh setinggi kertas bisa
 * menambah halaman kosong). Surat berredaksi sangat panjang
 * tetap boleh mengalir ke halaman 2 secara wajar.
 */
export default function Cetak(props: Props) {
    const [kertas, setKertas] = useState<Kertas>(kertasTersimpan);
    const [qrUrl, setQrUrl] = useState<string | null>(null);
    const [qrGagal, setQrGagal] = useState(false);
    const [bantuan, setBantuan] = useState(false);
    const dibatalkan = props.status === 'dibatalkan';

    useEffect(() => {
        let aktif = true;
        QRCode.toDataURL(props.url_verifikasi, {
            errorCorrectionLevel: 'M',
            margin: 1,
            width: 352,
            color: { dark: '#000000', light: '#ffffff' },
        })
            .then((url) => {
                if (aktif) {
                    setQrUrl(url);
                }
            })
            .catch(() => {
                if (aktif) {
                    setQrGagal(true);
                }
            });

        return () => {
            aktif = false;
        };
    }, [props.url_verifikasi]);

    function pilihKertas(pilihan: Kertas) {
        setKertas(pilihan);
        try {
            window.localStorage.setItem(KUNCI_KERTAS, pilihan);
        } catch {
            // Pilihan tetap berlaku untuk halaman ini.
        }
    }

    function kembali() {
        if (window.history.length > 1) {
            window.history.back();
        } else {
            router.visit('/admin');
        }
    }

    return (
        <div className="min-h-screen bg-background text-foreground print:min-h-0 print:bg-white">
            <Head
                title={`Cetak ${props.jenis_nama ?? 'Surat'} ${props.nomor_lengkap ?? ''}`.trim()}
            />
            {/* print-color-adjust: exact memaksa garis ganda kop
                (div bg-black) dan latar kertas tetap tercetak pada
                setelan Chrome bawaan tanpa background graphics. */}
            <style>{`${GAYA_PAGE[kertas]}
@media print {
    html, body { background: #ffffff !important; }
    article, article * {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}`}</style>

            {/* Bar alat ringkas di atas lembar: kembali, judul
                singkat, kertas, cetak. Petunjuk dialog dan penanda
                arsip/manual cukup di ikon bantuan, tidak memenuhi
                layar. */}
            <div className="sticky top-0 z-20 border-b border-border bg-background/95 backdrop-blur print:hidden">
                <div className="mx-auto flex w-full max-w-[210mm] flex-wrap items-center gap-2 px-4 py-2.5 sm:flex-nowrap sm:gap-3">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        className="shrink-0"
                        aria-label="Kembali"
                        onClick={kembali}
                    >
                        <ArrowLeftIcon aria-hidden="true" />
                        <span className="hidden lg:inline">Kembali</span>
                    </Button>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-base font-bold tracking-tight">
                            {props.jenis_nama ?? 'Surat'}
                        </h1>
                        <p className="truncate text-xs text-muted-foreground">
                            {props.nomor_lengkap
                                ? `Nomor ${props.nomor_lengkap}`
                                : ''}
                            {props.nama_warga ? ` · ${props.nama_warga}` : ''}
                        </p>
                    </div>
                    {props.dari_arsip && (
                        <Badge variant="outline" className="hidden shrink-0 xl:inline-flex">Cetakan arsip</Badge>
                    )}
                    {dibatalkan && (
                        <Badge variant="destructive" className="shrink-0">Dibatalkan</Badge>
                    )}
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
                                    'min-h-9 px-3.5 text-sm font-semibold transition-colors focus-visible:ring-[3px] focus-visible:ring-ring focus-visible:outline-none',
                                    kertas === pilihan
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-card hover:bg-accent hover:text-accent-foreground',
                                )}
                            >
                                {pilihan}
                            </button>
                        ))}
                    </div>
                    {/* Nonaktif sampai QR selesai dibuat (atau
                        gagal, yang keterangannya tampil di kertas)
                        agar surat tidak tercetak tanpa QR diam-diam. */}
                    <Button
                        type="button"
                        size="sm"
                        className="shrink-0 whitespace-nowrap"
                        disabled={qrUrl === null && !qrGagal}
                        onClick={() => window.print()}
                    >
                        <PrinterIcon aria-hidden="true" />
                        {qrUrl === null && !qrGagal ? (
                            'Menyiapkan QR...'
                        ) : (
                            <>
                                <span className="lg:hidden">Cetak</span>
                                <span className="hidden lg:inline">
                                    Cetak / Simpan PDF
                                </span>
                            </>
                        )}
                    </Button>
                    {props.boleh_buat && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            className="shrink-0"
                            asChild
                        >
                            <Link
                                href="/admin/surat/buat"
                                aria-label="Buat surat lain"
                                title="Buat surat lain"
                            >
                                <FilePlus2Icon aria-hidden="true" />
                            </Link>
                        </Button>
                    )}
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
                    <div className="mx-auto w-full max-w-[210mm] px-4 pb-3">
                        <p className="rounded-lg border border-border bg-card p-3 text-sm leading-relaxed">
                            Pada dialog cetak, pilih kertas {kertas} dan
                            matikan &ldquo;Header dan footer&rdquo;.
                            Simpan PDF memakai dialog yang sama.
                            {props.dari_arsip &&
                                ' Ini cetakan ulang dari arsip, isinya persis saat surat diterbitkan.'}
                            {props.sumber_manual &&
                                ' Data warga surat ini diisi manual.'}{' '}
                            Petunjuk ini tidak ikut tercetak.
                        </p>
                    </div>
                )}
            </div>

            <div className="mx-auto w-full max-w-[210mm] px-4 print:hidden">
                {dibatalkan && (
                    <p
                        role="alert"
                        className="mt-3 flex items-start gap-2 rounded-lg border border-destructive p-3 text-sm text-destructive"
                    >
                        <TriangleAlertIcon
                            aria-hidden="true"
                            className="mt-0.5 size-4 shrink-0"
                        />
                        Surat ini sudah dibatalkan
                        {props.alasan_batal
                            ? `: ${props.alasan_batal}.`
                            : '.'}{' '}
                        Cetakannya bertanda DIBATALKAN di kertas.
                    </p>
                )}
            </div>

            <main className="px-4 pt-4 pb-10 print:p-0">
                {/* Kertas selalu terang, seperti hasil cetak. */}
                <article
                    aria-label="Lembar surat"
                    className={cn(
                        'relative mx-auto w-full max-w-[210mm] overflow-hidden bg-white p-5 text-black shadow-sm sm:px-[18mm] sm:py-[15mm] print:max-w-none print:p-0 print:shadow-none',
                        kertas === 'A4'
                            ? 'sm:min-h-[297mm]'
                            : 'sm:min-h-[330mm]',
                        'print:min-h-0',
                    )}
                >
                    {dibatalkan && (
                        <div
                            aria-hidden="true"
                            className="pointer-events-none absolute inset-0 z-10 flex items-center justify-center select-none"
                        >
                            <span className="-rotate-30 text-6xl font-black tracking-widest text-red-600/15 uppercase sm:text-7xl">
                                Dibatalkan
                            </span>
                        </div>
                    )}
                    <KopSurat kop={props.kop} />
                    <h2 className="mt-6 text-center text-base font-bold tracking-wide uppercase underline sm:text-lg print:mt-4">
                        {props.jenis_nama}
                    </h2>
                    <p className="mt-1 text-center text-sm">
                        Nomor: {props.nomor_lengkap}
                    </p>
                    {dibatalkan && (
                        <div className="mt-4 flex justify-center">
                            <p className="rounded border-[3px] border-red-700 px-4 py-1 text-center text-lg font-black tracking-widest text-red-700 uppercase">
                                Dibatalkan
                                {props.alasan_batal && (
                                    <span className="block text-[9pt] font-semibold tracking-normal normal-case">
                                        Alasan: {props.alasan_batal}
                                    </span>
                                )}
                            </p>
                        </div>
                    )}
                    {/* isi_html snapshot hasil RenderSurat server:
                        template dan nilai isian selalu di-escape di
                        sana saat surat diterbitkan. */}
                    <div
                        className="isi-surat mt-6 text-[11.5pt] leading-relaxed break-words print:mt-4 print:leading-normal"
                        dangerouslySetInnerHTML={{ __html: props.isi_html }}
                    />
                    <div className="mt-8 flex justify-end break-inside-avoid print:mt-6">
                        {/* Lebar mengikuti baris tempat-tanggal agar
                            tidak patah dua baris. */}
                        <div className="w-fit max-w-full">
                            <p className="whitespace-nowrap">
                                {props.kop.nama_desa ?? 'Desa'},{' '}
                                {props.tanggal_label}
                            </p>
                            {props.penandatangan.keterangan && (
                                <p>{props.penandatangan.keterangan}</p>
                            )}
                            <p>{props.penandatangan.jabatan}</p>
                            <div aria-hidden="true" className="h-20 print:h-16" />
                            <p className="font-bold underline">
                                {props.penandatangan.nama}
                            </p>
                        </div>
                    </div>

                    <footer className="mt-10 flex items-end gap-3 break-inside-avoid print:mt-6">
                        {qrUrl && (
                            <img
                                src={qrUrl}
                                alt={`QR verifikasi surat nomor ${props.nomor_lengkap ?? ''}`.trim()}
                                width={88}
                                height={88}
                                className="size-[22mm] shrink-0 print:size-[20mm]"
                            />
                        )}
                        <div className="min-w-0 text-[9pt] leading-snug">
                            <p>
                                Verifikasi keaslian surat ini dengan
                                memindai QR atau membuka alamat berikut:
                            </p>
                            <p className="font-mono break-all">
                                {props.url_verifikasi}
                            </p>
                            <p>
                                Kode verifikasi:{' '}
                                <span className="font-mono break-all">
                                    {props.kode_verifikasi}
                                </span>
                            </p>
                            {qrGagal && (
                                <p>
                                    QR tidak dapat dibuat di perangkat ini;
                                    gunakan alamat dan kode di atas.
                                </p>
                            )}
                        </div>
                    </footer>
                </article>
            </main>
        </div>
    );
}
