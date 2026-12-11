/*
 * Pencarian autocomplete ke server (hasil tersamar, dibatasi server).
 * Melempar galat bila permintaan gagal agar pemanggil menampilkan
 * keadaan galat, bukan daftar kosong yang menyesatkan.
 */
export async function cariServer<T>(
    url: string,
    badan?: Record<string, string>,
): Promise<T[]> {
    // Badan POST dipakai pencarian NIK/KK lengkap agar nomor utuh
    // tidak masuk URL dan riwayat peramban.
    const token = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]*)/);
    const respons = await fetch(url, {
        method: badan ? 'POST' : 'GET',
        headers: {
            Accept: 'application/json',
            ...(badan
                ? {
                      'Content-Type': 'application/json',
                      'X-XSRF-TOKEN': token?.[1]
                          ? decodeURIComponent(token[1])
                          : '',
                  }
                : {}),
        },
        credentials: 'same-origin',
        body: badan ? JSON.stringify(badan) : undefined,
    });
    if (!respons.ok) {
        throw new Error(`Pencarian gagal (${respons.status})`);
    }
    const data: unknown = await respons.json();
    return Array.isArray(data) ? (data as T[]) : [];
}
