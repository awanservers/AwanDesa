import { CalendarIcon } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

/** ISO yyyy-mm-dd dari server menjadi teks dd/mm/yyyy untuk ditampilkan. */
function isoKeTeks(iso: string): string {
    const cocok = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
    if (!cocok) {
        return iso;
    }
    return `${cocok[3]}/${cocok[2]}/${cocok[1]}`;
}

function isoDariBagian(
    tahun: number,
    bulan: number,
    hari: number,
): string | null {
    const tanggal = new Date(Date.UTC(tahun, bulan - 1, hari));
    if (
        tanggal.getUTCFullYear() !== tahun ||
        tanggal.getUTCMonth() !== bulan - 1 ||
        tanggal.getUTCDate() !== hari
    ) {
        return null;
    }
    const pad = (nilai: number) => String(nilai).padStart(2, '0');
    return `${tahun}-${pad(bulan)}-${pad(hari)}`;
}

/**
 * Teks tanggal menjadi ISO; null bila tidak sah. Menerima dd/mm/yyyy dan
 * dd-mm-yyyy (hari/bulan boleh satu digit, mis. 3/7/1990) serta urutan
 * ISO yyyy-mm-dd hasil tempelan dari tempat lain.
 */
export function teksTanggalKeIso(teks: string): string | null {
    const bersih = teks.trim();
    const iso = /^(\d{4})[/-](\d{1,2})[/-](\d{1,2})$/.exec(bersih);
    if (iso) {
        return isoDariBagian(Number(iso[1]), Number(iso[2]), Number(iso[3]));
    }
    const cocok = /^(\d{1,2})[/-](\d{1,2})[/-](\d{4})$/.exec(bersih);
    if (!cocok) {
        return null;
    }
    return isoDariBagian(Number(cocok[3]), Number(cocok[2]), Number(cocok[1]));
}

/** Benar bila nilai persis ISO yyyy-mm-dd dan tanggalnya ada di kalender. */
export function apakahTanggalIsoSah(nilai: string): boolean {
    const cocok = /^(\d{4})-(\d{2})-(\d{2})$/.exec(nilai);
    return (
        cocok !== null &&
        isoDariBagian(Number(cocok[1]), Number(cocok[2]), Number(cocok[3])) ===
            nilai
    );
}

/** Sisipkan garis miring otomatis: 31122026 -> 31/12/2026. */
function beriGarisMiring(digit: string): string {
    const terbatas = digit.slice(0, 8);
    if (terbatas.length <= 2) {
        return terbatas;
    }
    if (terbatas.length <= 4) {
        return `${terbatas.slice(0, 2)}/${terbatas.slice(2)}`;
    }
    return `${terbatas.slice(0, 2)}/${terbatas.slice(2, 4)}/${terbatas.slice(4)}`;
}

/**
 * Benar bila teks baru hanya hasil menghapus karakter dari teks
 * sebelumnya (backspace/delete/hapus seleksi): lebih pendek dan
 * semua karakternya masih ada berurutan di teks sebelumnya.
 * Tempelan yang mengganti isi bukan penghapusan, kecuali isinya
 * kebetulan memang sisa teks lama — dan itu pun aman dikembalikan
 * apa adanya.
 */
function apakahPenghapusan(baru: string, sebelumnya: string): boolean {
    if (baru.length >= sebelumnya.length) {
        return false;
    }
    let indeks = 0;
    for (const karakter of sebelumnya) {
        if (karakter === baru[indeks]) {
            indeks += 1;
        }
    }
    return indeks === baru.length;
}

