import { Head, router, useForm, usePage } from '@inertiajs/react';
import {
    DownloadIcon,
    LoaderCircleIcon,
    LockKeyholeIcon,
    Trash2Icon,
} from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import {
    GerbangKonfirmasiSandi,
    konfirmasiSandiBerlaku,
} from '@/components/konfirmasi-sandi';
import { TombolAksiBaris } from '@/components/aksi-baris';
import { PilihBerkas } from '@/components/pilih-berkas';
import { StatusProses } from '@/components/status-proses';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import { cn } from '@/lib/utils';
import type { PropsBersama } from '@/types';

interface BerkasBackup {
    nama: string;
    jenis: 'manual' | 'pengaman';
    dibuat: string;
    dibuat_label: string;
    umur_label: string;
    dapat_dipilih_pengaman: boolean;
    ukuran: number;
    versi_app: string;
}

interface Pekerjaan {
    id: string;
    jenis: string;
    dibuat: string;
    persen: number;
}

interface BackupProps {
    tab: 'backup' | 'restore';
    daftar: BerkasBackup[];
    pekerjaan: Pekerjaan | null;
    retensi: number;
    versi_terpasang: string;
    konfirmasi_sandi_berlaku_sampai: number | null;
    errors: Record<string, string>;
    [key: string]: unknown;
}

function formatUkuran(byte: number): string {
    if (byte >= 1048576) {
        return `${(byte / 1048576).toFixed(1)} MB`;
    }
    return `${Math.max(1, Math.round(byte / 1024))} KB`;
}

function tokenXsrf(): string {
    const cocok = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    return cocok?.[1] ? decodeURIComponent(cocok[1]) : '';
}

function Galat({ pesan }: { pesan?: string }) {
    if (!pesan) {
        return null;
    }
    return (
        <p role="alert" className="mt-1 text-sm text-destructive">
            {pesan}
        </p>
    );
}

