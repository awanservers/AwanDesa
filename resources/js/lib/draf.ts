/*
 * Draf lokal terikat akun yang membuatnya: kunci memuat id pengguna
 * dan isi draf menyimpan id yang sama, sehingga akun lain di perangkat
 * yang sama tidak pernah membaca draf ini. Semua draf dibersihkan
 * saat keluar. Nomor sensitif (NIK, nomor KK) dan berkas foto tidak
 * pernah ikut disimpan ke draf.
 */
const AWALAN_DRAF = 'awandesa-draf-';

export function kunciDrafPengaturan(penggunaId: number): string {
    return `${AWALAN_DRAF}pengaturan-desa-${penggunaId}`;
}

export function kunciDraf(
    modul: string,
    penggunaId: number,
    id: number | null,
): string {
    return `${AWALAN_DRAF}${modul}-${penggunaId}-${id ?? 'baru'}`;
}

export function bersihkanSemuaDraf(): void {
    try {
        const kunci: string[] = [];
        for (let i = 0; i < window.localStorage.length; i++) {
            const nama = window.localStorage.key(i);
            if (nama?.startsWith(AWALAN_DRAF)) {
                kunci.push(nama);
            }
        }
        for (const nama of kunci) {
            window.localStorage.removeItem(nama);
        }
    } catch {
        // Penyimpanan lokal tidak tersedia; tidak ada draf yang perlu
        // dibersihkan dan keluar tetap harus berjalan.
    }
}
