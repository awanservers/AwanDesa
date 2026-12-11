import { Head, router, useForm, usePage } from '@inertiajs/react';
import { PencilIcon } from 'lucide-react';
import QRCode from 'qrcode';
import { useEffect, useState, type FormEvent } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import { TabMenu, tulisTabKeUrl } from '@/components/tab-menu';
import { Badge } from '@/components/ui/badge';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { formatTanggalWaktu } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface Akun {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    aktif: boolean;
    peran: string | null;
    peran_label: string | null;
    izin: string[];
    izin_efektif: string[];
}

interface GrupIzin {
    modul: string;
    label: string;
    belum_aktif?: boolean;
    khusus_admin?: boolean;
    izin: { nama: string; label: string }[];
}

interface Paket {
    nama: string;
    label: string;
    izin: string[];
}

interface PerangkatTerhubung {
    id: number;
    nama_perangkat: string;
    akun: string;
    username: string | null;
    dibuat_pada: string;
    terakhir_dipakai_pada: string | null;
}

interface AkunProps {
    tab: 'daftar' | 'peran' | 'aplikasi';
    url_dasar: string;
    perangkat_terhubung: PerangkatTerhubung[];
    akun: Akun[];
    katalog: GrupIzin[];
    paket: Paket[];
    peran: { nama: string; label: string }[];
    [key: string]: unknown;
}

interface DataForm {
    name: string;
    username: string;
    email: string;
    password: string;
    peran: string;
    izin: string[];
    aktif: boolean;
}

const formKosong: DataForm = {
    name: '',
    username: '',
    email: '',
    password: '',
    peran: 'operator',
    izin: [],
    aktif: true,
};

