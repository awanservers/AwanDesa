/*
 * Draf lokal pengaturan desa terikat akun yang membuatnya: kunci
 * memuat id pengguna dan isi draf menyimpan id yang sama, sehingga
 * akun lain di perangkat yang sama tidak pernah membaca draf ini.
 * Semua draf dibersihkan saat keluar.
 */
const AWALAN_KUNCI_DRAF = 'awandesa-draf-pengaturan-desa';

export function kunciDrafPengaturan(penggunaId: number): string {
    return `${AWALAN_KUNCI_DRAF}-${penggunaId}`;
}

export function bersihkanSemuaDrafPengaturan(): void {
    try {
        const kunci: string[] = [];
        for (let i = 0; i < window.localStorage.length; i++) {
            const nama = window.localStorage.key(i);
            if (nama?.startsWith(AWALAN_KUNCI_DRAF)) {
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
