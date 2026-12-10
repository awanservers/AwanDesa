export type Tema = 'light' | 'dark';

export interface Pengguna {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    tema: Tema;
    peran: string | null;
    izin: string[];
}

/** Props bersama dari HandleInertiaRequests. */
export interface PropsBersama {
    auth: {
        user: Pengguna | null;
    };
    flash: {
        status: string | null;
    };
    /** Jumlah pengaduan baru untuk badge menu; null tanpa izin lihat. */
    pengaduan_baru: number | null;
    versi_app: string;
    [key: string]: unknown;
}
