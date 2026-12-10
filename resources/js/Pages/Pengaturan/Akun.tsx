import { Head, useForm, usePage } from '@inertiajs/react';
import { PencilIcon } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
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

interface AkunProps {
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
    const { akun, katalog, paket, peran, flash } =
        usePage<PropsBersama & AkunProps>().props;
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
    const galat = form.errors as Partial<Record<string, string>>;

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
                <Button type="button" onClick={bukaTambah}>
                    Tambah Akun
                </Button>
            </div>

            {flash.status && (
                <p
                    role="status"
                    className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm"
                >
                    {flash.status}
                </p>
            )}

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

                        <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                            <input
                                type="checkbox"
                                className="size-5 accent-primary"
                                checked={form.data.aktif}
                                onChange={(e) =>
                                    form.setData('aktif', e.target.checked)
                                }
                            />
                            Akun aktif (dapat masuk)
                        </label>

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
        </AdminLayout>
    );
}