/**
 * Rapikan ketikan/tempelan menjadi teks tampilan. Tempelan ISO lengkap
 * yang sah (1990-07-03) langsung ditampilkan sebagai 03/07/1990.
 * Ketikan berpemisah eksplisit dihormati apa adanya: 3/7/1990 tetap
 * 3/7/1990, dan teks yang segmennya kebanyakan/kepanjangan (mis.
 * 31//12/2026) dibiarkan tampil tidak sah untuk ditolak validasi —
 * tidak pernah dipotong diam-diam, karena pemotongan itu mengubah
 * tanggal tanpa terlihat (menghapus pemisah 3/7/1990 pernah menjadi
 * 37/19). Penghapusan selalu dikembalikan apa adanya persis seperti
 * hasil hapusnya, sebelum aturan lain sempat menafsirkannya ulang.
 * Masking garis miring otomatis hanya untuk digit murni; mode itu
 * dilacak (`digitMurni`) karena garis miring hasil masking sendiri
 * tidak boleh membuat digit berikutnya mentok di batas segmen —
 * mengetik 31122026 harus terus menjadi 31/12/2026. Begitu pengguna
 * mengetik pemisahnya sendiri, mode digit murni berakhir.
 */
export function rapikanKetikanTanggal(
    mentah: string,
    teksSebelumnya: string,
    digitMurniSebelumnya: boolean,
): { teks: string; digitMurni: boolean } {
    const bersih = mentah.replace(/[^\d/-]/g, '');
    if (apakahPenghapusan(bersih, teksSebelumnya)) {
        return {
            teks: bersih,
            digitMurni: digitMurniSebelumnya && bersih.length > 0,
        };
    }
    if (/^\d{4}[/-]\d{1,2}[/-]\d{1,2}$/.test(bersih)) {
        const iso = teksTanggalKeIso(bersih);
        return {
            teks: iso !== null ? isoKeTeks(iso) : bersih,
            digitMurni: false,
        };
    }
    const digitSebelumnya = teksSebelumnya.replace(/\D/g, '').length;
    if (!/[/-]/.test(bersih)) {
        return {
            teks:
                bersih.length >= digitSebelumnya
                    ? beriGarisMiring(bersih)
                    : bersih.slice(0, 8),
            digitMurni: bersih.length > 0,
        };
    }
    const tambahan = bersih.startsWith(teksSebelumnya)
        ? bersih.slice(teksSebelumnya.length)
        : null;
    const lanjutanDigitMurni =
        digitMurniSebelumnya &&
        ((tambahan !== null && /^\d+$/.test(tambahan)) ||
            teksSebelumnya.startsWith(bersih));
    if (lanjutanDigitMurni) {
        const digit = bersih.replace(/\D/g, '');
        // Masking ulang dari digitnya (penghapusan sudah ditangani
        // di atas dan tidak pernah sampai sini).
        return { teks: beriGarisMiring(digit), digitMurni: true };
    }
    return { teks: bersih, digitMurni: false };
}

interface InputTanggalProps {
    id: string;
    /** Nilai ISO yyyy-mm-dd (atau kosong), sama seperti yang dikirim ke server. */
    value: string;
    onChange: (iso: string) => void;
    min?: string;
    max?: string;
    readOnly?: boolean;
    disabled?: boolean;
    'aria-invalid'?: boolean;
    'aria-describedby'?: string;
    className?: string;
}

/**
 * Input tanggal format Indonesia dd/mm/yyyy. Input date bawaan browser
 * menampilkan format mengikuti bahasa browser (mis. 12/7/2026 gaya
 * Amerika), jadi tampilannya diganti teks dd/mm/yyyy; tombol kalender
 * terpisah membuka pemilih tanggal bawaan lewat showPicker() pada
 * input date tersembunyi yang tidak menerima klik maupun fokus, jadi
 * kegagalan showPicker tidak pernah mengarahkan ketikan ke input
 * hantu — fokus dikembalikan ke kolom teks. Nilai yang diteruskan ke
 * pemanggil tetap ISO yyyy-mm-dd, persis seperti sebelumnya. Teks yang
 * belum/tidak sah diteruskan apa adanya agar validasi menolaknya
 * dengan pesan bahasa Indonesia, bukan diam-diam memakai nilai lama.
 */
