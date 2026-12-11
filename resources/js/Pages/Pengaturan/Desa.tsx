import { Head, useForm, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';

import KopSurat from '@/Components/KopSurat';
import { PilihBerkas } from '@/components/pilih-berkas';
import { TabMenu, tulisTabKeUrl } from '@/components/tab-menu';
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
    jam_layanan: string | null;
    website: string | null;
    nama_kepala_desa: string | null;
    kode_pos: string | null;
    kode_desa_singkat: string | null;
    pola_nomor_surat: string | null;
    turnstile_site_key: string | null;
    turnstile_secret_terisi: boolean;
    logo_url: string | null;
    versi: number;
}

interface DesaProps {
    pengaturan: Pengaturan;
    dapat_ubah: boolean;
    tab: TabDesa;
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
    | 'jam_layanan'
    | 'website'
    | 'nama_kepala_desa'
    | 'kode_pos'
    | 'kode_desa_singkat'
    | 'pola_nomor_surat';

type TabDesa = 'identitas' | 'kop' | 'keamanan' | 'publik';

const TAB_DESA: { nilai: TabDesa; label: string }[] = [
    { nilai: 'identitas', label: 'Identitas' },
    { nilai: 'kop', label: 'Kop Surat' },
    { nilai: 'keamanan', label: 'Keamanan' },
    { nilai: 'publik', label: 'Publik' },
];

/** Tab tiap kolom: satu form, isian berpindah tab tidak hilang. */
const TAB_KOLOM: Record<KolomTeks, TabDesa> = {
    nama_desa: 'identitas',
    kecamatan: 'identitas',
    kabupaten: 'identitas',
    provinsi: 'identitas',
    kode_wilayah: 'identitas',
    alamat: 'identitas',
    telepon: 'identitas',
    email: 'identitas',
    nama_kepala_desa: 'identitas',
    kode_pos: 'identitas',
    kode_desa_singkat: 'kop',
    pola_nomor_surat: 'kop',
    jam_layanan: 'publik',
    website: 'publik',
};

interface DataForm extends Record<KolomTeks, string> {
    // Captcha Turnstile di luar BIDANG agar secret tidak pernah masuk
    // draf localStorage. Secret selalu mulai kosong: kosong berarti
    // tidak diubah, site key dikosongkan berarti captcha dimatikan.
    turnstile_site_key: string;
    turnstile_secret_key: string;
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
        bantuan: 'Misalnya 32.01.01.2001.',
    },
    { kolom: 'alamat', label: 'Alamat kantor desa' },
    {
        kolom: 'kode_pos',
        label: 'Kode pos',
        autoComplete: 'postal-code',
        inputMode: 'numeric',
        bantuan: '5 digit, tampil di kop.',
    },
    { kolom: 'telepon', label: 'Telepon', type: 'tel', autoComplete: 'tel' },
    { kolom: 'email', label: 'Email desa', type: 'email', autoComplete: 'email' },
    {
        kolom: 'jam_layanan',
        label: 'Jam layanan kantor desa',
        bantuan: 'Misalnya Senin-Jumat, 08.00-15.00 WIB.',
    },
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
            'Misalnya Ds-Sukamaju. Kosongkan untuk dibuatkan otomatis.',
    },
    {
        kolom: 'pola_nomor_surat',
        label: 'Pola nomor surat',
        bantuan:
            'Wajib {kode}, {nomor_urut}, {tahun}. Boleh juga {kode_desa}, {bulan_romawi}. Kosong = pola bawaan.',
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
        jam_layanan: pengaturan.jam_layanan ?? '',
        website: pengaturan.website ?? '',
        nama_kepala_desa: pengaturan.nama_kepala_desa ?? '',
        kode_pos: pengaturan.kode_pos ?? '',
        kode_desa_singkat: pengaturan.kode_desa_singkat ?? '',
        pola_nomor_surat: pengaturan.pola_nomor_surat ?? '',
        turnstile_site_key: pengaturan.turnstile_site_key ?? '',
        turnstile_secret_key: '',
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

/**
 * Pola website yang sama dengan aturan server `url:http,https`:
 * skema http/https, host boleh tanpa titik (mis. localhost) atau
 * alamat IP, tanpa spasi di path/query. Server tetap memvalidasi
 * ulang dengan aturan yang sama saat simpan.
 */
const POLA_WEBSITE =
    /^https?:\/\/(?:[^\s/@]+@)?(?:\[[0-9a-fA-F:]+\]|(?:[\p{L}\p{N}\p{S}\p{M}_-]+\.)*[\p{L}\p{N}\p{M}_-]+\.?)(?::[0-9]+)?(?:\/[^\s]*)?$/u;

/**
 * Validasi sebaris sebelum simpan untuk kolom yang paling sering
 * salah ketik. Pesannya sama dengan pesan server; server tetap
 * memvalidasi ulang saat simpan. Draf tidak dibuang oleh galat ini.
 */
function validasiSebaris(
    data: DataForm,
): Partial<Record<KolomTeks, string>> {
    const galat: Partial<Record<KolomTeks, string>> = {};
    if (data.nama_desa.trim() === '') {
        galat.nama_desa = 'Nama desa wajib diisi.';
    }
    if (data.kecamatan.trim() === '') {
        galat.kecamatan = 'Kecamatan wajib diisi.';
    }
    if (data.kabupaten.trim() === '') {
        galat.kabupaten = 'Kabupaten wajib diisi.';
    }
    if (data.provinsi.trim() === '') {
        galat.provinsi = 'Provinsi wajib diisi.';
    }
    const email = data.email.trim();
    if (email !== '' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        galat.email = 'Format email desa tidak valid.';
    }
    const telepon = data.telepon.trim();
    if (telepon !== '' && !/^[0-9+() .-]+$/.test(telepon)) {
        galat.telepon =
            'Telepon hanya boleh berisi angka, spasi, tanda +, kurung, titik, dan tanda hubung.';
    }
    const kodePos = data.kode_pos.trim();
    if (kodePos !== '' && !/^\d{5}$/.test(kodePos)) {
        galat.kode_pos = 'Kode pos harus terdiri dari 5 digit angka.';
    }
    const website = data.website.trim();
    if (website !== '' && !POLA_WEBSITE.test(website)) {
        galat.website =
            'Format website desa tidak valid (awali dengan https://).';
    }
    return galat;
}

export default function Desa() {
    const { pengaturan, dapat_ubah, tab: tabAwal, auth } =
        usePage<PropsBersama & DesaProps>().props;
    const penggunaId = auth.user?.id ?? 0;
    const kunciDraf = kunciDrafPengaturan(penggunaId);
    const form = useForm<DataForm>(dataAwal(pengaturan));
    const [adaDraf, setAdaDraf] = useState(false);
    const [tab, setTab] = useState<TabDesa>(tabAwal);
    const [pratinjauLogo, setPratinjauLogo] = useState<string | null>(null);
    const [kunciLogo, setKunciLogo] = useState(0);
    const drafDimuat = useRef(false);
    const [tersentuh, setTersentuh] = useState<Set<KolomTeks>>(new Set());
    const [cobaSimpan, setCobaSimpan] = useState(false);
    const galatSebarisSemua = validasiSebaris(form.data);
    const galatSebaris: Partial<Record<string, string>> = {};
    for (const [kolom, pesan] of Object.entries(galatSebarisSemua)) {
        if (cobaSimpan || tersentuh.has(kolom as KolomTeks)) {
            galatSebaris[kolom] = pesan;
        }
    }
    // Galat server menang untuk kolom yang sama; galat sebaris
    // mengisi sisanya dan ikut penanda galat tab lain.
    const galat: Partial<Record<string, string>> = {
        ...galatSebaris,
        ...(form.errors as Partial<Record<string, string>>),
    };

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
        setTersentuh(new Set());
        setCobaSimpan(false);
        setAdaDraf(false);
    }

    function kirim(event: FormEvent) {
        event.preventDefault();
        const kolomGalat = Object.keys(galatSebarisSemua) as KolomTeks[];
        if (kolomGalat.length > 0) {
            // Jangan kirim; isian dan draf tetap utuh, galat tampil
            // sebaris dan tab lain berpenanda galat.
            setCobaSimpan(true);
            toast.error(
                'Ada isian yang belum benar. Periksa kolom yang ditandai, lalu simpan lagi.',
            );
            const diTabIni = kolomGalat.find(
                (kolom) => TAB_KOLOM[kolom] === tab,
            );
            if (diTabIni) {
                document.getElementById(diTabIni)?.focus();
            }
            return;
        }
        form.post('/admin/pengaturan/desa', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                window.localStorage.removeItem(kunciDraf);
                setAdaDraf(false);
                form.setData((sebelum) => ({
                    ...sebelum,
                    logo: null,
                    hapus_logo: false,
                    turnstile_secret_key: '',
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

    function pilihTab(tujuan: string) {
        setTab(tujuan as TabDesa);
        tulisTabKeUrl(tujuan, 'identitas');
    }

    // Galat dan draf di tab lain harus tetap kelihatan: titik merah
    // untuk galat, titik kuning untuk draf belum disimpan.
    const tabBergalat = new Set<TabDesa>(
        Object.keys(galat).map((kolom) =>
            kolom === 'turnstile_site_key' || kolom === 'turnstile_secret_key'
                ? 'keamanan'
                : kolom === 'logo'
                  ? 'identitas'
                  : (TAB_KOLOM[kolom as KolomTeks] ?? 'identitas'),
        ),
    );
    const awalDraf = dataAwal(pengaturan);
    const tabBerdraf = new Set<TabDesa>(
        BIDANG.filter(({ kolom }) => form.data[kolom] !== awalDraf[kolom]).map(
            ({ kolom }) => TAB_KOLOM[kolom],
        ),
    );
    if (form.data.logo || form.data.hapus_logo) {
        tabBerdraf.add('identitas');
    }
    if (
        form.data.turnstile_site_key !== awalDraf.turnstile_site_key ||
        form.data.turnstile_secret_key !== ''
    ) {
        tabBerdraf.add('keamanan');
    }
    const galatTabLain = TAB_DESA.filter(
        (item) => item.nilai !== tab && tabBergalat.has(item.nilai),
    );

    const logoTampil = form.data.hapus_logo
        ? null
        : (pratinjauLogo ?? pengaturan.logo_url);

    return (
        <AdminLayout judul="Pengaturan Desa">
            <Head title="Pengaturan Desa" />

            <h1 className="text-xl font-semibold tracking-tight sm:text-2xl">
                Pengaturan Desa
            </h1>
            <p className="mt-1 text-sm text-muted-foreground">
                Identitas untuk kop surat dan website publik.
            </p>

            {!dapat_ubah && (
                <p className="mt-4 rounded-md border border-border bg-muted px-3 py-2 text-sm">
                    Akun Anda hanya dapat melihat pengaturan ini. Minta
                    admin memberi izin ubah bila perlu mengubahnya.
                </p>
            )}

            <TabMenu
                label="Bagian pengaturan desa"
                aktif={tab}
                onPilih={pilihTab}
                items={TAB_DESA.map((item) => ({
                    ...item,
                    penanda: tabBergalat.has(item.nilai)
                        ? ('galat' as const)
                        : tabBerdraf.has(item.nilai)
                          ? ('draf' as const)
                          : undefined,
                }))}
            />

            {galatTabLain.length > 0 && (
                <p
                    role="alert"
                    className="mt-4 rounded-md border border-destructive/50 bg-destructive/10 px-3 py-2 text-sm"
                >
                    Ada galat di tab{' '}
                    {galatTabLain.map((item, i) => (
                        <span key={item.nilai}>
                            {i > 0 && ', '}
                            <button
                                type="button"
                                className="font-semibold underline"
                                onClick={() => pilihTab(item.nilai)}
                            >
                                {item.label}
                            </button>
                        </span>
                    ))}
                    . Perbaiki dulu sebelum menyimpan.
                </p>
            )}

            {/* Kolom dasar dikunci minmax(0,1fr): URL/email panjang
                di pratinjau kop tidak boleh melebarkan halaman HP
                sampai tombol Simpan terpotong kanan. */}
            <div className="mt-5 grid grid-cols-[minmax(0,1fr)] items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <form onSubmit={kirim} noValidate className="min-w-0">
                    <fieldset
                        disabled={!dapat_ubah || form.processing}
                        className="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-4 text-card-foreground sm:p-5"
                    >
                        {tab === 'kop' && (
                            <p className="text-sm text-muted-foreground">
                                Kode desa singkat dan pola nomor surat
                                dipakai pada nomor surat keluar. Identitas
                                pada kop (nama desa, alamat, logo) diubah
                                di tab Identitas; pratinjaunya di samping.
                            </p>
                        )}
                        {tab === 'publik' && (
                            <p className="text-sm text-muted-foreground">
                                Jam layanan dan website tampil di website
                                publik desa.
                            </p>
                        )}
                        <div className="grid gap-x-4 gap-y-3.5 sm:grid-cols-2">
                            {BIDANG.filter((bidang) => TAB_KOLOM[bidang.kolom] === tab).map((bidang) => (
                                <div
                                    key={bidang.kolom}
                                    className={
                                        bidang.kolom === 'alamat' ||
                                        bidang.kolom === 'pola_nomor_surat'
                                            ? 'flex min-w-0 flex-col gap-1.5 sm:col-span-2'
                                            : 'flex min-w-0 flex-col gap-1.5'
                                    }
                                >
                                    <Label
                                        htmlFor={bidang.kolom}
                                        className="text-xs font-medium text-muted-foreground"
                                    >
                                        {bidang.label}
                                        {!bidang.wajib && (
                                            <span className="font-normal opacity-70">
                                                opsional
                                            </span>
                                        )}
                                    </Label>
                                    <Input
                                        className="h-10 min-h-10 rounded-lg bg-background/60 px-3 text-sm"
                                        id={bidang.kolom}
                                        type={bidang.type ?? 'text'}
                                        autoComplete={bidang.autoComplete}
                                        inputMode={bidang.inputMode}
                                        required={bidang.wajib}
                                        value={form.data[bidang.kolom]}
                                        onChange={(e) => {
                                            form.setData(
                                                bidang.kolom,
                                                e.target.value,
                                            );
                                            form.clearErrors(bidang.kolom);
                                        }}
                                        onBlur={() =>
                                            setTersentuh((sebelum) =>
                                                new Set(sebelum).add(
                                                    bidang.kolom,
                                                ),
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
                                            className="text-xs text-destructive"
                                        >
                                            {galat[bidang.kolom]}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>

                        {tab === 'keamanan' && (
                        <fieldset className="flex flex-col gap-3 rounded-lg border border-border bg-background/40 p-3.5">
                            <legend className="px-1 text-sm font-semibold">
                                Captcha Turnstile (opsional)
                            </legend>
                            <p className="text-sm text-muted-foreground">
                                Bila site key dan secret key terisi, halaman
                                login dan form pengaduan memakai captcha
                                Cloudflare Turnstile. Kosongkan site key
                                untuk mematikan captcha. Secret tersimpan
                                tidak pernah ditampilkan kembali; biarkan
                                kosong bila tidak diubah.
                            </p>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="flex flex-col gap-2">
                                    <Label htmlFor="turnstile_site_key" className="text-xs font-medium text-muted-foreground">
                                        Site key (opsional)
                                    </Label>
                                    <Input
                                        className="h-10 min-h-10 rounded-lg bg-background/60 px-3 text-sm"
                                        id="turnstile_site_key"
                                        autoComplete="off"
                                        value={form.data.turnstile_site_key}
                                        onChange={(e) =>
                                            form.setData(
                                                'turnstile_site_key',
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            galat.turnstile_site_key,
                                        )}
                                        aria-describedby={
                                            galat.turnstile_site_key
                                                ? 'galat-turnstile_site_key'
                                                : undefined
                                        }
                                    />
                                    {galat.turnstile_site_key && (
                                        <p
                                            id="galat-turnstile_site_key"
                                            role="alert"
                                            className="text-xs text-destructive"
                                        >
                                            {galat.turnstile_site_key}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-col gap-2">
                                    <Label htmlFor="turnstile_secret_key" className="text-xs font-medium text-muted-foreground">
                                        Secret key (opsional)
                                    </Label>
                                    <Input
                                        className="h-10 min-h-10 rounded-lg bg-background/60 px-3 text-sm"
                                        id="turnstile_secret_key"
                                        type="password"
                                        autoComplete="new-password"
                                        placeholder={
                                            pengaturan.turnstile_secret_terisi
                                                ? 'Sudah terisi, kosongkan bila tidak diubah'
                                                : 'Belum terisi'
                                        }
                                        value={form.data.turnstile_secret_key}
                                        onChange={(e) =>
                                            form.setData(
                                                'turnstile_secret_key',
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            galat.turnstile_secret_key,
                                        )}
                                        aria-describedby={
                                            galat.turnstile_secret_key
                                                ? 'galat-turnstile_secret_key'
                                                : undefined
                                        }
                                    />
                                    {galat.turnstile_secret_key && (
                                        <p
                                            id="galat-turnstile_secret_key"
                                            role="alert"
                                            className="text-xs text-destructive"
                                        >
                                            {galat.turnstile_secret_key}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                {pengaturan.turnstile_site_key &&
                                pengaturan.turnstile_secret_terisi
                                    ? 'Status saat ini: captcha aktif.'
                                    : 'Status saat ini: captcha nonaktif.'}
                            </p>
                        </fieldset>
                        )}

                        {tab === 'identitas' && (
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="logo" className="text-xs font-medium text-muted-foreground">Logo desa <span className="font-normal opacity-70">opsional</span></Label>
                            <PilihBerkas
                                key={kunciLogo}
                                id="logo"
                                accept="image/png,image/jpeg,image/webp"
                                berkas={form.data.logo}
                                ariaInvalid={Boolean(galat.logo)}
                                ariaDescribedBy={
                                    galat.logo ? 'galat-logo' : 'bantuan-logo'
                                }
                                teksKosong="Belum ada logo dipilih"
                                onPilih={(berkas) => {
                                    form.setData({
                                        ...form.data,
                                        logo: berkas,
                                        hapus_logo: berkas
                                            ? false
                                            : form.data.hapus_logo,
                                    });
                                }}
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
                                    className="text-xs text-destructive"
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

                        )}

                        {dapat_ubah && (
                            <div className="sticky bottom-24 z-10 -mx-1 flex items-center justify-between gap-3 rounded-xl border border-border bg-card/95 px-3 py-2 shadow-lg backdrop-blur lg:bottom-4">
                                <p className="min-w-0 truncate text-xs text-muted-foreground" aria-live="polite">
                                    {form.processing
                                        ? 'Menyimpan…'
                                        : adaDraf
                                          ? 'Draf tersimpan di perangkat ini'
                                          : 'Belum ada perubahan'}
                                </p>
                                <div className="flex shrink-0 items-center gap-2">
                                    {adaDraf && (
                                        <Button type="button" variant="ghost" size="sm" onClick={buangDraf}>
                                            Buang draf
                                        </Button>
                                    )}
                                    <Button type="submit" size="sm" disabled={form.processing}>
                                        {form.processing ? 'Menyimpan…' : 'Simpan'}
                                    </Button>
                                </div>
                            </div>
                        )}
                    </fieldset>
                </form>

                {/* Pratinjau kop surat: alasan form ini ada, terlihat
                    langsung saat identitas diubah. Memakai komponen
                    KopSurat yang sama dengan hasil cetak (garis ganda,
                    website ikut tampil) di atas kertas terang, hanya
                    mengecil mengikuti lebar kolom. */}
                <section
                    aria-label="Pratinjau kop surat"
                    className="min-w-0 rounded-xl border border-border bg-card p-4 text-card-foreground xl:sticky xl:top-24"
                >
                    <h2 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                        Pratinjau kop surat
                    </h2>
                    <div className="mt-3 rounded-lg border border-border bg-white p-3">
                        <KopSurat
                            kop={{
                                // Kosong: placeholder agar kop tidak
                                // tampil "DESA" menggantung.
                                nama_desa: form.data.nama_desa.trim()
                                    ? form.data.nama_desa
                                    : 'Nama Desa',
                                kecamatan: form.data.kecamatan || null,
                                kabupaten: form.data.kabupaten || null,
                                provinsi: form.data.provinsi || null,
                                alamat: form.data.alamat || null,
                                telepon: form.data.telepon || null,
                                email: form.data.email || null,
                                website: form.data.website || null,
                                kode_pos: form.data.kode_pos || null,
                                logo_url: logoTampil,
                            }}
                        />
                    </div>
                    {!logoTampil && (
                        <p className="mt-2 text-sm text-muted-foreground">
                            Belum ada logo; kop tercetak tanpa logo.
                        </p>
                    )}
                    <dl className="mt-3 flex flex-col gap-1.5 text-xs">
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
