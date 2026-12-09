import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { toast } from '@/components/ui/toast';
import AdminLayout from '@/layouts/AdminLayout';
import { kunciDrafPengaturan } from '@/lib/draf';
import type { PropsBersama } from '@/types';

interface Pengaturan {
    nama_desa: string | null;
    kecamatan: string | null;
    kabupaten: string | null;
    provinsi: string | null;
    kode_wilayah: string | null;
    alamat: string | null;
    telepon: string | null;
    email: string | null;
    website: string | null;
    nama_kepala_desa: string | null;
    kode_pos: string | null;
    kode_desa_singkat: string | null;
    pola_nomor_surat: string | null;
    logo_url: string | null;
    versi: number;
}

interface DesaProps {
    pengaturan: Pengaturan;
    dapat_ubah: boolean;
    [key: string]: unknown;
}

type KolomTeks =
    | 'nama_desa'
    | 'kecamatan'
    | 'kabupaten'
    | 'provinsi'
    | 'kode_wilayah'
    | 'alamat'
    | 'telepon'
    | 'email'
    | 'website'
    | 'nama_kepala_desa'
    | 'kode_pos'
    | 'kode_desa_singkat'
    | 'pola_nomor_surat';

interface DataForm extends Record<KolomTeks, string> {
    logo: File | null;
    hapus_logo: boolean;
    versi_dasar: number;
}

const BIDANG: {
    kolom: KolomTeks;
    label: string;
    wajib?: boolean;
    type?: string;
    autoComplete?: string;
    inputMode?: 'numeric' | 'text';
    bantuan?: string;
}[] = [
    { kolom: 'nama_desa', label: 'Nama desa', wajib: true },
    { kolom: 'kecamatan', label: 'Kecamatan', wajib: true },
    { kolom: 'kabupaten', label: 'Kabupaten', wajib: true },
    { kolom: 'provinsi', label: 'Provinsi', wajib: true },
    {
        kolom: 'kode_wilayah',
        label: 'Kode wilayah',
        bantuan: 'Kode Kemendagri desa, misalnya 32.01.01.2001.',
    },
    { kolom: 'alamat', label: 'Alamat kantor desa' },
    {
        kolom: 'kode_pos',
        label: 'Kode pos',
        autoComplete: 'postal-code',
        inputMode: 'numeric',
        bantuan: '5 digit angka, tampil di kop surat.',
    },
    { kolom: 'telepon', label: 'Telepon', type: 'tel', autoComplete: 'tel' },
    { kolom: 'email', label: 'Email desa', type: 'email', autoComplete: 'email' },
    {
        kolom: 'website',
        label: 'Website desa',
        type: 'url',
        bantuan: 'Awali dengan https://',
    },
    { kolom: 'nama_kepala_desa', label: 'Nama kepala desa' },
    {
        kolom: 'kode_desa_singkat',
        label: 'Kode desa singkat',
        bantuan:
            'Dipakai pada nomor surat, misalnya Ds-Sukamaju. Kosongkan untuk dibuatkan dari nama desa saat disimpan.',
    },
    {
        kolom: 'pola_nomor_surat',
        label: 'Pola nomor surat',
        bantuan:
            'Penanda yang boleh dipakai: {kode}, {nomor_urut}, {kode_desa}, {bulan_romawi}, {tahun}. Kosongkan untuk pola bawaan.',
    },
];

function dataAwal(pengaturan: Pengaturan): DataForm {
    return {
        nama_desa: pengaturan.nama_desa ?? '',
        kecamatan: pengaturan.kecamatan ?? '',
        kabupaten: pengaturan.kabupaten ?? '',
        provinsi: pengaturan.provinsi ?? '',
        kode_wilayah: pengaturan.kode_wilayah ?? '',
        alamat: pengaturan.alamat ?? '',
        telepon: pengaturan.telepon ?? '',
        email: pengaturan.email ?? '',
        website: pengaturan.website ?? '',
        nama_kepala_desa: pengaturan.nama_kepala_desa ?? '',
        kode_pos: pengaturan.kode_pos ?? '',
        kode_desa_singkat: pengaturan.kode_desa_singkat ?? '',
        pola_nomor_surat: pengaturan.pola_nomor_surat ?? '',
        logo: null,
        hapus_logo: false,
        versi_dasar: pengaturan.versi,
    };
}

