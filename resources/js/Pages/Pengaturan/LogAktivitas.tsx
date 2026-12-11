import { Head, router, usePage } from '@inertiajs/react';
import { EyeIcon, EyeOffIcon } from 'lucide-react';
import { Fragment, useState } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import {
    FilterBar,
    FilterCari,
    FilterPilih,
    FilterReset,
    FilterTanggal,
} from '@/components/filter-bar';
import { DataState } from '@/components/ui/data-state';
import { PaginationDariLaravel } from '@/components/ui/pagination';
import AdminLayout from '@/layouts/AdminLayout';
import type { Halaman } from '@/lib/tipe-data';
import { useFilterLangsung } from '@/lib/use-filter-langsung';
import type { PropsBersama } from '@/types';

interface BarisLog {
    id: number;
    waktu: string | null;
    ringkasan: string;
    perubahan: Record<string, unknown>;
    teknis: string;
    ip: string | null;
}

interface Filter {
    q: string;
    pengguna: string;
    modul: string;
    dari: string;
    sampai: string;
}

interface LogProps {
    log: Halaman<BarisLog>;
    filter: Filter;
    pengguna: string[];
    modul: { nilai: string; label: string }[];
    catatan_pencarian: string | null;
    [key: string]: unknown;
}

const FILTER_KOSONG: Filter = {
    q: '',
    pengguna: '',
    modul: '',
    dari: '',
    sampai: '',
};

/** Nilai perubahan jadi teks; nilai sensitif sudah disamarkan server. */
function teksNilai(nilai: unknown): string {
    if (nilai === null || nilai === undefined || nilai === '') {
        return '-';
    }
    if (typeof nilai === 'boolean') {
        return nilai ? 'Ya' : 'Tidak';
    }
    if (Array.isArray(nilai)) {
        // Pasangan [lama, baru] ditampilkan di kolom terpisah;
        // array lain diringkas apa adanya.
        return nilai.map((satu) => teksNilai(satu)).join(', ');
    }
    if (typeof nilai === 'object') {
        return JSON.stringify(nilai);
    }
    return String(nilai);
}

function DetailPerubahan({ baris }: { baris: BarisLog }) {
    const entri = Object.entries(baris.perubahan);
    if (entri.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                Tidak ada rincian perubahan tercatat.{' '}
                <span className="text-xs">
                    {baris.teknis}
                    {baris.ip ? ` · IP ${baris.ip}` : ''}
                </span>
            </p>
        );
    }
    return (
        <div className="grid gap-1 text-sm">
            {entri.map(([bidang, nilai]) => {
                const pasangan =
                    Array.isArray(nilai) && nilai.length === 2
                        ? nilai
                        : null;
                return (
                    <p key={bidang} className="break-words">
                        <span className="font-medium">{bidang}</span>
                        {pasangan ? (
                            <>
                                {': '}
                                <span className="text-muted-foreground">
                                    {teksNilai(pasangan[0])}
                                </span>
                                {' → '}
                                {teksNilai(pasangan[1])}
                            </>
                        ) : (
                            <>{': '}{teksNilai(nilai)}</>
                        )}
                    </p>
                );
            })}
            <p className="text-xs text-muted-foreground">
                {baris.teknis}
                {baris.ip ? ` · IP ${baris.ip}` : ''}
            </p>
        </div>
    );
}

