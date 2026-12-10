import type { TautanHalaman } from '@/components/ui/pagination';

export interface Rt {
    id: number;
    rw_id: number;
    nama: string;
}

export interface Rw {
    id: number;
    dusun_id: number;
    nama: string;
    rt: Rt[];
}

export interface Dusun {
    id: number;
    nama: string;
    rw: Rw[];
}

export interface PilihanKategori {
    id: number;
    nama: string;
}

export type Kategori = Record<string, PilihanKategori[]>;

export interface Halaman<T> {
    data: T[];
    links: TautanHalaman[];
    total: number;
    per_page: number;
    current_page: number;
    last_page: number;
}

export const LABEL_STATUS_AKTIF: Record<string, string> = {
    aktif: 'Aktif',
    meninggal: 'Meninggal',
    pindah: 'Pindah',
};

/** Rupiah bulat Indonesia, mis. "Rp15.000.000". */
export function formatRupiah(nilai: number): string {
    return `Rp${new Intl.NumberFormat('id-ID').format(nilai)}`;
}

export function formatTanggal(iso: string | null): string {
    if (!iso) {
        return '-';
    }
    const tanggal = new Date(`${iso}T00:00:00`);
    if (Number.isNaN(tanggal.getTime())) {
        return iso;
    }
    return tanggal.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

/** Tanggal + jam Indonesia eksplisit, mis. "9 Desember 2026 pukul 23.05". */
export function formatTanggalWaktu(iso: string | null): string {
    if (!iso) {
        return '-';
    }
    const waktu = new Date(iso);
    if (Number.isNaN(waktu.getTime())) {
        return iso;
    }
    return waktu.toLocaleString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

export const LABEL_PERISTIWA: Record<string, string> = {
    lahir: 'Kelahiran',
    meninggal: 'Meninggal dunia',
    pindah_datang: 'Pindah datang',
    pindah_keluar: 'Pindah keluar',
    perubahan_data: 'Perubahan data penting',
};

export interface RiwayatPeristiwa {
    id: number;
    jenis: string;
    label: string;
    tanggal: string;
    keterangan: string | null;
    data: Record<string, unknown> | null;
    keluarga_id: number | null;
    dicatat_oleh: string | null;
    alasan_koreksi: string | null;
    dibatalkan: boolean;
    versi: number;
}
