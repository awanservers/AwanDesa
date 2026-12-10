import { Head, router, useForm, usePage } from '@inertiajs/react';
import { PencilIcon, Trash2Icon } from 'lucide-react';
import { useState, type FormEvent } from 'react';

import { AksiBaris, TombolAksiBaris } from '@/components/aksi-baris';
import { TabMenu, tulisTabKeUrl } from '@/components/tab-menu';
import { Button } from '@/components/ui/button';
import { DataState } from '@/components/ui/data-state';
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
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import type { PropsBersama } from '@/types';

interface Rt {
    id: number;
    rw_id: number;
    nama: string;
}

interface Rw {
    id: number;
    dusun_id: number;
    nama: string;
    rt: Rt[];
}

interface Dusun {
    id: number;
    nama: string;
    rw: Rw[];
}

interface WilayahProps {
    tab: Jenis;
    dusun: Dusun[];
    izin: { tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

type Jenis = 'dusun' | 'rw' | 'rt';

const LABEL: Record<Jenis, string> = { dusun: 'Dusun', rw: 'RW', rt: 'RT' };

interface TargetForm {
    jenis: Jenis;
    id: number | null;
    indukId: number | null;
}

interface TargetHapus {
    jenis: Jenis;
    id: number;
    label: string;
}

export default function Index() {
    const { tab: tabAwal, dusun, izin } =
        usePage<PropsBersama & WilayahProps>().props;
    const [tab, setTab] = useState<Jenis>(tabAwal);
    const [targetForm, setTargetForm] = useState<TargetForm | null>(null);
    const [targetHapus, setTargetHapus] = useState<TargetHapus | null>(null);
    const [menghapus, setMenghapus] = useState(false);
    const form = useForm({ nama: '', induk_id: '' });
    const galat = form.errors as Partial<Record<string, string>>;

    const semuaRw = dusun.flatMap((item) =>
        item.rw.map((rw) => ({ ...rw, namaDusun: item.nama })),
    );

    function bukaTambah(jenis: Jenis, indukId: number | null) {
        setTargetForm({ jenis, id: null, indukId });
        form.setData({
            nama: '',
            induk_id: indukId === null ? '' : String(indukId),
        });
        form.clearErrors();
    }

    function bukaUbah(
        jenis: Jenis,
        id: number,
        nama: string,
        indukId: number | null,
    ) {
        setTargetForm({ jenis, id, indukId });
        form.setData({
            nama,
            induk_id: indukId === null ? '' : String(indukId),
        });
        form.clearErrors();
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        if (!targetForm) {
            return;
        }
        const { jenis, id } = targetForm;
        const data: Record<string, string> = { nama: form.data.nama };
        if (jenis === 'rw') {
            data.dusun_id = form.data.induk_id;
        }
        if (jenis === 'rt') {
            data.rw_id = form.data.induk_id;
        }
        // Galat induk dari server memakai nama kolomnya; tampilkan di
        // bawah pilihan induk.
        const pilihan = {
            preserveScroll: true,
            onSuccess: () => {
                setTargetForm(null);
                toast.success(
                    id === null
                        ? `${LABEL[jenis]} berhasil ditambahkan.`
                        : `${LABEL[jenis]} berhasil diperbarui.`,
                );
            },
        };
        if (id === null) {
            form.transform(() => data);
            form.post(`/admin/wilayah/${jenis}`, pilihan);
        } else {
            form.transform(() => data);
            form.put(`/admin/wilayah/${jenis}/${id}`, pilihan);
        }
    }

    function hapus() {
        if (!targetHapus) {
            return;
        }
        setMenghapus(true);
        router.delete(`/admin/wilayah/${targetHapus.jenis}/${targetHapus.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setTargetHapus(null);
                toast.success(`${targetHapus.label} berhasil dihapus.`);
            },
            onError: (galatHapus) => {
                toast.error(
                    galatHapus.wilayah ??
                        `${targetHapus.label} tidak dapat dihapus.`,
                );
            },
            onFinish: () => setMenghapus(false),
        });
    }

    function tombolAksi(
        jenis: Jenis,
        id: number,
        nama: string,
        indukId: number | null,
        labelHapus: string,
    ) {
        return (
            <AksiBaris className="shrink-0">
                {izin.ubah && (
                    <TombolAksiBaris
                        label={`Ubah ${labelHapus}`}
                        ikon={PencilIcon}
                        onClick={() => bukaUbah(jenis, id, nama, indukId)}
                    />
                )}
                {izin.hapus && (
                    <TombolAksiBaris
                        label={`Hapus ${labelHapus}`}
                        ikon={Trash2Icon}
                        variant="destructive-outline"
                        onClick={() =>
                            setTargetHapus({ jenis, id, label: labelHapus })
                        }
                    />
                )}
            </AksiBaris>
        );
    }

    const galatInduk =
        galat.dusun_id ?? galat.rw_id ?? galat.induk_id;

    const jumlahRw = dusun.reduce((total, item) => total + item.rw.length, 0);
    const jumlahRt = dusun.reduce(
        (total, item) =>
            total + item.rw.reduce((sub, rw) => sub + rw.rt.length, 0),
        0,
    );

    function pilihTab(tujuan: string) {
        setTab(tujuan as Jenis);
        tulisTabKeUrl(tujuan, 'dusun');
    }

    return (
        <AdminLayout judul="Wilayah">
            <Head title="Wilayah" />

            <div className="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                        Wilayah
                    </h1>
                    <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                        Dusun, RW, dan RT desa. Wilayah yang masih memiliki
                        data di bawahnya tidak dapat dihapus.
                    </p>
                </div>
                {izin.tambah && dusun.length > 0 && (
                    <Button
                        type="button"
                        onClick={() => bukaTambah('dusun', null)}
                    >
                        Tambah Dusun
                    </Button>
                )}
            </div>

            <TabMenu
                label="Tingkat wilayah"
                aktif={tab}
                onPilih={pilihTab}
                items={[
                    { nilai: 'dusun', label: 'Dusun', jumlah: dusun.length },
                    { nilai: 'rw', label: 'RW', jumlah: jumlahRw },
                    { nilai: 'rt', label: 'RT', jumlah: jumlahRt },
                ]}
            />

            {dusun.length === 0 ? (
                <div className="mt-6 rounded-lg border border-border">
                    <DataState
                        keadaan="kosong"
                        judul="Belum ada dusun"
                        keterangan={
                            izin.tambah
                                ? 'Tambahkan dusun pertama, lalu RW dan RT di bawahnya.'
                                : 'Wilayah belum diisi. Minta admin atau operator berizin tambah untuk mengisinya.'
                        }
                        aksi={
                            izin.tambah ? (
                                <Button
                                    type="button"
                                    onClick={() => bukaTambah('dusun', null)}
                                >
                                    Tambah Dusun
                                </Button>
                            ) : undefined
                        }
                    />
                </div>
            ) : tab === 'dusun' ? (
                <div className="mt-6 flex flex-col gap-4">
                    {dusun.map((item) => {
                        const rtDusun = item.rw.reduce(
                            (total, rw) => total + rw.rt.length,
                            0,
                        );
                        return (
                            <section
                                key={item.id}
                                aria-label={`Dusun ${item.nama}`}
                                className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-4 py-3 text-card-foreground"
                            >
                                <div className="min-w-0">
                                    <h2 className="truncate text-lg font-bold">
                                        Dusun {item.nama}
                                    </h2>
                                    <p className="text-sm text-muted-foreground">
                                        {item.rw.length} RW, {rtDusun} RT
                                    </p>
                                </div>
                                <div className="flex flex-wrap items-center gap-1">
                                    {izin.tambah && (
                                        <Button
                                            type="button"
                                            variant="secondary"
                                            size="sm"
                                            onClick={() =>
                                                bukaTambah('rw', item.id)
                                            }
                                        >
                                            Tambah RW
                                        </Button>
                                    )}
                                    {tombolAksi(
                                        'dusun',
                                        item.id,
                                        item.nama,
                                        null,
                                        `Dusun ${item.nama}`,
                                    )}
                                </div>
                            </section>
                        );
                    })}
                </div>
            ) : tab === 'rw' ? (
                <div className="mt-6 flex flex-col gap-6">
                    {dusun.map((item) => (
                        <section
                            key={item.id}
                            aria-label={`RW di Dusun ${item.nama}`}
                        >
                            <h2 className="text-base font-bold">
                                Dusun {item.nama}
                                <span className="ml-2 text-sm font-normal text-muted-foreground">
                                    {item.rw.length} RW
                                </span>
                            </h2>
                            {item.rw.length === 0 ? (
                                <p className="mt-2 text-sm text-muted-foreground">
                                    Belum ada RW di dusun ini.
                                </p>
                            ) : (
                                <ul className="mt-2 divide-y divide-border rounded-lg border border-border bg-card text-card-foreground">
                                    {item.rw.map((rw) => (
                                        <li
                                            key={rw.id}
                                            className="flex flex-wrap items-center justify-between gap-2 px-4 py-2"
                                        >
                                            <span className="font-semibold">
                                                RW {rw.nama}
                                                <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                    {rw.rt.length} RT · Dusun{' '}
                                                    {item.nama}
                                                </span>
                                            </span>
                                            <span className="flex flex-wrap items-center gap-1">
                                                {izin.tambah && (
                                                    <Button
                                                        type="button"
                                                        variant="secondary"
                                                        size="sm"
                                                        onClick={() =>
                                                            bukaTambah(
                                                                'rt',
                                                                rw.id,
                                                            )
                                                        }
                                                    >
                                                        Tambah RT
                                                    </Button>
                                                )}
                                                {tombolAksi(
                                                    'rw',
                                                    rw.id,
                                                    rw.nama,
                                                    item.id,
                                                    `RW ${rw.nama}`,
                                                )}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    ))}
                </div>
            ) : (
                <div className="mt-6 flex flex-col gap-6">
                    {dusun.map((item) => (
                        <section
                            key={item.id}
                            aria-label={`RT di Dusun ${item.nama}`}
                            className="flex flex-col gap-4"
                        >
                            <h2 className="text-base font-bold">
                                Dusun {item.nama}
                            </h2>
                            {item.rw.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada RW di dusun ini, jadi belum ada
                                    RT.
                                </p>
                            ) : (
                                item.rw.map((rw) => (
                                    <div key={rw.id}>
                                        <h3 className="text-sm font-semibold text-muted-foreground">
                                            RW {rw.nama} · Dusun {item.nama}
                                            <span className="ml-2 font-normal">
                                                {rw.rt.length} RT
                                            </span>
                                        </h3>
                                        {rw.rt.length === 0 ? (
                                            <p className="mt-1 text-sm text-muted-foreground">
                                                Belum ada RT di RW ini.
                                            </p>
                                        ) : (
                                            <ul className="mt-2 divide-y divide-border rounded-lg border border-border bg-card text-card-foreground">
                                                {rw.rt.map((rt) => (
                                                    <li
                                                        key={rt.id}
                                                        className="flex flex-wrap items-center justify-between gap-2 px-4 py-1"
                                                    >
                                                        <span className="font-medium">
                                                            RT {rt.nama}
                                                            <span className="ml-2 text-sm font-normal text-muted-foreground">
                                                                RW {rw.nama},
                                                                Dusun {item.nama}
                                                            </span>
                                                        </span>
                                                        {tombolAksi(
                                                            'rt',
                                                            rt.id,
                                                            rt.nama,
                                                            rw.id,
                                                            `RT ${rt.nama}`,
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                ))
                            )}
                        </section>
                    ))}
                </div>
            )}

            <Dialog
                open={targetForm !== null}
                onOpenChange={(terbuka) => {
                    if (!terbuka) {
                        setTargetForm(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            {targetForm?.id === null ? 'Tambah' : 'Ubah'}{' '}
                            {targetForm ? LABEL[targetForm.jenis] : ''}
                        </DialogTitle>
                        <DialogDescription>
                            Nama harus berbeda dari nama lain pada induk yang
                            sama.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={kirim}
                        className="flex flex-col gap-4"
                        noValidate
                    >
                        {targetForm && targetForm.jenis !== 'dusun' && (
                            <div className="flex flex-col gap-2">
                                <Label htmlFor="induk">
                                    {targetForm.jenis === 'rw'
                                        ? 'Dusun'
                                        : 'RW'}
                                </Label>
                                <Select
                                    value={form.data.induk_id}
                                    onValueChange={(nilai) =>
                                        form.setData('induk_id', nilai)
                                    }
                                >
                                    <SelectTrigger
                                        id="induk"
                                        className="w-full"
                                        aria-invalid={Boolean(galatInduk)}
                                    >
                                        <SelectValue
                                            placeholder={
                                                targetForm.jenis === 'rw'
                                                    ? 'Pilih dusun'
                                                    : 'Pilih RW'
                                            }
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {targetForm.jenis === 'rw'
                                            ? dusun.map((item) => (
                                                  <SelectItem
                                                      key={item.id}
                                                      value={String(item.id)}
                                                  >
                                                      Dusun {item.nama}
                                                  </SelectItem>
                                              ))
                                            : semuaRw.map((rw) => (
                                                  <SelectItem
                                                      key={rw.id}
                                                      value={String(rw.id)}
                                                  >
                                                      RW {rw.nama}, Dusun{' '}
                                                      {rw.namaDusun}
                                                  </SelectItem>
                                              ))}
                                    </SelectContent>
                                </Select>
                                {galatInduk && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {galatInduk}
                                    </p>
                                )}
                            </div>
                        )}
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="nama">
                                Nama{' '}
                                {targetForm ? LABEL[targetForm.jenis] : ''}
                            </Label>
                            <Input
                                id="nama"
                                autoFocus
                                value={form.data.nama}
                                onChange={(e) =>
                                    form.setData('nama', e.target.value)
                                }
                                aria-invalid={Boolean(galat.nama)}
                                aria-describedby={
                                    galat.nama ? 'galat-nama' : undefined
                                }
                            />
                            {galat.nama && (
                                <p
                                    id="galat-nama"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {galat.nama}
                                </p>
                            )}
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setTargetForm(null)}
                            >
                                Batal
                            </Button>
                            <Button type="submit" disabled={form.processing}>
                                {form.processing
                                    ? 'Menyimpan…'
                                    : targetForm?.id === null
                                      ? 'Tambah'
                                      : 'Simpan Perubahan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={targetHapus !== null}
                onOpenChange={(terbuka) => {
                    if (!terbuka) {
                        setTargetHapus(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Hapus {targetHapus?.label}?</DialogTitle>
                        <DialogDescription>
                            Penghapusan ditolak bila wilayah ini masih
                            memiliki data di bawahnya. Tindakan ini tercatat
                            di audit log.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setTargetHapus(null)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="destructive"
                            disabled={menghapus}
                            onClick={hapus}
                        >
                            {menghapus ? 'Menghapus…' : 'Hapus'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}