function labelTanggal(iso: string | null): string {
    if (!iso) return 'Tanpa tanggal';
    const waktu = new Date(iso);
    if (Number.isNaN(waktu.getTime())) return 'Tanpa tanggal';
    const hariIni = new Date();
    const kemarin = new Date();
    kemarin.setDate(hariIni.getDate() - 1);
    const samaHari = (a: Date, b: Date) =>
        a.getFullYear() === b.getFullYear() &&
        a.getMonth() === b.getMonth() &&
        a.getDate() === b.getDate();
    if (samaHari(waktu, hariIni)) return 'Hari ini';
    if (samaHari(waktu, kemarin)) return 'Kemarin';
    return waktu.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function jamIndonesia(iso: string | null): string {
    if (!iso) return '';
    const waktu = new Date(iso);
    if (Number.isNaN(waktu.getTime())) return '';
    return waktu
        .toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
        .replace(':', '.');
}

/*
 * Log aktivitas panel dari audit_log, khusus administrator dan
 * hanya baca: tidak ada tombol ubah/hapus di halaman ini, dan
 * server tidak menyediakan rutenya.
 */
export default function LogAktivitas() {
    const { log, filter, pengguna, modul, catatan_pencarian } =
        usePage<PropsBersama & LogProps>().props;
    const [cari, setCari] = useState<Filter>(filter);
    const [memuat, setMemuat] = useState(false);
    const [terbuka, setTerbuka] = useState<number | null>(null);

    const adaFilter = Object.values(filter).some((nilai) => nilai !== '');

    function muat(parameter: Filter) {
        router.get(
            '/admin/pengaturan/log-aktivitas',
            { ...parameter },
            {
                preserveState: true,
                preserveScroll: true,
                onStart: () => setMemuat(true),
                onFinish: () => setMemuat(false),
            },
        );
    }

    const { ubahFilter } = useFilterLangsung(cari, setCari, filter, muat);

    return (
        <AdminLayout judul="Log Aktivitas">
            <Head title="Log Aktivitas" />

            <div className="min-w-0">
                <h1 className="text-xl font-semibold tracking-tight sm:text-2xl">
                    Log Aktivitas
                </h1>
                <p className="mt-1 text-sm text-muted-foreground">
                    Siapa melakukan apa di panel. Hanya administrator,
                    tidak dapat diubah atau dihapus.
                </p>
            </div>

            <FilterBar className="mt-6">
                <FilterCari
                    id="q"
                    label="Cari nama atau aktivitas"
                    value={cari.q}
                    placeholder="Cari aktivitas…"
                    onChange={(nilai) => ubahFilter('q', nilai)}
                />
                <FilterPilih
                    id="pengguna"
                    label="Pengguna"
                    value={cari.pengguna}
                    onChange={(nilai) => ubahFilter('pengguna', nilai)}
                >
                    <option value="">Semua pengguna</option>
                    {pengguna.map((nama) => (
                        <option key={nama} value={nama}>
                            {nama}
                        </option>
                    ))}
                </FilterPilih>
                <FilterPilih
                    id="modul"
                    label="Bagian"
                    value={cari.modul}
                    onChange={(nilai) => ubahFilter('modul', nilai)}
                >
                    <option value="">Semua bagian</option>
                    {modul.map((item) => (
                        <option key={item.nilai} value={item.nilai}>
                            {item.label}
                        </option>
                    ))}
                </FilterPilih>
                <FilterTanggal
                    id="dari"
                    label="Dari tanggal"
                    value={cari.dari}
                    onChange={(nilai) => ubahFilter('dari', nilai)}
                />
                <FilterTanggal
                    id="sampai"
                    label="Sampai tanggal"
                    value={cari.sampai}
                    onChange={(nilai) => ubahFilter('sampai', nilai)}
                />
                {adaFilter && (
                    <FilterReset
                        onClick={() => {
                            setCari(FILTER_KOSONG);
                            muat(FILTER_KOSONG);
                        }}
                    />
                )}
            </FilterBar>

            {catatan_pencarian && (
                <p className="mt-3 text-sm text-muted-foreground" role="status">
                    {catatan_pencarian}
                </p>
            )}

            <div className="mt-6 overflow-hidden rounded-lg border border-border">
                {memuat ? (
                    <DataState
                        keadaan="memuat"
                        judul="Memuat log aktivitas"
                        keterangan="Mohon tunggu sebentar."
                    />
                ) : log.data.length === 0 ? (
                    <DataState
                        keadaan="kosong"
                        judul={
                            adaFilter
                                ? 'Tidak ada catatan yang cocok'
                                : 'Belum ada catatan aktivitas'
                        }
                        keterangan={
                            adaFilter
                                ? 'Ubah pencarian atau atur ulang filter.'
                                : 'Tindakan pengguna panel akan tercatat di sini.'
                        }
                    />
                ) : (
                    <div>
                        {log.data.map((baris, indeks) => {
                            const tanggal = labelTanggal(baris.waktu);
                            const tanggalBaru =
                                indeks === 0 ||
                                labelTanggal(log.data[indeks - 1]?.waktu ?? null) !==
                                    tanggal;
                            return (
                                <Fragment key={baris.id}>
                                    {tanggalBaru && (
                                        <h2 className="bg-muted/50 px-4 py-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            {tanggal}
                                        </h2>
                                    )}
                                    <div className="flex items-center gap-2 border-t border-border px-4 py-2.5 first:border-t-0">
                                        <p className="min-w-0 flex-1 text-sm break-words">
                                            {baris.ringkasan}
                                            {jamIndonesia(baris.waktu) && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    pukul{' '}
                                                    {jamIndonesia(baris.waktu)}
                                                </span>
                                            )}
                                        </p>
                                        <AksiBaris>
                                            <TombolAksiBaris
                                                label={
                                                    terbuka === baris.id
                                                        ? 'Tutup rincian'
                                                        : 'Lihat rincian'
                                                }
                                                ikon={
                                                    terbuka === baris.id
                                                        ? EyeOffIcon
                                                        : EyeIcon
                                                }
                                                aria-expanded={
                                                    terbuka === baris.id
                                                }
                                                onClick={() =>
                                                    setTerbuka(
                                                        terbuka === baris.id
                                                            ? null
                                                            : baris.id,
                                                    )
                                                }
                                            />
                                        </AksiBaris>
                                    </div>
                                    {terbuka === baris.id && (
                                        <div className="border-t border-border bg-muted/30 px-4 py-3">
                                            <DetailPerubahan baris={baris} />
                                        </div>
                                    )}
                                </Fragment>
                            );
                        })}
                    </div>
                )}
            </div>

            {log.total > 0 && (
                <p className="mt-4 text-sm text-muted-foreground">
                    Menampilkan {log.data.length} dari {log.total} catatan,
                    halaman {log.current_page} dari {log.last_page}.
                </p>
            )}
            <PaginationDariLaravel links={log.links} className="mt-2" />
        </AdminLayout>
    );
}
