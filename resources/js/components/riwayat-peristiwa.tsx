import type { ReactNode } from 'react';

import { Badge } from '@/components/ui/badge';
import { DataState } from '@/components/ui/data-state';
import { formatTanggal, type RiwayatPeristiwa } from '@/lib/tipe-data';

const LABEL_KOLOM: Record<string, string> = {
    nama: 'Nama',
    nik: 'NIK',
    jenis_kelamin: 'Jenis kelamin',
    tempat_lahir: 'Tempat lahir',
    tanggal_lahir: 'Tanggal lahir',
    agama_id: 'Agama',
    pendidikan_id: 'Pendidikan',
    pekerjaan_id: 'Pekerjaan',
    status_perkawinan_id: 'Status perkawinan',
    hubungan_keluarga_id: 'Hubungan keluarga',
    status_domisili_id: 'Status domisili',
    golongan_darah_id: 'Golongan darah',
    disabilitas_id: 'Disabilitas',
    keluarga_id: 'Keluarga',
    keluarga: 'Keluarga',
    dusun_id: 'Dusun',
    dusun: 'Dusun',
    rw_id: 'RW',
    rw: 'RW',
    rt_id: 'RT',
    rt: 'RT',
    alamat: 'Alamat',
    domisili_luar: 'Domisili luar desa',
    telepon: 'Telepon',
    nama_ayah: 'Nama ayah',
    nama_ibu: 'Nama ibu',
};

function teksNilai(nilai: unknown): string {
    if (nilai === null || nilai === undefined || nilai === '') {
        return '-';
    }
    if (typeof nilai === 'boolean') {
        return nilai ? 'Ya' : 'Tidak';
    }
    return String(nilai);
}

/** Rincian peristiwa dalam bahasa sehari-hari, bukan JSON mentah. */
function rincian(item: RiwayatPeristiwa): string[] {
    const data = item.data ?? {};
    const baris: string[] = [];
    if (typeof data.tujuan === 'string') {
        baris.push(`Tujuan: ${data.tujuan}`);
    }
    if (typeof data.asal === 'string') {
        baris.push(`Asal: ${data.asal}`);
    }
    if (typeof data.sebab === 'string') {
        baris.push(`Sebab: ${data.sebab}`);
    }
    if (typeof data.tanpa_kepala_sejak === 'string') {
        baris.push(
            `Keluarga ditandai tanpa kepala sejak ${formatTanggal(data.tanpa_kepala_sejak)}`,
        );
    }
    if (data.kepala_pengganti_id !== undefined) {
        baris.push('Kepala keluarga diganti anggota aktif keluarga ini');
    }
    // Selisih lama -> baru: perubahan data di data.perubahan,
    // domisili/KK pindah datang di data.domisili. Kolom yang sama
    // di keduanya hanya tampil sekali.
    const kolomTampil = new Set<string>();
    for (const sumber of [data.domisili, data.perubahan]) {
        if (!sumber || typeof sumber !== 'object') {
            continue;
        }
        for (const [kolom, selisih] of Object.entries(
            sumber as Record<string, unknown>,
        )) {
            if (
                !kolomTampil.has(kolom) &&
                Array.isArray(selisih) &&
                selisih.length === 2
            ) {
                kolomTampil.add(kolom);
                baris.push(
                    `${LABEL_KOLOM[kolom] ?? kolom}: ${teksNilai(selisih[0])} menjadi ${teksNilai(selisih[1])}`,
                );
            }
        }
    }
    return baris;
}

interface DaftarRiwayatProps {
    riwayat: RiwayatPeristiwa[];
    /** Aksi per baris, misalnya tombol koreksi pada halaman peristiwa. */
    renderAksi?: (item: RiwayatPeristiwa) => ReactNode;
    /** Kelas tambahan keadaan kosong, misalnya padding lebih ringkas di kartu detail. */
    kelasKosong?: string;
}

/*
 * Riwayat peristiwa penduduk dari yang paling lama. Baris yang
 * dibatalkan tetap tampil dengan tanda jelas, karena riwayat tidak
 * dihapus; koreksi dan alasannya ikut terbaca.
 */
function DaftarRiwayat({ riwayat, renderAksi, kelasKosong }: DaftarRiwayatProps) {
    if (riwayat.length === 0) {
        return (
            <DataState
                keadaan="kosong"
                judul="Belum ada peristiwa tercatat"
                keterangan="Kelahiran, meninggal, pindah, dan perubahan data penting akan tampil di sini setelah dicatat."
                className={kelasKosong}
            />
        );
    }

    return (
        <ol className="flex flex-col">
            {riwayat.map((item) => (
                <li
                    key={item.id}
                    className="border-b border-border py-4 last:border-b-0"
                >
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="font-semibold">{item.label}</span>
                        <span className="text-sm text-muted-foreground">
                            {formatTanggal(item.tanggal)}
                        </span>
                        {item.dibatalkan && (
                            <Badge variant="destructive">Dibatalkan</Badge>
                        )}
                        {item.alasan_koreksi && !item.dibatalkan && (
                            <Badge variant="outline">Pernah dikoreksi</Badge>
                        )}
                    </div>
                    {rincian(item).map((baris) => (
                        <p key={baris} className="mt-1 text-sm">
                            {baris}
                        </p>
                    ))}
                    {item.keterangan && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            {item.keterangan}
                        </p>
                    )}
                    {item.alasan_koreksi && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            Alasan koreksi: {item.alasan_koreksi}
                        </p>
                    )}
                    {item.dicatat_oleh && (
                        <p className="mt-1 text-sm text-muted-foreground">
                            Dicatat oleh {item.dicatat_oleh}
                        </p>
                    )}
                    {renderAksi?.(item)}
                </li>
            ))}
        </ol>
    );
}

export { DaftarRiwayat };
