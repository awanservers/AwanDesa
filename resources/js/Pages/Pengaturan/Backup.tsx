import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface BerkasBackup {
    nama: string;
    jenis: 'manual' | 'pengaman';
    dibuat: string;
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
    daftar: BerkasBackup[];
    pekerjaan: Pekerjaan | null;
    retensi: number;
    versi_terpasang: string;
    errors: Record<string, string>;
    [key: string]: unknown;
}

function formatUkuran(byte: number): string {
    if (byte >= 1048576) {
        return `${(byte / 1048576).toFixed(1)} MB`;
    }
    return `${Math.max(1, Math.round(byte / 1024))} KB`;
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
    const { daftar, pekerjaan, retensi, versi_terpasang, flash, errors } =
        usePage<PropsBersama & BackupProps>().props;
    // Kata sandi hanya hidup di memori halaman ini selama backup
    // berjalan; server tidak menyimpannya.
    const [kataSandiBerjalan, setKataSandiBerjalan] = useState('');
    const [kataSandiLanjut, setKataSandiLanjut] = useState('');
    const potonganDikirim = useRef<string | null>(null);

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

    // Tanpa queue worker: halaman memanggil endpoint potongan berantai
    // sampai backup selesai.
    useEffect(() => {
        if (!pekerjaan || kataSandiBerjalan === '') {
            return;
        }
        const kunci = `${pekerjaan.id}-${pekerjaan.persen}`;
        if (potonganDikirim.current === kunci) {
            return;
        }
        potonganDikirim.current = kunci;
        router.post(
            `/pengaturan/backup/${pekerjaan.id}/potongan`,
            { kata_sandi: kataSandiBerjalan },
            {
                preserveScroll: true,
                preserveState: true,
                onFinish: () => {
                    potonganDikirim.current = null;
                },
            },
        );
    }, [pekerjaan, kataSandiBerjalan]);

    function buatBackup(event: FormEvent) {
        event.preventDefault();
        setKataSandiBerjalan(formBuat.data.kata_sandi);
        formBuat.post('/pengaturan/backup', { preserveScroll: true });
    }

    function restore(event: FormEvent) {
        event.preventDefault();
        formRestore.post('/pengaturan/backup/restore', {
            forceFormData: true,
            preserveScroll: true,
        });
    }

    const daftarPengaman = daftar.filter((b) => b.jenis === 'pengaman');

    return (
        <AdminLayout judul="Backup & Restore">
            <Head title="Backup & Restore" />
            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Backup &amp; Restore
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Backup berisi database dan berkas unggahan (foto penduduk
                dan logo), terenkripsi kata sandi pilihan Anda. Berkas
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
                    <div className="mt-4 max-w-xl">
                        <p className="text-sm">
                            Backup {pekerjaan.jenis} berjalan:{' '}
                            {pekerjaan.persen}%
                        </p>
                        <div
                            className="mt-2 h-2 overflow-hidden rounded bg-muted"
                            role="progressbar"
                            aria-valuenow={pekerjaan.persen}
                            aria-valuemin={0}
                            aria-valuemax={100}
                        >
                            <div
                                className="h-full bg-primary"
                                style={{ width: `${pekerjaan.persen}%` }}
                            />
                        </div>
                        <div className="mt-4">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => {
                                    setKataSandiBerjalan('');
                                    router.delete(
                                        `/pengaturan/backup/${pekerjaan.id}`,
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
                        className="mt-4 grid max-w-xl gap-4"
                    >
                        <div>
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
                        <div>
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
                        <div>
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
                            >
                                Mulai backup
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
                                        ·{' '}
                                        {new Date(
                                            berkas.dibuat,
                                        ).toLocaleString('id-ID')}{' '}
                                        · {formatUkuran(berkas.ukuran)} ·
                                        versi {berkas.versi_app}
                                    </p>
                                </div>
                                <a
                                    href={`/pengaturan/backup/${berkas.nama}/unduh`}
                                    className="inline-flex min-h-11 items-center rounded-md border border-input bg-background px-3 text-sm font-medium hover:bg-accent"
                                >
                                    Unduh
                                </a>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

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
                    pengaman terlebih dahulu (di atas, jenis pengaman),
                    lalu pilih di sini. Paket dari versi aplikasi yang
                    lebih baru ditolak.
                </p>
                <form
                    onSubmit={restore}
                    className="mt-4 grid max-w-xl gap-4"
                >
                    <div>
                        <Label htmlFor="paket-restore">Paket backup (.zip)</Label>
                        <Input
                            id="paket-restore"
                            type="file"
                            accept=".zip"
                            onChange={(e) =>
                                formRestore.setData(
                                    'paket',
                                    e.target.files?.[0] ?? null,
                                )
                            }
                        />
                        <Galat pesan={formRestore.errors.paket} />
                    </div>
                    <div>
                        <Label htmlFor="sandi-restore">
                            Kata sandi paket
                        </Label>
                        <Input
                            id="sandi-restore"
                            type="password"
                            autoComplete="current-password"
                            value={formRestore.data.kata_sandi}
                            onChange={(e) =>
                                formRestore.setData(
                                    'kata_sandi',
                                    e.target.value,
                                )
                            }
                        />
                        <Galat pesan={formRestore.errors.kata_sandi} />
                    </div>
                    <div>
                        <Label htmlFor="pengaman-restore">
                            Backup pengaman keadaan saat ini
                        </Label>
                        <NativeSelect
                            id="pengaman-restore"
                            value={formRestore.data.backup_pengaman}
                            onChange={(e) =>
                                formRestore.setData(
                                    'backup_pengaman',
                                    e.target.value,
                                )
                            }
                        >
                            <option value="">
                                Pilih backup pengaman (maks. 24 jam)
                            </option>
                            {daftarPengaman.map((berkas) => (
                                <option key={berkas.nama} value={berkas.nama}>
                                    {berkas.nama}
                                </option>
                            ))}
                        </NativeSelect>
                        <Galat pesan={formRestore.errors.backup_pengaman} />
                    </div>
                    <div>
                        <Label htmlFor="konfirmasi-restore">
                            Ketik PULIHKAN untuk mengonfirmasi
                        </Label>
                        <Input
                            id="konfirmasi-restore"
                            value={formRestore.data.konfirmasi}
                            onChange={(e) =>
                                formRestore.setData(
                                    'konfirmasi',
                                    e.target.value,
                                )
                            }
                        />
                        <Galat pesan={formRestore.errors.konfirmasi} />
                    </div>
                    <div>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={formRestore.processing}
                        >
                            Restore sekarang
                        </Button>
                    </div>
                </form>
            </section>
        </AdminLayout>
    );
}