/**
 * Validasi isi draf dari localStorage: bentuk, pemilik, versi, dan
 * tipe setiap kolom harus benar. Mengembalikan null bila draf tidak
 * layak dipakai.
 */
function bacaDraf(
    draf: unknown,
    penggunaId: number,
    versi: number,
): Partial<Record<KolomTeks, string>> | null {
    if (typeof draf !== 'object' || draf === null || Array.isArray(draf)) {
        return null;
    }
    const isi = draf as Record<string, unknown>;
    if (isi.pengguna_id !== penggunaId || isi.versi !== versi) {
        return null;
    }
    if (
        typeof isi.data !== 'object' ||
        isi.data === null ||
        Array.isArray(isi.data)
    ) {
        return null;
    }
    const dataMentah = isi.data as Record<string, unknown>;
    const data: Partial<Record<KolomTeks, string>> = {};
    for (const { kolom } of BIDANG) {
        const nilai = dataMentah[kolom];
        if (nilai === undefined) {
            continue;
        }
        if (typeof nilai !== 'string' || nilai.length > 255) {
            return null;
        }
        data[kolom] = nilai;
    }
    return data;
}

export default function Desa() {
    const { pengaturan, dapat_ubah, auth } =
        usePage<PropsBersama & DesaProps>().props;
    const penggunaId = auth.user?.id ?? 0;
    const kunciDraf = kunciDrafPengaturan(penggunaId);
    const form = useForm<DataForm>(dataAwal(pengaturan));
    const [adaDraf, setAdaDraf] = useState(false);
    const [pratinjauLogo, setPratinjauLogo] = useState<string | null>(null);
    const [kunciLogo, setKunciLogo] = useState(0);
    const drafDimuat = useRef(false);
    const galat = form.errors as Partial<Record<string, string>>;

    // Draf lokal sederhana terikat akun pembuatnya: isian teks yang
    // belum disimpan tetap ada bila halaman tertutup. Draf hanya
    // dipakai bila id pengguna dan versi data server sama dengan saat
    // draf dibuat, dan seluruh isinya bertipe benar; selain itu draf
    // dibuang. Mode lihat-saja membersihkan draf akun ini. Berkas
    // logo tidak ikut disimpan di draf.
    useEffect(() => {
        // Kunci lama tanpa id pengguna tidak pernah dipakai lagi.
        window.localStorage.removeItem('awandesa-draf-pengaturan-desa');
        if (!dapat_ubah) {
            window.localStorage.removeItem(kunciDraf);
            drafDimuat.current = true;
            return;
        }
        try {
            const mentah = window.localStorage.getItem(kunciDraf);
            if (mentah) {
                const draf: unknown = JSON.parse(mentah);
                const data = bacaDraf(draf, penggunaId, pengaturan.versi);
                if (data !== null) {
                    form.setData((sebelum) => ({ ...sebelum, ...data }));
                    setAdaDraf(true);
                } else {
                    window.localStorage.removeItem(kunciDraf);
                }
            }
        } catch {
            window.localStorage.removeItem(kunciDraf);
        }
        drafDimuat.current = true;
        // Hanya sekali saat halaman dibuka.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (!dapat_ubah || !drafDimuat.current) {
            return;
        }
        const awal = dataAwal(pengaturan);
        const berubah = BIDANG.some(
            ({ kolom }) => form.data[kolom] !== awal[kolom],
        );
        if (berubah) {
            const data: Partial<Record<KolomTeks, string>> = {};
            for (const { kolom } of BIDANG) {
                data[kolom] = form.data[kolom];
            }
            window.localStorage.setItem(
                kunciDraf,
                JSON.stringify({
                    pengguna_id: penggunaId,
                    versi: pengaturan.versi,
                    data,
                }),
            );
            setAdaDraf(true);
        } else {
            window.localStorage.removeItem(kunciDraf);
            setAdaDraf(false);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [form.data, dapat_ubah, pengaturan.versi, kunciDraf, penggunaId]);

    // Setelah simpan berhasil versi server naik; form berikutnya
    // harus memakai versi terbaru sebagai dasar.
    useEffect(() => {
        form.setData('versi_dasar', pengaturan.versi);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [pengaturan.versi]);

    useEffect(() => {
        if (!form.data.logo) {
            setPratinjauLogo(null);
            return;
        }
        const url = URL.createObjectURL(form.data.logo);
        setPratinjauLogo(url);
        return () => URL.revokeObjectURL(url);
    }, [form.data.logo]);

    function buangDraf() {
        window.localStorage.removeItem(kunciDraf);
        form.setData(dataAwal(pengaturan));
        form.clearErrors();
        setAdaDraf(false);
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        form.post('/pengaturan/desa', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                window.localStorage.removeItem(kunciDraf);
                setAdaDraf(false);
                form.setData((sebelum) => ({
                    ...sebelum,
                    logo: null,
                    hapus_logo: false,
                }));
                setKunciLogo((nilai) => nilai + 1);
                toast.success('Pengaturan desa berhasil disimpan.');
            },
            onError: (galatSimpan) => {
                if (galatSimpan.pengaturan) {
                    toast.error(galatSimpan.pengaturan);
                }
            },
        });
    }

    const logoTampil = form.data.hapus_logo
        ? null
        : (pratinjauLogo ?? pengaturan.logo_url);
    const kontak = [form.data.telepon, form.data.email]
        .filter(Boolean)
        .join(' · ');

    return (
        <AdminLayout judul="Pengaturan Desa">
            <Head title="Pengaturan Desa" />

            <h1 className="text-2xl font-bold tracking-tight sm:text-3xl">
                Pengaturan Desa
            </h1>
            <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                Identitas desa ini dipakai pada kop surat dan website
                publik. Periksa pratinjau kop di samping sebelum menyimpan.
            </p>

            {!dapat_ubah && (
                <p className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm">
                    Akun Anda hanya dapat melihat pengaturan ini. Minta
                    admin memberi izin ubah bila perlu mengubahnya.
                </p>
            )}

            <div className="mt-6 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <form onSubmit={kirim} noValidate>
                    <fieldset
                        disabled={!dapat_ubah || form.processing}
                        className="flex flex-col gap-4"
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            {BIDANG.map((bidang) => (
                                <div
                                    key={bidang.kolom}
                                    className={
                                        bidang.kolom === 'alamat' ||
                                        bidang.kolom === 'pola_nomor_surat'
                                            ? 'flex flex-col gap-2 sm:col-span-2'
                                            : 'flex flex-col gap-2'
                                    }
                                >
                                    <Label htmlFor={bidang.kolom}>
                                        {bidang.label}
                                        {bidang.wajib ? '' : ' (opsional)'}
                                    </Label>
                                    <Input
                                        id={bidang.kolom}
                                        type={bidang.type ?? 'text'}
                                        autoComplete={bidang.autoComplete}
                                        inputMode={bidang.inputMode}
                                        required={bidang.wajib}
                                        value={form.data[bidang.kolom]}
                                        onChange={(e) =>
                                            form.setData(
                                                bidang.kolom,
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            galat[bidang.kolom],
                                        )}
                                        aria-describedby={
                                            galat[bidang.kolom]
                                                ? `galat-${bidang.kolom}`
                                                : bidang.bantuan
                                                  ? `bantuan-${bidang.kolom}`
                                                  : undefined
                                        }
                                    />
                                    {bidang.bantuan && !galat[bidang.kolom] && (
                                        <p
                                            id={`bantuan-${bidang.kolom}`}
                                            className="text-sm text-muted-foreground"
                                        >
                                            {bidang.bantuan}
                                        </p>
                                    )}
                                    {galat[bidang.kolom] && (
                                        <p
                                            id={`galat-${bidang.kolom}`}
                                            role="alert"
                                            className="text-sm text-destructive"
                                        >
                                            {galat[bidang.kolom]}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>

                        <div className="flex flex-col gap-2">
                            <Label htmlFor="logo">Logo desa (opsional)</Label>
                            <Input
                                key={kunciLogo}
                                id="logo"
                                type="file"
                                accept="image/png,image/jpeg,image/webp"
                                onChange={(e) => {
                                    const berkas = e.target.files?.[0] ?? null;
                                    form.setData({
                                        ...form.data,
                                        logo: berkas,
                                        hapus_logo: berkas
                                            ? false
                                            : form.data.hapus_logo,
                                    });
                                }}
                                aria-invalid={Boolean(galat.logo)}
                                aria-describedby={
                                    galat.logo ? 'galat-logo' : 'bantuan-logo'
                                }
                            />
                            <p
                                id="bantuan-logo"
                                className="text-sm text-muted-foreground"
                            >
                                Format PNG, JPG, atau WebP, maksimal 2 MB.
                                Logo baru menggantikan logo lama.
                            </p>
                            {galat.logo && (
                                <p
                                    id="galat-logo"
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {galat.logo}
                                </p>
                            )}
                            {pengaturan.logo_url && (
                                <label className="flex min-h-11 items-center gap-3 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        className="size-5 accent-primary"
                                        checked={form.data.hapus_logo}
                                        onChange={(e) =>
                                            form.setData({
                                                ...form.data,
                                                hapus_logo: e.target.checked,
                                                logo: e.target.checked
                                                    ? null
                                                    : form.data.logo,
                                            })
                                        }
                                    />
                                    Hapus logo saat ini
                                </label>
                            )}
                        </div>

                        {dapat_ubah && (
                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'Menyimpan…'
                                        : 'Simpan Pengaturan'}
                                </Button>
                                {adaDraf && (
                                    <>
                                        <p className="text-sm text-muted-foreground">
                                            Draf tersimpan di perangkat ini.
                                        </p>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={buangDraf}
                                        >
                                            Buang Draf
                                        </Button>
                                    </>
                                )}
                            </div>
                        )}
                    </fieldset>
                </form>

                {/* Pratinjau kop surat: alasan form ini ada, terlihat
                    langsung saat identitas diubah. */}
                <section
                    aria-label="Pratinjau kop surat"
                    className="rounded-lg border border-border bg-card p-5 text-card-foreground lg:sticky lg:top-24"
                >
                    <h2 className="text-sm font-semibold text-muted-foreground">
                        Pratinjau kop surat
                    </h2>
                    <div className="mt-4 flex items-start gap-4 border-b-2 border-foreground pb-4">
                        {logoTampil ? (
                            <img
                                src={logoTampil}
                                alt={`Logo Desa ${form.data.nama_desa || ''}`.trim()}
                                width={72}
                                height={72}
                                className="size-[72px] shrink-0 object-contain"
                            />
                        ) : (
                            <div className="flex size-[72px] shrink-0 items-center justify-center rounded-md border border-dashed border-border px-1 text-center text-xs text-muted-foreground">
                                Belum ada logo
                            </div>
                        )}
                        <div className="min-w-0 text-center">
                            {form.data.kabupaten && (
                                <p className="font-semibold tracking-wide uppercase">
                                    Pemerintah Kabupaten {form.data.kabupaten}
                                </p>
                            )}
                            {form.data.kecamatan && (
                                <p className="font-semibold tracking-wide uppercase">
                                    Kecamatan {form.data.kecamatan}
                                </p>
                            )}
                            <p className="text-lg font-bold tracking-wide uppercase">
                                {form.data.nama_desa
                                    ? `Desa ${form.data.nama_desa}`
                                    : 'Nama desa belum diisi'}
                            </p>
                            {(form.data.alamat || form.data.kode_pos) && (
                                <p className="text-sm text-muted-foreground">
                                    {[
                                        form.data.alamat,
                                        form.data.kode_pos &&
                                            `Kode Pos ${form.data.kode_pos}`,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </p>
                            )}
                            {kontak && (
                                <p className="text-sm text-muted-foreground">
                                    {kontak}
                                </p>
                            )}
                        </div>
                    </div>
                    <dl className="mt-4 flex flex-col gap-2 text-sm">
                        <div className="flex justify-between gap-4">
                            <dt className="text-muted-foreground">Provinsi</dt>
                            <dd className="text-right font-medium">
                                {form.data.provinsi || 'Belum diisi'}
                            </dd>
                        </div>
                        <div className="flex justify-between gap-4">
                            <dt className="text-muted-foreground">
                                Kode wilayah
                            </dt>
                            <dd className="text-right font-medium">
                                {form.data.kode_wilayah || 'Belum diisi'}
                            </dd>
                        </div>
                        <div className="flex justify-between gap-4">
                            <dt className="text-muted-foreground">
                                Kode desa singkat
                            </dt>
                            <dd className="text-right font-medium">
                                {form.data.kode_desa_singkat ||
                                    'Dibuatkan saat disimpan'}
                            </dd>
                        </div>
                        <div className="flex justify-between gap-4">
                            <dt className="text-muted-foreground">
                                Kepala desa
                            </dt>
                            <dd className="text-right font-medium">
                                {form.data.nama_kepala_desa || 'Belum diisi'}
                            </dd>
                        </div>
                    </dl>
                </section>
            </div>
        </AdminLayout>
    );
}
