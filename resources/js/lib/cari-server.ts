/*
 * Pencarian autocomplete ke server (hasil tersamar, dibatasi server).
 * Melempar galat bila permintaan gagal agar pemanggil menampilkan
 * keadaan galat, bukan daftar kosong yang menyesatkan.
 */
export async function cariServer<T>(url: string): Promise<T[]> {
    const respons = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });
    if (!respons.ok) {
        throw new Error(`Pencarian gagal (${respons.status})`);
    }
    const data: unknown = await respons.json();
    return Array.isArray(data) ? (data as T[]) : [];
}
