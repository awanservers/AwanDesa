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

function barisBersih(bagian: (string | null | undefined)[]): string {
    return bagian
        .map((satu) => satu?.trim() ?? '')
        .filter((satu) => satu !== '')
        .join(', ');
}

/*
 * Kop surat kertas: hierarki kabupaten, kecamatan, desa dengan logo
 * di kiri dan garis ganda tebal-tipis di bawahnya. Selalu tampil
 * sebagai kertas terang (hitam di atas putih) terlepas tema panel,
 * sama seperti hasil cetak nanti. Dipakai pratinjau buat surat dan
 * halaman cetak arsip agar kopnya tidak pernah berbeda bentuk.
 */
export default function KopSurat({ kop }: { kop: Kop }) {
    const alamat = barisBersih([
        kop.alamat,
        kop.kode_pos ? `Kode Pos ${kop.kode_pos}` : null,
    ]);
    const kontak = barisBersih([
        kop.telepon ? `Telepon ${kop.telepon}` : null,
        kop.email,
        kop.website,
    ]);

    return (
        <div className="text-black">
            <div className="flex items-center gap-4">
                {kop.logo_url && (
                    <img
                        src={kop.logo_url}
                        alt={`Logo Desa ${kop.nama_desa ?? ''}`.trim()}
                        width={72}
                        height={72}
                        className="size-16 shrink-0 object-contain sm:size-[72px]"
                    />
                )}
                <div className="min-w-0 flex-1 text-center">
                    {kop.kabupaten && (
                        <p className="text-sm font-semibold tracking-wide uppercase sm:text-base">
                            Pemerintah Kabupaten {kop.kabupaten}
                        </p>
                    )}
                    {kop.kecamatan && (
                        <p className="text-sm font-semibold tracking-wide uppercase sm:text-base">
                            Kecamatan {kop.kecamatan}
                        </p>
                    )}
                    <p className="text-lg font-bold tracking-wide uppercase sm:text-xl">
                        Desa {kop.nama_desa ?? ''}
                    </p>
                    {alamat && <p className="mt-0.5 text-xs sm:text-sm">{alamat}</p>}
                    {kontak && (
                        <p className="text-xs break-words sm:text-sm">{kontak}</p>
                    )}
                </div>
                {/* Penyeimbang lebar logo agar teks kop tetap di tengah kertas. */}
                {kop.logo_url && (
                    <div aria-hidden="true" className="size-16 shrink-0 sm:size-[72px]" />
                )}
            </div>
            <div aria-hidden="true" className="mt-3">
                <div className="h-1 bg-black" />
                <div className="mt-0.5 h-px bg-black" />
            </div>
        </div>
    );
}