export default function Backup() {
    const {
        tab: tabAwal,
        daftar,
        pekerjaan,
        retensi,
        versi_terpasang,
        konfirmasi_sandi_berlaku_sampai,
        flash,
        errors,
    } =
        usePage<PropsBersama & BackupProps>().props;
    // Kata sandi hanya hidup di memori halaman ini selama backup
    // berjalan; server tidak menyimpannya.
    const [kataSandiBerjalan, setKataSandiBerjalan] = useState('');
    const [kataSandiLanjut, setKataSandiLanjut] = useState('');
    const [persenRestore, setPersenRestore] = useState<number | null>(null);
    // Persen dari jawaban JSON endpoint potongan; prop pekerjaan
    // hanya titik awal (mis. sesudah muat ulang halaman).
    const [persenLokal, setPersenLokal] = useState<number | null>(null);
    const [galatPotongan, setGalatPotongan] = useState<string | null>(null);
    const rantaiBerjalan = useRef<string | null>(null);
    // Tab Backup/Restore seperti menu Konten: fokus satu pekerjaan,
    // tab aktif di URL query (?tab=restore) agar bisa ditautkan.
    const [tab, setTab] = useState<'backup' | 'restore'>(tabAwal);
    const [berkasHapus, setBerkasHapus] = useState<BerkasBackup | null>(null);
    const [menghapus, setMenghapus] = useState(false);

    function pilihTab(tujuan: 'backup' | 'restore') {
        setTab(tujuan);
        const url = new URL(window.location.href);
        if (tujuan === 'restore') {
            url.searchParams.set('tab', 'restore');
        } else {
            url.searchParams.delete('tab');
        }
        window.history.replaceState(null, '', url);
    }

    const formBuat = useForm({
        kata_sandi: '',
        kata_sandi_confirmation: '',
        jenis: 'manual',
    });
    const formRestore = useForm<{
        paket: File | null;
        kata_sandi: string;
        konfirmasi: string;
        backup_pengaman: string;
    }>({ paket: null, kata_sandi: '', konfirmasi: '', backup_pengaman: '' });

    // Tanpa queue worker: halaman memanggil endpoint potongan
    // berantai fetch sampai backup selesai. Endpoint menjawab JSON
    // persen, bukan redirect: redirect back ke URL sesi http lama
    // di belakang Cloudflare Tunnel diblokir browser (mixed
    // content) dan rantai macet di 0%.
    useEffect(() => {
        if (!pekerjaan || kataSandiBerjalan === '') {
            return;
        }
        if (rantaiBerjalan.current === pekerjaan.id) {
            return;
        }
        rantaiBerjalan.current = pekerjaan.id;
        let dibatalkan = false;
        setGalatPotongan(null);
        (async () => {
            try {
                for (;;) {
                    const respons = await fetch(
                        `/admin/pengaturan/backup/${pekerjaan.id}/potongan`,
                        {
                            method: 'POST',
                            credentials: 'same-origin',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-XSRF-TOKEN': tokenXsrf(),
                            },
                            body: JSON.stringify({
                                kata_sandi: kataSandiBerjalan,
                            }),
                        },
                    );
                    const isi: unknown = await respons
                        .json()
                        .catch(() => null);
                    if (!respons.ok) {
                        const pesan =
                            isi && typeof isi === 'object'
                                ? ((isi as { message?: string }).message ??
                                  null)
                                : null;
                        throw new Error(
                            pesan ??
                                (respons.status === 419
                                    ? 'Sesi berakhir. Muat ulang halaman lalu lanjutkan backup dengan kata sandi yang sama.'
                                    : `Potongan backup gagal (${respons.status}). Periksa koneksi lalu lanjutkan backup.`),
                        );
                    }
                    const hasil = isi as {
                        selesai: boolean;
                        persen: number;
                    };
                    if (dibatalkan) {
                        return;
                    }
                    setPersenLokal(hasil.persen);
                    if (hasil.selesai) {
                        setKataSandiBerjalan('');
                        setPersenLokal(null);
                        router.reload();
                        return;
                    }
                }
            } catch (e) {
                if (!dibatalkan) {
                    setGalatPotongan(
                        'Backup terhenti: ' +
                            (e instanceof Error
                                ? e.message
                                : 'potongan backup gagal. Periksa koneksi lalu lanjutkan backup dengan kata sandi yang sama.'),
                    );
                    // Lepas kata sandi agar form lanjut tampil lagi;
                    // pekerjaan di server tetap ada dan bisa diteruskan.
                    setKataSandiBerjalan('');
                }
            } finally {
                if (rantaiBerjalan.current === pekerjaan.id) {
                    rantaiBerjalan.current = null;
                }
            }
        })();
        return () => {
            dibatalkan = true;
        };
    }, [pekerjaan, kataSandiBerjalan]);

    const daftarPengaman = daftar.filter((b) => b.jenis === 'pengaman');
    const adaPengamanDapatDipilih = daftarPengaman.some(
        (b) => b.dapat_dipilih_pengaman,
    );
    const sandiTerkonfirmasi = konfirmasiSandiBerlaku(
        konfirmasi_sandi_berlaku_sampai,
    );
    const daftarGalatRestore = Object.values(formRestore.errors).filter(
        Boolean,
    );

    function buatBackup(event: FormEvent) {
        event.preventDefault();
        setKataSandiBerjalan(formBuat.data.kata_sandi);
        formBuat.post('/admin/pengaturan/backup', { preserveScroll: true });
    }

    function restore(event: FormEvent) {
        event.preventDefault();
        // Konfirmasi bisa kedaluwarsa selagi halaman terbuka: arahkan
        // konfirmasi dulu, jangan mulai unggahan yang pasti batal.
        if (!konfirmasiSandiBerlaku(konfirmasi_sandi_berlaku_sampai)) {
            router.visit('/admin/konfirmasi-kata-sandi?tujuan=backup');
            return;
        }
        // Validasi sebelum kirim, termasuk backup pengaman: kekurangan
        // ditunjuk langsung, bukan sesudah unggahan besar ditolak.
        let sah = true;
        if (!formRestore.data.paket) {
            formRestore.setError(
                'paket',
                'Paket backup belum dipilih. Klik "Pilih berkas" lalu pilih paket backup (.zip).',
            );
            sah = false;
        }
        if (!formRestore.data.kata_sandi) {
            formRestore.setError(
                'kata_sandi',
                'Kata sandi paket belum diisi.',
            );
            sah = false;
        }
        const pengamanTerpilih = daftarPengaman.find(
            (b) => b.nama === formRestore.data.backup_pengaman,
        );
        if (!formRestore.data.backup_pengaman || !pengamanTerpilih?.dapat_dipilih_pengaman) {
            formRestore.setError(
                'backup_pengaman',
                daftarPengaman.length === 0
                    ? 'Backup pengaman belum ada. Buat dulu di tab Backup (jenis pengaman), lalu pilih backup itu di sini.'
                    : !adaPengamanDapatDipilih
                      ? 'Backup pengaman yang ada tidak bisa dipilih (sudah berumur lebih dari 24 jam atau umurnya tidak diketahui). Buat backup pengaman baru di tab Backup, lalu pilih backup itu di sini.'
                      : 'Backup pengaman belum dipilih. Pilih backup pengaman berumur maksimal 24 jam sebelum restore.',
            );
            sah = false;
        }
        if (formRestore.data.konfirmasi !== 'PULIHKAN') {
            formRestore.setError(
                'konfirmasi',
                'Ketik PULIHKAN untuk mengonfirmasi restore.',
            );
            sah = false;
        }
        if (!sah) {
            return;
        }
        setPersenRestore(0);
        formRestore.post('/admin/pengaturan/backup/restore', {
            forceFormData: true,
            preserveScroll: true,
            onProgress: (kemajuan) =>
                setPersenRestore(
                    kemajuan?.percentage != null
                        ? Math.round(kemajuan.percentage)
                        : null,
                ),
            onFinish: () => setPersenRestore(null),
        });
    }

    return (
        <AdminLayout judul="Backup & Restore">
            <Head title="Backup & Restore" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Backup &amp; Restore
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Backup berisi database dan berkas unggahan (foto penduduk,
                foto pengaduan warga, foto inventaris aset desa, konten
                website, dan logo),
                terenkripsi kata sandi pilihan Anda. Berkas
                .env tidak ikut. Versi terpasang: {versi_terpasang}.
            </p>

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}
            <Galat pesan={errors.paket ?? errors.pekerjaan} />

            <nav
                aria-label="Bagian backup dan restore"
                className="mt-5 flex flex-wrap gap-x-1 gap-y-1 border-b border-border"
            >
                {(
                    [
                        { nilai: 'backup', label: 'Backup' },
                        { nilai: 'restore', label: 'Restore' },
                    ] as const
                ).map((item) => (
                    <button
                        key={item.nilai}
                        type="button"
                        aria-current={tab === item.nilai ? 'page' : undefined}
                        onClick={() => pilihTab(item.nilai)}
                        className={cn(
                            'inline-flex min-h-11 items-center border-b-2 px-3 text-sm font-medium transition-colors',
                            tab === item.nilai
                                ? 'border-primary text-foreground'
                                : 'border-transparent text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {item.label}
                    </button>
                ))}
            </nav>

            {tab === 'backup' && (
                <>

            <section
                aria-labelledby="judul-buat"
                className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground"
            >
                <h2 id="judul-buat" className="text-lg font-semibold">
                    Buat backup
                </h2>
                <p className="mt-1 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Server hanya menyimpan {retensi} backup terakhir.
                    Unduh hasilnya dan simpan di luar hosting (komputer
                    atau penyimpanan lain); backup yang hanya ada di
                    server ikut hilang bila hosting bermasalah. Catat kata
                    sandinya — tanpa kata sandi backup tidak dapat
                    dipulihkan.
                </p>
                {pekerjaan ? (
                    <div className="mt-4 max-w-3xl">
                        <p className="text-sm">
                            Backup {pekerjaan.jenis} berjalan:{' '}
                            {persenLokal ?? pekerjaan.persen}%
                        </p>
                        <Galat pesan={galatPotongan ?? undefined} />
                        <div
                            className="mt-2 h-2 overflow-hidden rounded bg-muted"
                            role="progressbar"
                            aria-valuenow={persenLokal ?? pekerjaan.persen}
                            aria-valuemin={0}
                            aria-valuemax={100}
                        >
                            <div
                                className="h-full bg-primary"
                                style={{
                                    width: `${persenLokal ?? pekerjaan.persen}%`,
                                }}
                            />
                        </div>
                        <div className="mt-4">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setKataSandiBerjalan('');
                                    router.delete(
                                        `/admin/pengaturan/backup/${pekerjaan.id}`,
                                        { preserveScroll: true },
                                    );
                                }}
                            >
                                Batalkan backup
                            </Button>
                        </div>
                        {kataSandiBerjalan === '' && (
                            <form
                                className="mt-4 flex flex-wrap items-end gap-3"
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    setKataSandiBerjalan(kataSandiLanjut);
                                }}
                            >
                                <div className="min-w-56 flex-1">
                                    <Label htmlFor="sandi-lanjut">
                                        Kata sandi backup ini
                                    </Label>
                                    <Input
                                        id="sandi-lanjut"
                                        type="password"
                                        autoComplete="new-password"
                                        value={kataSandiLanjut}
                                        onChange={(e) =>
                                            setKataSandiLanjut(e.target.value)
                                        }
                                    />
                                </div>
                                <Button type="submit">
                                    Lanjutkan backup
                                </Button>
                            </form>
                        )}
                    </div>
                ) : (
                    <form
                        onSubmit={buatBackup}
                        className="mt-4 grid items-end gap-4 sm:grid-cols-2"
                    >
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="jenis">Jenis backup</Label>
                            <NativeSelect
                                id="jenis"
                                value={formBuat.data.jenis}
                                onChange={(e) =>
                                    formBuat.setData('jenis', e.target.value)
                                }
                            >
                                <option value="manual">Backup biasa</option>
                                <option value="pengaman">
                                    Backup pengaman (sebelum restore/update)
                                </option>
                            </NativeSelect>
                        </div>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="kata-sandi">Kata sandi backup</Label>
                            <Input
                                id="kata-sandi"
                                type="password"
                                autoComplete="new-password"
                                value={formBuat.data.kata_sandi}
                                onChange={(e) =>
                                    formBuat.setData(
                                        'kata_sandi',
                                        e.target.value,
                                    )
                                }
                            />
                            <Galat pesan={formBuat.errors.kata_sandi} />
                        </div>
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="kata-sandi-konfirmasi">
                                Ulangi kata sandi
                            </Label>
                            <Input
                                id="kata-sandi-konfirmasi"
                                type="password"
                                autoComplete="new-password"
                                value={formBuat.data.kata_sandi_confirmation}
                                onChange={(e) =>
                                    formBuat.setData(
                                        'kata_sandi_confirmation',
                                        e.target.value,
                                    )
                                }
                            />
                        </div>
                        <div>
                            <Button
                                type="submit"
                                disabled={formBuat.processing}
                                className="w-full sm:w-auto"
                            >
                                {formBuat.processing && (
                                    <LoaderCircleIcon
                                        aria-hidden
                                        className="animate-spin"
                                    />
                                )}
                                {formBuat.processing
                                    ? 'Memulai backup…'
                                    : 'Mulai backup'}
                            </Button>
                        </div>
                    </form>
                )}
            </section>

            <section
                aria-labelledby="judul-daftar"
                className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground"
            >
                <h2 id="judul-daftar" className="text-lg font-semibold">
                    Backup di server
                </h2>
                {daftar.length === 0 ? (
                    <p className="mt-2 text-sm text-muted-foreground">
                        Belum ada backup.
                    </p>
                ) : (
                    <ul className="mt-3 divide-y divide-border">
                        {daftar.map((berkas) => (
                            <li
                                key={berkas.nama}
                                className="flex flex-wrap items-center justify-between gap-3 py-3"
                            >
                                <div className="min-w-0">
                                    <p className="break-all font-medium">
                                        {berkas.nama}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {berkas.jenis === 'pengaman'
                                            ? 'Pengaman'
                                            : 'Biasa'}{' '}
                                        · {berkas.dibuat_label} · umur{' '}
                                        {berkas.umur_label} ·{' '}
                                        {formatUkuran(berkas.ukuran)} ·
                                        versi {berkas.versi_app}
                                        {berkas.jenis === 'pengaman' &&
                                            !berkas.dapat_dipilih_pengaman &&
                                            (berkas.umur_label ===
                                            'umur tidak diketahui'
                                                ? ' · tidak bisa dipilih untuk restore/update, umur tidak diketahui'
                                                : ' · tidak bisa dipilih untuk restore/update, sudah lebih dari 24 jam')}
                                    </p>
                                </div>
                                <div className="flex items-center gap-1">
                                <TombolAksiBaris
                                    label={
                                        sandiTerkonfirmasi
                                            ? `Unduh backup ${berkas.nama}`
                                            : `Konfirmasi kata sandi untuk unduh backup ${berkas.nama}`
                                    }
                                    ikon={
                                        sandiTerkonfirmasi
                                            ? DownloadIcon
                                            : LockKeyholeIcon
                                    }
                                    tautanPenuh
                                    href={
                                        sandiTerkonfirmasi
                                            ? `/admin/pengaturan/backup/${berkas.nama}/unduh`
                                            : '/admin/konfirmasi-kata-sandi?tujuan=backup'
                                    }
                                />
                                <TombolAksiBaris
                                    label={`Hapus backup ${berkas.nama}`}
                                    ikon={Trash2Icon}
                                    variant="destructive-outline"
                                    onClick={() => setBerkasHapus(berkas)}
                                />
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

                </>
            )}

            {tab === 'restore' && (
            <section
                aria-labelledby="judul-restore"
                className="mt-6 rounded-lg border border-border bg-card p-4 text-card-foreground"
            >
                <h2 id="judul-restore" className="text-lg font-semibold">
                    Restore dari paket backup
                </h2>
                <p className="mt-1 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                    Restore mengganti seluruh data dan berkas unggahan
                    dengan isi paket, termasuk akun pengguna, dan semua sesi
                    masuk dicabut. Buat backup
                    pengaman terlebih dahulu (di tab Backup, jenis pengaman),
                    lalu pilih di sini. Paket dari versi aplikasi yang
                    lebih baru ditolak.
                </p>
                {!adaPengamanDapatDipilih && (
                    <p
                        role="alert"
                        className="mt-4 rounded-md border border-destructive px-3 py-2 text-sm text-destructive"
                    >
                        {daftarPengaman.length === 0
                            ? 'Belum ada backup pengaman di server, jadi restore belum dapat dijalankan. Buat dulu di tab Backup (jenis pengaman), lalu pilih backup itu di bawah ini.'
                            : 'Backup pengaman yang ada tidak bisa dipilih (sudah berumur lebih dari 24 jam atau umurnya tidak diketahui), jadi restore belum dapat dijalankan. Buat backup pengaman baru di tab Backup, lalu pilih backup itu di bawah ini.'}
                    </p>
                )}
                <form
                    onSubmit={restore}
                    className="mt-4 grid items-end gap-4 sm:grid-cols-2"
                >
                    {daftarGalatRestore.length > 0 &&
                        !formRestore.processing && (
                            <div
                                role="alert"
                                className="rounded-md border border-destructive px-3 py-2 text-sm text-destructive sm:col-span-2"
                            >
                                <p className="font-medium">
                                    Restore belum dijalankan:
                                </p>
                                <ul className="mt-1 list-disc space-y-1 pl-5">
                                    {daftarGalatRestore.map((pesan) => (
                                        <li key={pesan}>{pesan}</li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    {!sandiTerkonfirmasi && (
                        <GerbangKonfirmasiSandi
                            tujuan="backup"
                            aksi="memilih dan mengunggah paket restore"
                            className="sm:col-span-2"
                        />
                    )}
                    <div className="sm:col-span-2">
                        <Label htmlFor="paket-restore">Paket backup (.zip)</Label>
                        <div className="mt-1">
                            <PilihBerkas
                                id="paket-restore"
                                accept=".zip"
                                berkas={formRestore.data.paket}
                                disabled={formRestore.processing || !sandiTerkonfirmasi}
                                teksKosong="Belum ada paket dipilih"
                                onPilih={(berkas) => {
                                    formRestore.setData('paket', berkas);
                                    formRestore.clearErrors('paket');
                                }}
                            />
                        </div>
                        <Galat pesan={formRestore.errors.paket} />
                    </div>
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="sandi-restore">
                            Kata sandi paket
                        </Label>
                        <Input
                            id="sandi-restore"
                            type="password"
                            autoComplete="current-password"
                            value={formRestore.data.kata_sandi}
                            disabled={formRestore.processing || !sandiTerkonfirmasi}
                            onChange={(e) => {
                                formRestore.setData(
                                    'kata_sandi',
                                    e.target.value,
                                );
                                formRestore.clearErrors('kata_sandi');
                            }}
                        />
                        <Galat pesan={formRestore.errors.kata_sandi} />
                    </div>
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="pengaman-restore">
                            Backup pengaman sebelum restore
                        </Label>
                        <NativeSelect
                            id="pengaman-restore"
                            value={formRestore.data.backup_pengaman}
                            disabled={formRestore.processing || !sandiTerkonfirmasi}
                            aria-invalid={
                                !!formRestore.errors.backup_pengaman
                            }
                            onChange={(e) => {
                                formRestore.setData(
                                    'backup_pengaman',
                                    e.target.value,
                                );
                                formRestore.clearErrors('backup_pengaman');
                            }}
                        >
                            <option value="">
                                Pilih backup pengaman (maks. 24 jam)
                            </option>
                            {daftarPengaman.map((berkas) => (
                                <option
                                    key={berkas.nama}
                                    value={berkas.nama}
                                    disabled={!berkas.dapat_dipilih_pengaman}
                                >
                                    {`${berkas.dibuat_label} · umur ${berkas.umur_label} · versi ${berkas.versi_app}${berkas.dapat_dipilih_pengaman ? '' : berkas.umur_label === 'umur tidak diketahui' ? ' · tidak bisa dipilih, umur tidak diketahui' : ' · tidak bisa dipilih, lebih dari 24 jam'}`}
                                </option>
                            ))}
                        </NativeSelect>
                        <p className="text-sm text-muted-foreground">
                            Hanya backup pengaman berumur maksimal 24 jam
                            yang bisa dipilih. Periksa tanggal dan
                            versinya: backup dari versi sebelumnya bukan
                            keadaan aplikasi saat ini.
                        </p>
                        <Galat pesan={formRestore.errors.backup_pengaman} />
                    </div>
                    <div className="flex flex-col gap-2">
                        <Label htmlFor="konfirmasi-restore">
                            Ketik PULIHKAN untuk mengonfirmasi
                        </Label>
                        <Input
                            id="konfirmasi-restore"
                            value={formRestore.data.konfirmasi}
                            disabled={formRestore.processing || !sandiTerkonfirmasi}
                            onChange={(e) => {
                                formRestore.setData(
                                    'konfirmasi',
                                    e.target.value,
                                );
                                formRestore.clearErrors('konfirmasi');
                            }}
                        />
                        <Galat pesan={formRestore.errors.konfirmasi} />
                    </div>
                    {formRestore.processing && (
                        <StatusProses
                            className="sm:col-span-2"
                            tahap={
                                persenRestore !== null && persenRestore < 100
                                    ? `Mengunggah paket backup… ${persenRestore}%`
                                    : 'Paket terunggah. Memulihkan data dan berkas…'
                            }
                            persen={
                                persenRestore !== null && persenRestore < 100
                                    ? persenRestore
                                    : null
                            }
                        />
                    )}
                    <div>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={formRestore.processing || !sandiTerkonfirmasi}
                            className="w-full sm:w-auto"
                        >
                            {formRestore.processing && (
                                <LoaderCircleIcon
                                    aria-hidden
                                    className="animate-spin"
                                />
                            )}
                            {formRestore.processing
                                ? 'Memulihkan…'
                                : 'Restore sekarang'}
                        </Button>
                    </div>
                </form>
            </section>
            )}

            <Dialog
                open={berkasHapus !== null}
                onOpenChange={(buka) => {
                    if (!buka) setBerkasHapus(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus backup ini?</DialogTitle>
                        <DialogDescription>
                            {berkasHapus?.nama} dihapus permanen dari
                            server dan tidak dapat dipulihkan lagi.
                            Pastikan salinannya sudah tersimpan di luar
                            hosting bila masih diperlukan.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setBerkasHapus(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={menghapus}
                            onClick={() => {
                                if (!berkasHapus) return;
                                setMenghapus(true);
                                router.delete(
                                    `/admin/pengaturan/backup/berkas/${berkasHapus.nama}`,
                                    {
                                        preserveScroll: true,
                                        onFinish: () => {
                                            setMenghapus(false);
                                            setBerkasHapus(null);
                                        },
                                    },
                                );
                            }}
                        >
                            {menghapus ? 'Menghapus…' : 'Hapus backup'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
