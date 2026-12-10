import { useEffect, useRef } from 'react';

/*
 * Filter langsung tabel panel: dropdown/tanggal memuat seketika,
 * ketikan cari (kunci q) debounce 400 ms. Halaman menyediakan
 * state cari dan fungsi muat parameternya sendiri.
 */
export function useFilterLangsung<T extends { q: string }>(
    cari: T,
    setCari: (nilai: T) => void,
    filterServer: T,
    muat: (parameter: T) => void,
) {
    const cariRef = useRef(cari);
    cariRef.current = cari;
    const muatRef = useRef(muat);
    muatRef.current = muat;

    useEffect(() => {
        if (cari.q === filterServer.q) {
            return;
        }
        const tunda = setTimeout(() => muatRef.current(cariRef.current), 400);
        return () => clearTimeout(tunda);
    }, [cari.q, filterServer.q]);

    function ubahFilter(kunci: keyof T, nilai: string) {
        const berikut = { ...cari, [kunci]: nilai };
        setCari(berikut);
        if (kunci !== 'q') {
            muat(berikut);
        }
    }

    function ubahFilterBanyak(nilai: Partial<T>) {
        const berikut = { ...cari, ...nilai };
        setCari(berikut);
        muat(berikut);
    }

    return { ubahFilter, ubahFilterBanyak };
}