export default function Akun() {
    const {
        tab: tabAwal,
        url_dasar,
        perangkat_terhubung,
        akun,
        katalog,
        paket,
        peran,
        flash,
        auth,
    } = usePage<PropsBersama & AkunProps>().props;
    const [tab, setTab] = useState<'daftar' | 'peran' | 'aplikasi'>(tabAwal);
    // QR hubungkan aplikasi hanya berisi URL dasar desa, bukan
    // token/kata sandi (kontrak API Android §2.1).
    const [qrHubungkan, setQrHubungkan] = useState<string | null>(null);
    const [targetPutus, setTargetPutus] =
        useState<PerangkatTerhubung | null>(null);
    const [memutus, setMemutus] = useState(false);

    useEffect(() => {
        let hidup = true;
        QRCode.toDataURL(url_dasar, { width: 320, margin: 1 })
            .then((dataUrl) => {
                if (hidup) setQrHubungkan(dataUrl);
            })
            .catch(() => {
                if (hidup) setQrHubungkan(null);
            });
        return () => {
            hidup = false;
        };
    }, [url_dasar]);

    function putusPerangkat() {
        if (!targetPutus) return;
        setMemutus(true);
        router.delete(`/admin/pengaturan/akun/token/${targetPutus.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetPutus(null);
                toast.success(
                    `Perangkat ${targetPutus.nama_perangkat} berhasil diputus.`,
                );
            },
            onError: () =>
                toast.error('Perangkat tidak dapat diputus. Coba lagi.'),
            onFinish: () => setMemutus(false),
        });
    }
    const [dialogTerbuka, setDialogTerbuka] = useState(false);
    const [sedangDiubah, setSedangDiubah] = useState<Akun | null>(null);
    const form = useForm<DataForm>(formKosong);

    function bukaTambah() {
        setSedangDiubah(null);
        form.setData(formKosong);
        form.clearErrors();
        setDialogTerbuka(true);
    }

    function bukaUbah(item: Akun) {
        setSedangDiubah(item);
        form.setData({
            name: item.name,
            username: item.username ?? '',
            email: item.email ?? '',
            password: '',
            peran: item.peran ?? 'operator',
            izin: item.izin,
            aktif: item.aktif,
        });
        form.clearErrors();
        setDialogTerbuka(true);
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        const pilihan = {
            preserveScroll: true,
            onSuccess: () => {
                setDialogTerbuka(false);
                toast.success(
                    sedangDiubah
                        ? 'Akun berhasil diperbarui.'
                        : 'Akun berhasil dibuat.',
                );
            },
        };
        if (sedangDiubah) {
            form.put(`/admin/pengaturan/akun/${sedangDiubah.id}`, pilihan);
        } else {
            form.post('/admin/pengaturan/akun', pilihan);
        }
    }

    function alihkanIzin(nama: string, dipilih: boolean) {
        form.setData(
            'izin',
            dipilih
                ? [...form.data.izin, nama]
                : form.data.izin.filter((izin) => izin !== nama),
        );
    }

    const paketTerpilih = paket.find((item) => item.nama === form.data.peran);
    // Izin paket dikelompokkan per modul agar tidak tampil
    // "Lihat, Tambah, Lihat, Lihat" tanpa konteks.
    function ringkasIzin(namaIzin: string[]): string {
        return katalog
            .map((grup) => {
                const terpilih = grup.izin.filter((izin) =>
                    namaIzin.includes(izin.nama),
                );
                return terpilih.length === 0
                    ? null
                    : `${grup.label} (${terpilih.map((izin) => izin.label).join(', ')})`;
            })
            .filter(Boolean)
            .join(' · ');
    }
    const jumlahPerPeran = new Map<string, number>();
    for (const item of akun) {
        if (item.peran) {
            jumlahPerPeran.set(
                item.peran,
                (jumlahPerPeran.get(item.peran) ?? 0) + 1,
            );
        }
    }
    const galat = form.errors as Partial<Record<string, string>>;
    // Akun sendiri yang admin (atau admin aktif terakhir) tidak
    // dapat diturunkan perannya/dinonaktifkan; server menegakkan
    // hal yang sama, form mengunci pilihannya sejak awal.
    const akunSendiri =
        sedangDiubah !== null && sedangDiubah.id === auth.user?.id;
    const jumlahAdminAktif = akun.filter(
        (item) => item.peran === 'admin' && item.aktif,
    ).length;
    const peranTerkunci =
        sedangDiubah?.peran === 'admin' &&
        (akunSendiri || (sedangDiubah.aktif && jumlahAdminAktif <= 1));

    return (
        <AdminLayout judul="Akun Pengguna">
            <Head title="Akun Pengguna" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Akun Pengguna
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Buat akun operator, atur peran dan izinnya, atau
                        nonaktifkan akun yang tidak dipakai lagi. Setiap
                        perubahan tercatat di audit log.
                    </p>
                </div>
                {tab === 'daftar' && (
                    <Button type="button" onClick={bukaTambah}>
                        Tambah Akun
                    </Button>
                )}
            </div>

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

            <TabMenu
                label="Bagian akun pengguna"
                aktif={tab}
                onPilih={(tujuan) => {
                    setTab(tujuan as 'daftar' | 'peran' | 'aplikasi');
                    tulisTabKeUrl(tujuan, 'daftar');
                }}
                items={[
                    { nilai: 'daftar', label: 'Daftar Akun', jumlah: akun.length },
                    { nilai: 'peran', label: 'Peran & Izin' },
                    {
                        nilai: 'aplikasi',
                        label: 'Aplikasi HP',
                        jumlah: perangkat_terhubung.length,
                    },
                ]}
            />

            {tab === 'aplikasi' ? (
                <div className="mt-6 flex flex-col gap-6">
                    <section
                        aria-label="Hubungkan aplikasi HP"
                        className="grid gap-5 rounded-lg border border-border bg-card p-5 text-card-foreground sm:grid-cols-[auto_1fr] sm:items-center"
                    >
                        <div className="mx-auto w-fit rounded-lg bg-white p-3">
                            {qrHubungkan ? (
                                <img
                                    src={qrHubungkan}
                                    alt={`QR alamat desa ${url_dasar}`}
                                    className="size-44"
                                />
                            ) : (
                                <div className="flex size-44 items-center justify-center text-sm text-neutral-500">
                                    QR tidak dapat dibuat
                                </div>
                            )}
                        </div>
                        <div>
                            <h2 className="text-lg font-bold">
                                Hubungkan Aplikasi HP
                            </h2>
                            <p className="mt-1 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                                Perangkat desa membuka aplikasi AwanDesa di
                                HP, memindai QR ini, lalu masuk memakai akun
                                masing-masing. QR hanya berisi alamat desa{' '}
                                <span className="font-medium text-foreground">
                                    {url_dasar}
                                </span>{' '}
                                — tidak ada kata sandi atau token di dalamnya,
                                jadi aman dibagikan.
                            </p>
                            <p className="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
                                Bila kamera HP bermasalah, alamat di atas
                                dapat diketik manual di aplikasi.
                            </p>
                        </div>
                    </section>

                    <section aria-label="Perangkat terhubung">
                        <h2 className="text-lg font-bold">
                            Perangkat Terhubung
                        </h2>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            HP yang sedang masuk ke aplikasi. Putus perangkat
                            yang hilang atau tidak dipakai lagi; akunnya
                            tetap dapat masuk kembali dari HP lain.
                        </p>
                        {perangkat_terhubung.length === 0 ? (
                            <p className="mt-3 rounded-lg border border-border bg-muted px-4 py-6 text-center text-sm text-muted-foreground">
                                Belum ada perangkat yang terhubung.
                            </p>
                        ) : (
                            <div className="mt-3 overflow-x-auto rounded-lg border border-border">
                                <Table>
                                    <TableHeader>
                                        <TableRow>
                                            <TableHead>Perangkat</TableHead>
                                            <TableHead>Akun</TableHead>
                                            <TableHead>Terhubung</TableHead>
                                            <TableHead>
                                                Terakhir Dipakai
                                            </TableHead>
                                            <TableHead className="text-right">
                                                Aksi
                                            </TableHead>
                                        </TableRow>
                                    </TableHeader>
                                    <TableBody>
                                        {perangkat_terhubung.map((item) => (
                                            <TableRow key={item.id}>
                                                <TableCell className="font-medium">
                                                    {item.nama_perangkat}
                                                </TableCell>
                                                <TableCell>
                                                    {item.akun}
                                                    {item.username && (
                                                        <span className="block text-sm text-muted-foreground">
                                                            {item.username}
                                                        </span>
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {formatTanggalWaktu(
                                                        item.dibuat_pada,
                                                    )}
                                                </TableCell>
                                                <TableCell>
                                                    {item.terakhir_dipakai_pada
                                                        ? formatTanggalWaktu(
                                                              item.terakhir_dipakai_pada,
                                                          )
                                                        : 'Belum pernah'}
                                                </TableCell>
                                                <TableCell className="text-right">
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() =>
                                                            setTargetPutus(item)
                                                        }
                                                    >
                                                        Putus
                                                    </Button>
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                    </section>
                </div>
            ) : tab === 'peran' ? (
                <div className="mt-6 flex flex-col gap-6">
                    <section aria-label="Paket peran">
                        <h2 className="text-lg font-bold">Paket peran</h2>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Setiap akun memegang satu peran. Paket peran memberi
                            izin bawaan; izin tambahan per akun dipilih saat
                            mengubah akun di tab Daftar Akun. Admin memegang
                            semua izin.
                        </p>
                        <ul className="mt-3 grid gap-3 sm:grid-cols-2">
                            {peran.map((item) => {
                                const paketItem = paket.find(
                                    (p) => p.nama === item.nama,
                                );
                                return (
                                    <li
                                        key={item.nama}
                                        className="rounded-lg border border-border bg-card p-4 text-card-foreground"
                                    >
                                        <p className="font-semibold">
                                            {item.label}
                                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                {jumlahPerPeran.get(item.nama) ?? 0}{' '}
                                                akun
                                            </span>
                                        </p>
                                        <p className="mt-1 text-sm text-muted-foreground">
                                            {item.nama === 'admin'
                                                ? 'Semua izin, termasuk akun, backup, update, dan log aktivitas.'
                                                : paketItem &&
                                                    paketItem.izin.length > 0
                                                  ? ringkasIzin(paketItem.izin)
                                                  : 'Tanpa izin bawaan; izin dipilih satu per satu per akun.'}
                                        </p>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                    <section aria-label="Katalog izin">
                        <h2 className="text-lg font-bold">Katalog izin</h2>
                        <div className="mt-3 grid gap-3 sm:grid-cols-2">
                            {katalog.map((grup) => (
                                <div
                                    key={grup.modul}
                                    className="rounded-lg border border-border bg-card p-4 text-card-foreground"
                                >
                                    <p className="font-semibold">
                                        {grup.label}
                                        {grup.khusus_admin && (
                                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                khusus admin
                                            </span>
                                        )}
                                        {grup.belum_aktif && (
                                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                belum aktif
                                            </span>
                                        )}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {grup.izin
                                            .map((izin) => izin.label)
                                            .join(', ')}
                                    </p>
                                </div>
                            ))}
                        </div>
                    </section>
                </div>
            ) : (
            <div className="mt-6 overflow-x-auto rounded-lg border border-border">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Nama</TableHead>
                            <TableHead>Username</TableHead>
                            <TableHead>Peran</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead className="text-right">Aksi</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {akun.map((item) => (
                            <TableRow key={item.id}>
                                <TableCell className="font-medium">
                                    {item.name}
                                    {item.email && (
                                        <span className="block text-sm font-normal text-muted-foreground">
                                            {item.email}
                                        </span>
                                    )}
                                </TableCell>
                                <TableCell>{item.username ?? '—'}</TableCell>
                                <TableCell>
                                    {item.peran_label ?? 'Tanpa peran'}
                                </TableCell>
                                <TableCell>
                                    <Badge
                                        variant={
                                            item.aktif ? 'sukses' : 'outline'
                                        }
                                    >
                                        {item.aktif ? 'Aktif' : 'Nonaktif'}
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <AksiBaris>
                                        <TombolAksiBaris
                                            label={`Ubah akun ${item.name}`}
                                            ikon={PencilIcon}
                                            onClick={() => bukaUbah(item)}
                                        />
                                    </AksiBaris>
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </Table>
            </div>
            )}

            <Dialog open={dialogTerbuka} onOpenChange={setDialogTerbuka}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>
                            {sedangDiubah ? 'Ubah Akun' : 'Tambah Akun'}
                        </DialogTitle>
                        <DialogDescription>
                            {sedangDiubah
                                ? 'Kosongkan kata sandi bila tidak ingin menggantinya.'
                                : 'Akun baru masuk memakai username dan kata sandi ini.'}
                        </DialogDescription>
                    </DialogHeader>

                    <form
                        onSubmit={kirim}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="name">Nama tampil</Label>
                                <Input
                                    id="name"
                                    value={form.data.name}
                                    onChange={(e) =>
                                        form.setData('name', e.target.value)
                                    }
                                    aria-invalid={Boolean(galat.name)}
                                />
                                {galat.name && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {galat.name}
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="username">Username</Label>
                                <Input
                                    id="username"
                                    autoComplete="off"
                                    value={form.data.username}
                                    onChange={(e) =>
                                        form.setData(
                                            'username',
                                            e.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(galat.username)}
                                />
                                {galat.username && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {galat.username}
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="email">
                                    Email (opsional)
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={form.data.email}
                                    onChange={(e) =>
                                        form.setData('email', e.target.value)
                                    }
                                    aria-invalid={Boolean(galat.email)}
                                />
                                {galat.email && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {galat.email}
                                    </p>
                                )}
                            </div>
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="password">
                                    {sedangDiubah
                                        ? 'Kata sandi baru (opsional)'
                                        : 'Kata sandi'}
                                </Label>
                                <Input
                                    id="password"
                                    type="password"
                                    autoComplete="new-password"
                                    value={form.data.password}
                                    onChange={(e) =>
                                        form.setData(
                                            'password',
                                            e.target.value,
                                        )
                                    }
                                    aria-invalid={Boolean(galat.password)}
                                />
                                {galat.password && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {galat.password}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="peran">Peran</Label>
                            <Select
                                value={form.data.peran}
                                disabled={peranTerkunci}
                                onValueChange={(nilai) =>
                                    form.setData('peran', nilai)
                                }
                            >
                                <SelectTrigger id="peran" className="w-full">
                                    <SelectValue placeholder="Pilih peran" />
                                </SelectTrigger>
                                <SelectContent>
                                    {peran.map((item) => (
                                        <SelectItem
                                            key={item.nama}
                                            value={item.nama}
                                        >
                                            {item.label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            {galat.peran && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {galat.peran}
                                </p>
                            )}
                            {form.data.peran === 'admin' && (
                                <p className="text-sm text-muted-foreground">
                                    Admin memegang semua izin; pilihan izin di
                                    bawah tidak berlaku.
                                </p>
                            )}
                            {peranTerkunci && (
                                <p className="text-sm text-muted-foreground">
                                    {akunSendiri
                                        ? 'Ini akun Anda sendiri: peran dan status aktifnya tidak dapat diubah dari sini agar Anda tidak terkunci di luar.'
                                        : 'Ini admin aktif terakhir: peran dan status aktifnya tidak dapat diubah.'}
                                </p>
                            )}
                            {paketTerpilih && (
                                <p className="text-sm text-muted-foreground">
                                    Paket {paketTerpilih.label} memberi izin:{' '}
                                    {paketTerpilih.izin.join(', ')}. Izin
                                    tambahan dapat dipilih di bawah.
                                </p>
                            )}
                        </div>

                        <fieldset
                            disabled={form.data.peran === 'admin'}
                            className="flex flex-col gap-3"
                        >
                            <legend className="text-sm font-medium">
                                Izin tambahan
                            </legend>
                            {/* Izin khusus admin tidak ditawarkan ke operator. */}
                            {katalog
                                .filter((grup) => !grup.khusus_admin)
                                .map((grup) => (
                                <div key={grup.modul}>
                                    <p className="text-sm font-semibold">
                                        {grup.label}
                                        {grup.belum_aktif && (
                                            <span className="ml-2 font-normal text-muted-foreground">
                                                (belum aktif, disiapkan
                                                untuk fase berikutnya)
                                            </span>
                                        )}
                                    </p>
                                    <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
                                        {grup.izin.map((izin) => (
                                            <label
                                                key={izin.nama}
                                                className="flex min-h-11 items-center gap-2 text-sm"
                                            >
                                                <input
                                                    type="checkbox"
                                                    className="size-5 accent-primary"
                                                    checked={form.data.izin.includes(
                                                        izin.nama,
                                                    )}
                                                    onChange={(e) =>
                                                        alihkanIzin(
                                                            izin.nama,
                                                            e.target.checked,
                                                        )
                                                    }
                                                />
                                                {izin.label}
                                            </label>
                                        ))}
                                    </div>
                                </div>
                                ))}
                        </fieldset>

                        <div className="flex flex-col gap-1">
                            <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                                <input
                                    type="checkbox"
                                    className="size-5 accent-primary"
                                    checked={form.data.aktif}
                                    disabled={peranTerkunci}
                                    onChange={(e) =>
                                        form.setData('aktif', e.target.checked)
                                    }
                                />
                                Akun aktif (dapat masuk)
                            </label>
                            {galat.aktif && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {galat.aktif}
                                </p>
                            )}
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setDialogTerbuka(false)}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Menyimpan…'
                                    : sedangDiubah
                                      ? 'Simpan Perubahan'
                                      : 'Buat Akun'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={targetPutus !== null}
                onOpenChange={(terbuka) => {
                    if (!terbuka) setTargetPutus(null);
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Putus Perangkat?</DialogTitle>
                        <DialogDescription>
                            {targetPutus &&
                                `Perangkat ${targetPutus.nama_perangkat} milik ${targetPutus.akun} akan langsung keluar dari aplikasi dan harus masuk kembali bila ingin dipakai lagi.`}
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setTargetPutus(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={memutus}
                            onClick={putusPerangkat}
                        >
                            {memutus ? 'Memutus…' : 'Putus Perangkat'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
