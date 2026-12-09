export interface Kop {
    nama_desa: string | null;
    kecamatan: string | null;
    kabupaten: string | null;
    provinsi: string | null;
    alamat: string | null;
    telepon: string | null;
    email: string | null;
    website: string | null;
    kode_pos: string | null;
    logo_url: string | null;
}

function bagianBersih(bagian: (string | null | undefined)[]): string[] {
    return bagian
        .map((satu) => satu?.trim() ?? '')
        .filter((satu) => satu !== '');
}

/*
 * Baris alamat/kontak kop: tiap bagian (telepon, email, website)
 * tidak patah di tengah kata; baris hanya patah antar-bagian.
 */
function BarisKop({ bagian }: { bagian: string[] }) {
    if (bagian.length === 0) {
        return null;
    }

    return (
        <p className="mt-0.5 flex flex-wrap justify-center gap-x-1.5 text-[11px] leading-snug @min-[30rem]:text-sm">
            {bagian.map((satu, indeks) => (
                <span
                    key={`${satu}-${indeks}`}
                    className="max-w-full [overflow-wrap:anywhere]"
                >
                    {satu}
                    {indeks < bagian.length - 1 ? ',' : ''}
                </span>
            ))}
        </p>
    );
}

/*
 * Kop surat kertas: hierarki kabupaten, kecamatan, desa dengan logo
 * sejajar vertikal di kiri dan garis ganda tebal-tipis di bawahnya.
 * Selalu tampil sebagai kertas terang (hitam di atas putih) terlepas
 * tema panel, sama seperti hasil cetak nanti. Dipakai pratinjau buat
 * surat, halaman cetak arsip, dan pratinjau Pengaturan Desa agar
 * kopnya tidak pernah berbeda bentuk.
 *
 * Ukuran mengikuti lebar wadahnya (container query), bukan layar:
 * di kertas A4 tampil penuh, di kolom pratinjau sempit mengecil
 * utuh tanpa penyeimbang logo yang memakan lebar teks. Baris
 * hierarki tidak pernah nowrap: nama kabupaten/kecamatan/desa
 * yang sangat panjang patah seimbang (text-wrap: balance),
 * bukan meluber keluar kertas.
 */
export default function KopSurat({ kop }: { kop: Kop }) {
    const alamat = bagianBersih([
        kop.alamat,
        kop.kode_pos ? `Kode Pos ${kop.kode_pos}` : null,
    ]);
    const kontak = bagianBersih([
        kop.telepon ? `Telepon ${kop.telepon}` : null,
        kop.email,
        kop.website,
    ]);

    return (
        <div className="@container text-black">
            <div className="flex items-center gap-3 @min-[30rem]:gap-4">
                {kop.logo_url && (
                    <img
                        src={kop.logo_url}
                        alt={`Logo Desa ${kop.nama_desa ?? ''}`.trim()}
                        width={72}
                        height={72}
                        className="size-12 shrink-0 object-contain @min-[30rem]:size-[72px]"
                    />
                )}
                <div className="min-w-0 flex-1 text-center">
                    {kop.kabupaten && (
                        <p className="text-[11px] leading-tight font-semibold uppercase [text-wrap:balance] @min-[30rem]:text-base @min-[30rem]:tracking-wide">
                            Pemerintah Kabupaten {kop.kabupaten}
                        </p>
                    )}
                    {kop.kecamatan && (
                        <p className="text-[11px] leading-tight font-semibold uppercase [text-wrap:balance] @min-[30rem]:text-base @min-[30rem]:tracking-wide">
                            Kecamatan {kop.kecamatan}
                        </p>
                    )}
                    <p className="text-sm leading-tight font-bold uppercase [text-wrap:balance] @min-[30rem]:text-xl @min-[30rem]:tracking-wide">
                        Desa {kop.nama_desa ?? ''}
                    </p>
                    <BarisKop bagian={alamat} />
                    <BarisKop bagian={kontak} />
                </div>
                {/* Penyeimbang lebar logo agar teks kop tetap di
                    tengah kertas; di wadah sempit disembunyikan agar
                    teks tidak terdesak patah. */}
                {kop.logo_url && (
                    <div
                        aria-hidden="true"
                        className="hidden size-[72px] shrink-0 @min-[30rem]:block"
                    />
                )}
            </div>
            <div aria-hidden="true" className="mt-3">
                <div className="h-1 bg-black" />
                <div className="mt-0.5 h-px bg-black" />
            </div>
        </div>
    );
}