export function InputTanggal({
    id,
    value,
    onChange,
    min,
    max,
    readOnly = false,
    disabled = false,
    'aria-invalid': ariaInvalid,
    'aria-describedby': ariaDescribedBy,
    className,
}: InputTanggalProps) {
    const [teks, setTeks] = useState(() => isoKeTeks(value));
    const teksSebelumnya = useRef(teks);
    const digitMurni = useRef(false);
    const pemilihRef = useRef<HTMLInputElement>(null);
    const idPetunjuk = `${id}-format-tanggal`;

    // Sinkronkan bila nilai diubah dari luar (reset formulir, draf,
    // pemilih kalender), tanpa menimpa ketikan yang sedang berjalan.
    useEffect(() => {
        if (value !== teksTanggalKeIso(teks) && value !== teks) {
            const baru = isoKeTeks(value);
            teksSebelumnya.current = baru;
            digitMurni.current = false;
            setTeks(baru);
        }
        // teks sengaja tidak jadi dependensi: sinkron hanya saat value berubah.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [value]);

    function tampilkan(baru: string) {
        teksSebelumnya.current = baru;
        digitMurni.current = false;
        setTeks(baru);
    }

    function ubahTeks(mentah: string) {
        const hasil = rapikanKetikanTanggal(
            mentah,
            teksSebelumnya.current,
            digitMurni.current,
        );
        const baru = hasil.teks;
        teksSebelumnya.current = baru;
        digitMurni.current = hasil.digitMurni;
        setTeks(baru);
        if (baru === '') {
            onChange('');
            return;
        }
        onChange(teksTanggalKeIso(baru) ?? baru);
    }

    function rapikanSaatBlur() {
        // 3/7/1990 menjadi 03/07/1990; teks tidak sah dibiarkan agar
        // pengguna melihat persis yang ia ketik saat memperbaikinya.
        const iso = teksTanggalKeIso(teks);
        if (iso !== null) {
            tampilkan(isoKeTeks(iso));
        }
    }

    function bukaPemilih() {
        const pemilih = pemilihRef.current;
        if (pemilih && typeof pemilih.showPicker === 'function') {
            try {
                pemilih.showPicker();
                return;
            } catch {
                // Browser lama/menolak: jatuh ke ketik manual di bawah.
            }
        }
        document.getElementById(id)?.focus();
    }

    const dapatDipilih = !readOnly && !disabled;

    return (
        <div className={cn('relative w-full', className)}>
            <Input
                id={id}
                type="text"
                inputMode="numeric"
                autoComplete="off"
                placeholder="dd/mm/yyyy"
                value={teks}
                readOnly={readOnly}
                disabled={disabled}
                aria-invalid={ariaInvalid}
                aria-describedby={
                    ariaDescribedBy
                        ? `${ariaDescribedBy} ${idPetunjuk}`
                        : idPetunjuk
                }
                className={cn('tabular-nums', dapatDipilih && 'pr-11')}
                onChange={(e) => ubahTeks(e.target.value)}
                onBlur={rapikanSaatBlur}
            />
            <span id={idPetunjuk} className="sr-only">
                Format tanggal hari/bulan/tahun, contoh 31/12/2026.
            </span>
            {dapatDipilih && (
                <>
                    <button
                        type="button"
                        aria-label="Pilih tanggal dari kalender"
                        onClick={bukaPemilih}
                        className="absolute inset-y-0 right-0 flex w-11 items-center justify-center rounded-r-md text-muted-foreground hover:text-foreground focus-visible:outline-none focus-visible:ring-[3px] focus-visible:ring-ring"
                    >
                        <CalendarIcon aria-hidden="true" className="size-5" />
                    </button>
                    {/* Pemilih tanggal bawaan browser (lang id-ID agar
                        kalendernya Indonesia), tersembunyi dan tidak
                        menerima klik/fokus: hanya dibuka tombol di atas
                        lewat showPicker(). */}
                    <input
                        ref={pemilihRef}
                        type="date"
                        lang="id-ID"
                        aria-hidden="true"
                        tabIndex={-1}
                        min={min}
                        max={max}
                        value={teksTanggalKeIso(teks) ?? ''}
                        className="pointer-events-none absolute inset-y-0 right-0 w-11 opacity-0"
                        onChange={(e) => {
                            const iso = e.target.value;
                            tampilkan(isoKeTeks(iso));
                            onChange(iso);
                        }}
                    />
                </>
            )}
        </div>
    );
}
