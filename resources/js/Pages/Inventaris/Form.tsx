import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeftIcon } from 'lucide-react';
import type { FormEvent } from 'react';

import { Kolom } from '@/components/kolom-form';
import { PilihBerkas } from '@/components/pilih-berkas';
import { buttonVariants, Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import AdminLayout from '@/layouts/AdminLayout';
import { formatRupiah } from '@/lib/tipe-data';
import type { PropsBersama } from '@/types';

interface AsetForm {
    id: number;
    kode: string;
    nama: string;
    kategori: string;
    pencatatan: string;
    pencatatan_label: string;
    jumlah: number;
    satuan: string;
    kondisi: string;
    lokasi: string | null;
    penanggung_jawab: string | null;
    tahun_perolehan: number | null;
    sumber_perolehan: string | null;
    nilai_perolehan: number;
    keterangan: string | null;
    foto_url: string | null;
    ada_foto: boolean;
}

interface FormProps {
    aset: AsetForm | null;
    kategori: { nilai: string; label: string }[];
    pencatatan: { nilai: string; label: string }[];
    kondisi: { nilai: string; label: string }[];
    izin: { lihat: boolean; tambah: boolean; ubah: boolean; hapus: boolean };
    [key: string]: unknown;
}

interface DataForm {
    kode: string;
    nama: string;
    kategori: string;
    pencatatan: string;
    jumlah: string;
    satuan: string;
    kondisi: string;
    lokasi: string;
    penanggung_jawab: string;
    tahun_perolehan: string;
    sumber_perolehan: string;
    nilai_perolehan: string;
    keterangan: string;
    foto: File | null;
    hapus_foto: boolean;
}

/*
 * Kategori yang selalu dicatat satuan (jumlah terkunci 1): tanah,
 * gedung/bangunan, jalan/irigasi/jaringan, dan konstruksi dalam
 * pengerjaan satu data satu bidang/gedung/ruas/pekerjaan berkode
 * sendiri (server juga menolak pencatatan massal untuknya).
 * Peralatan dan mesin serta aset tetap lainnya boleh satuan (satu
 * data satu barang, jumlah terkunci 1) atau massal (jumlah banyak).
 */
const KATEGORI_TERKUNCI_SATUAN = [
    'tanah',
    'gedung_bangunan',
    'jalan_irigasi_jaringan',
    'konstruksi_dalam_pengerjaan',
];

function petunjukJumlah(kategori: string, pencatatan: string): string {
    switch (kategori) {
        case 'tanah':
            return 'Terkunci 1: satu bidang tanah per data, satuan bidang. Bidang lain dicatat sebagai data tersendiri berkode sendiri.';
        case 'gedung_bangunan':
            return 'Terkunci 1: satu gedung atau bangunan per data, satuan unit. Bangunan lain dicatat sebagai data tersendiri berkode sendiri.';
        case 'jalan_irigasi_jaringan':
            return 'Terkunci 1: satu ruas jalan, irigasi, atau jaringan per data, satuan misalnya meter atau unit. Panjang atau luasnya tulis di keterangan.';
        case 'konstruksi_dalam_pengerjaan':
            return 'Terkunci 1: satu pekerjaan konstruksi per data, satuan unit. Pekerjaan lain dicatat sebagai data tersendiri berkode sendiri.';
        default:
            return pencatatan === 'massal'
                ? 'Barang massal semerk tanpa nomor seri (kursi, meja, lemari biasa) boleh jumlah banyak dalam satu data; nilai perolehan adalah total semua unitnya.'
                : 'Terkunci 1: pencatatan satuan, satu data satu barang berkode sendiri (elektronik, kendaraan, mesin bernomor seri; 3 laptop = 3 data).';
    }
}

function bantuanSatuan(kategori: string): string {
    switch (kategori) {
        case 'tanah':
            return 'Untuk tanah gunakan satuan bidang.';
        case 'gedung_bangunan':
            return 'Untuk gedung atau bangunan gunakan satuan unit.';
        case 'jalan_irigasi_jaringan':
            return 'Misalnya meter, kilometer, atau unit.';
        case 'konstruksi_dalam_pengerjaan':
            return 'Untuk konstruksi dalam pengerjaan gunakan satuan unit.';
        default:
            return 'Misalnya unit atau set.';
    }
}

const KELAS_TEXTAREA =
    'w-full min-w-0 rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive disabled:cursor-not-allowed disabled:opacity-60 md:text-sm dark:bg-input/30';

/*
 * Form tambah/ubah aset inventaris. Kode unik tidak peka huruf
 * (server menormalisasi ke huruf besar); foto opsional disimpan
 * privat dan metadata EXIF dibuang server. Status aktif/dihapus
 * tidak diatur di sini, melainkan lewat aksi hapuskan di detail.
 */
export default function Form() {
    const { aset, kategori, pencatatan, kondisi, izin } =
        usePage<PropsBersama & FormProps>().props;

    const form = useForm<DataForm>({
        kode: aset?.kode ?? '',
        nama: aset?.nama ?? '',
        kategori: aset?.kategori ?? 'peralatan_mesin',
        pencatatan:
            aset && KATEGORI_TERKUNCI_SATUAN.includes(aset.kategori)
                ? 'satuan'
                : (aset?.pencatatan ?? 'satuan'),
        jumlah: String(aset?.jumlah ?? 1),
        satuan: aset?.satuan ?? 'unit',
        kondisi: aset?.kondisi ?? 'baik',
        lokasi: aset?.lokasi ?? '',
        penanggung_jawab: aset?.penanggung_jawab ?? '',
        tahun_perolehan:
            aset?.tahun_perolehan != null
                ? String(aset.tahun_perolehan)
                : '',
        sumber_perolehan: aset?.sumber_perolehan ?? '',
        nilai_perolehan: String(aset?.nilai_perolehan ?? 0),
        keterangan: aset?.keterangan ?? '',
        foto: null,
        hapus_foto: false,
    });
    const galat = form.errors;
    const kategoriTerkunci = KATEGORI_TERKUNCI_SATUAN.includes(
        form.data.kategori,
    );
    // Aset massal tersimpan berjumlah lebih dari 1 tidak boleh
    // berubah menjadi satuan, termasuk lewat kategori terkunci:
    // jumlahnya akan hilang diam-diam. Server juga memblokirnya.
    const massalBanyakTersimpan =
        aset !== null && aset.pencatatan === 'massal' && aset.jumlah > 1;
    const pencatatanEfektif = kategoriTerkunci
        ? 'satuan'
        : form.data.pencatatan;
    const jumlahTerkunci = pencatatanEfektif === 'satuan';
    // Pratinjau langsung nilai per unit barang massal: kolom nilai
    // adalah TOTAL semua unit, jadi petugas langsung melihat hasil
    // bagiannya dan tidak salah mengisi harga satuan sebagai total
    // (atau sebaliknya).
    const jumlahAngka = jumlahTerkunci ? 1 : Number(form.data.jumlah);
    const nilaiAngka = Number(form.data.nilai_perolehan);
    const pratinjauPerUnit =
        Number.isFinite(jumlahAngka) &&
        jumlahAngka > 1 &&
        Number.isFinite(nilaiAngka) &&
        nilaiAngka > 0
            ? Math.round(nilaiAngka / jumlahAngka)
            : null;

    function simpan(event: FormEvent) {
        event.preventDefault();
        form.transform((data) => ({
            ...data,
            // Kategori terkunci selalu satuan dan pencatatan
            // satuan jumlahnya 1, apa pun isi form sebelumnya.
            pencatatan: KATEGORI_TERKUNCI_SATUAN.includes(data.kategori)
                ? 'satuan'
                : data.pencatatan,
            jumlah:
                KATEGORI_TERKUNCI_SATUAN.includes(data.kategori) ||
                data.pencatatan === 'satuan'
                    ? '1'
                    : data.jumlah,
            ...(aset ? { _method: 'patch' } : {}),
        }));
        const pilihan = { forceFormData: true, preserveScroll: true };
        if (aset) {
            form.post(`/admin/inventaris/${aset.id}`, pilihan);
        } else {
            form.post('/admin/inventaris', pilihan);
        }
    }

    const judul = aset ? 'Ubah Aset' : 'Tambah Aset';

    return (
        <AdminLayout judul={judul}>
            <Head title={judul} />

            {izin.lihat && (
                <Link
                    href={
                        aset
                            ? `/admin/inventaris/${aset.id}`
                            : '/admin/inventaris'
                    }
                    className={buttonVariants({ variant: 'ghost', size: 'sm' })}
                >
                    <ArrowLeftIcon className="size-4" aria-hidden="true" />
                    {aset ? 'Kembali ke detail aset' : 'Kembali ke daftar aset'}
                </Link>
            )}

            <div className="mt-3 min-w-0">
                <h1 className="text-2xl font-bold tracking-tight break-words sm:text-3xl">
                    {aset ? `Ubah Aset ${aset.kode}` : 'Tambah Aset Desa'}
                </h1>
                <p className="mt-2 max-w-2xl leading-relaxed text-muted-foreground">
                    Catat aset milik desa beserta kondisi dan nilai
                    perolehannya. Tanah, gedung/bangunan,
                    jalan/irigasi/jaringan, dan konstruksi dalam
                    pengerjaan selalu satu data satu barang atau bidang
                    berkode sendiri. Peralatan dan mesin serta aset
                    tetap lainnya bisa satuan (elektronik, kendaraan,
                    mesin bernomor seri: satu data satu barang) atau
                    massal (kursi/meja semerk tanpa nomor seri: satu
                    data jumlah banyak). Data ini hanya untuk petugas
                    panel dan tidak tampil di website publik.
                </p>
            </div>

            <form
                onSubmit={simpan}
                className="mt-6 grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]"
            >
                <section
                    aria-labelledby="data-aset"
                    className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                >
                    <h2 id="data-aset" className="text-base font-semibold">
                        Data aset
                    </h2>
                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <Kolom
                            id="kode"
                            label="Kode aset"
                            bantuan="Unik, tidak peka huruf besar/kecil. Misalnya AST-001 atau 01.03.01/2024."
                            galat={galat.kode}
                        >
                            <Input
                                id="kode"
                                value={form.data.kode}
                                maxLength={50}
                                aria-invalid={Boolean(galat.kode)}
                                aria-describedby={
                                    galat.kode ? 'galat-kode' : undefined
                                }
                                onChange={(e) =>
                                    form.setData('kode', e.target.value)
                                }
                                placeholder="AST-001"
                            />
                        </Kolom>
                        <Kolom id="nama" label="Nama aset" galat={galat.nama}>
                            <Input
                                id="nama"
                                value={form.data.nama}
                                maxLength={200}
                                aria-invalid={Boolean(galat.nama)}
                                aria-describedby={
                                    galat.nama ? 'galat-nama' : undefined
                                }
                                onChange={(e) =>
                                    form.setData('nama', e.target.value)
                                }
                                placeholder="Misalnya Laptop kantor desa"
                            />
                        </Kolom>
                        <Kolom
                            id="kategori"
                            label="Kategori"
                            galat={galat.kategori}
                        >
                            <NativeSelect
                                id="kategori"
                                value={form.data.kategori}
                                aria-invalid={Boolean(galat.kategori)}
                                aria-describedby={
                                    galat.kategori
                                        ? 'galat-kategori'
                                        : undefined
                                }
                                onChange={(e) => {
                                    form.setData('kategori', e.target.value);
                                    if (
                                        KATEGORI_TERKUNCI_SATUAN.includes(
                                            e.target.value,
                                        )
                                    ) {
                                        form.setData('pencatatan', 'satuan');
                                        form.setData('jumlah', '1');
                                    }
                                }}
                            >
                                {kategori.map((item) => (
                                    <option
                                        key={item.nilai}
                                        value={item.nilai}
                                        disabled={
                                            massalBanyakTersimpan &&
                                            KATEGORI_TERKUNCI_SATUAN.includes(
                                                item.nilai,
                                            )
                                        }
                                    >
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Kolom>
                        <Kolom
                            id="kondisi"
                            label="Kondisi"
                            galat={galat.kondisi}
                        >
                            <NativeSelect
                                id="kondisi"
                                value={form.data.kondisi}
                                aria-invalid={Boolean(galat.kondisi)}
                                aria-describedby={
                                    galat.kondisi
                                        ? 'galat-kondisi'
                                        : undefined
                                }
                                onChange={(e) =>
                                    form.setData('kondisi', e.target.value)
                                }
                            >
                                {kondisi.map((item) => (
                                    <option key={item.nilai} value={item.nilai}>
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Kolom>
                        <Kolom
                            id="pencatatan"
                            label="Pencatatan"
                            bantuan={
                                massalBanyakTersimpan
                                    ? `Jumlah sekarang ${aset.jumlah} ${aset.satuan}, jadi pencatatan tidak bisa diubah menjadi satuan karena jumlah itu akan hilang dari catatan. Kurangi jumlah menjadi 1 dulu selagi tetap massal bila memang tinggal satu.`
                                    : kategoriTerkunci
                                      ? 'Kategori ini selalu dicatat satuan: satu data satu barang atau bidang berkode sendiri.'
                                      : 'Satuan: satu data satu barang (elektronik, kendaraan, mesin bernomor seri; 3 laptop = 3 data). Massal: barang semerk tanpa nomor seri seperti kursi atau meja boleh satu data dengan jumlah banyak.'
                            }
                            galat={galat.pencatatan}
                        >
                            <NativeSelect
                                id="pencatatan"
                                value={pencatatanEfektif}
                                disabled={kategoriTerkunci}
                                aria-invalid={Boolean(galat.pencatatan)}
                                aria-describedby={
                                    galat.pencatatan
                                        ? 'galat-pencatatan'
                                        : undefined
                                }
                                onChange={(e) => {
                                    form.setData(
                                        'pencatatan',
                                        e.target.value,
                                    );
                                    if (e.target.value === 'satuan') {
                                        form.setData('jumlah', '1');
                                    }
                                }}
                            >
                                {pencatatan.map((item) => (
                                    <option
                                        key={item.nilai}
                                        value={item.nilai}
                                        disabled={
                                            massalBanyakTersimpan &&
                                            item.nilai === 'satuan'
                                        }
                                    >
                                        {item.label}
                                    </option>
                                ))}
                            </NativeSelect>
                        </Kolom>
                        <Kolom
                            id="jumlah"
                            label="Jumlah"
                            bantuan={petunjukJumlah(
                                form.data.kategori,
                                pencatatanEfektif,
                            )}
                            galat={galat.jumlah}
                        >
                            <Input
                                id="jumlah"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                step={1}
                                value={jumlahTerkunci ? '1' : form.data.jumlah}
                                disabled={jumlahTerkunci}
                                aria-invalid={Boolean(galat.jumlah)}
                                aria-describedby={
                                    galat.jumlah ? 'galat-jumlah' : undefined
                                }
                                onChange={(e) =>
                                    form.setData('jumlah', e.target.value)
                                }
                            />
                        </Kolom>
                        <Kolom
                            id="satuan"
                            label="Satuan"
                            bantuan={bantuanSatuan(form.data.kategori)}
                            galat={galat.satuan}
                        >
                            <Input
                                id="satuan"
                                value={form.data.satuan}
                                maxLength={30}
                                aria-invalid={Boolean(galat.satuan)}
                                aria-describedby={
                                    galat.satuan ? 'galat-satuan' : undefined
                                }
                                onChange={(e) =>
                                    form.setData('satuan', e.target.value)
                                }
                            />
                        </Kolom>
                        <Kolom
                            id="lokasi"
                            label="Lokasi (opsional)"
                            galat={galat.lokasi}
                        >
                            <Input
                                id="lokasi"
                                value={form.data.lokasi}
                                maxLength={200}
                                aria-invalid={Boolean(galat.lokasi)}
                                aria-describedby={
                                    galat.lokasi ? 'galat-lokasi' : undefined
                                }
                                onChange={(e) =>
                                    form.setData('lokasi', e.target.value)
                                }
                                placeholder="Misalnya Kantor desa"
                            />
                        </Kolom>
                        <Kolom
                            id="penanggung_jawab"
                            label="Penanggung jawab (opsional)"
                            galat={galat.penanggung_jawab}
                        >
                            <Input
                                id="penanggung_jawab"
                                value={form.data.penanggung_jawab}
                                maxLength={100}
                                aria-invalid={Boolean(
                                    galat.penanggung_jawab,
                                )}
                                aria-describedby={
                                    galat.penanggung_jawab
                                        ? 'galat-penanggung_jawab'
                                        : undefined
                                }
                                onChange={(e) =>
                                    form.setData(
                                        'penanggung_jawab',
                                        e.target.value,
                                    )
                                }
                            />
                        </Kolom>
                        <Kolom
                            id="tahun_perolehan"
                            label="Tahun perolehan (opsional)"
                            galat={galat.tahun_perolehan}
                        >
                            <Input
                                id="tahun_perolehan"
                                type="number"
                                inputMode="numeric"
                                min={1900}
                                step={1}
                                value={form.data.tahun_perolehan}
                                aria-invalid={Boolean(galat.tahun_perolehan)}
                                aria-describedby={
                                    galat.tahun_perolehan
                                        ? 'galat-tahun_perolehan'
                                        : undefined
                                }
                                onChange={(e) =>
                                    form.setData(
                                        'tahun_perolehan',
                                        e.target.value,
                                    )
                                }
                                placeholder="Misalnya 2024"
                            />
                        </Kolom>
                        <Kolom
                            id="sumber_perolehan"
                            label="Sumber perolehan (opsional)"
                            bantuan="Misalnya APBDes, hibah, atau bantuan kabupaten."
                            galat={galat.sumber_perolehan}
                        >
                            <Input
                                id="sumber_perolehan"
                                value={form.data.sumber_perolehan}
                                maxLength={100}
                                aria-invalid={Boolean(galat.sumber_perolehan)}
                                aria-describedby={
                                    galat.sumber_perolehan
                                        ? 'galat-sumber_perolehan'
                                        : undefined
                                }
                                onChange={(e) =>
                                    form.setData(
                                        'sumber_perolehan',
                                        e.target.value,
                                    )
                                }
                            />
                        </Kolom>
                        <Kolom
                            id="nilai_perolehan"
                            label="Nilai perolehan (rupiah)"
                            bantuan={
                                    jumlahAngka > 1
                                        ? 'Total nilai perolehan semua unit catatan ini, tanpa titik atau koma. Nilai per unit dihitung dari total dibagi jumlah.'
                                        : 'Nilai perolehan barang ini, tanpa titik atau koma. Isi 0 bila tidak diketahui.'
                                }
                            galat={galat.nilai_perolehan}
                        >
                            <Input
                                id="nilai_perolehan"
                                type="number"
                                inputMode="numeric"
                                min={0}
                                step={1}
                                value={form.data.nilai_perolehan}
                                aria-invalid={Boolean(galat.nilai_perolehan)}
                                aria-describedby={
                                    galat.nilai_perolehan
                                        ? 'galat-nilai_perolehan'
                                        : undefined
                                }
                                onChange={(e) =>
                                    form.setData(
                                        'nilai_perolehan',
                                        e.target.value,
                                    )
                                }
                            />
                            {pratinjauPerUnit !== null && (
                                <p
                                    role="status"
                                    className="mt-1 text-sm text-muted-foreground"
                                >
                                    {`Pratinjau: ${formatRupiah(pratinjauPerUnit)} per ${form.data.satuan || 'unit'} × ${jumlahAngka} ${form.data.satuan || 'unit'} = total ${formatRupiah(nilaiAngka)}. Bila yang Anda ketahui harga satuannya, kalikan dulu dengan jumlah sebelum diisi di sini.`}
                                </p>
                            )}
                        </Kolom>
                        <Kolom
                            id="keterangan"
                            label="Keterangan (opsional)"
                            galat={galat.keterangan}
                            className="sm:col-span-2"
                        >
                            <textarea
                                id="keterangan"
                                rows={3}
                                maxLength={5000}
                                value={form.data.keterangan}
                                aria-invalid={Boolean(galat.keterangan)}
                                aria-describedby={
                                    galat.keterangan
                                        ? 'galat-keterangan'
                                        : undefined
                                }
                                onChange={(e) =>
                                    form.setData('keterangan', e.target.value)
                                }
                                placeholder="Misalnya nomor seri, batas tanah, atau catatan pemeliharaan."
                                className={KELAS_TEXTAREA}
                            />
                        </Kolom>
                    </div>
                </section>

                <div className="grid gap-4">
                    <section
                        aria-labelledby="foto-aset"
                        className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5"
                    >
                        <h2 id="foto-aset" className="text-base font-semibold">
                            Foto aset (opsional)
                        </h2>
                        <div className="mt-3 flex min-w-0 flex-col gap-2">
                            <Label htmlFor="foto">Foto</Label>
                            {/* Pratinjau hanya berizin lihat: rute
                                foto menolak pengubah tanpa izin itu,
                                server juga mengosongkan foto_url. */}
                            {izin.lihat && aset?.foto_url && (
                                <img
                                    src={aset.foto_url}
                                    alt={`Foto aset ${aset.nama}`}
                                    width={320}
                                    height={240}
                                    className="aspect-[4/3] w-full rounded-md border border-border object-cover"
                                />
                            )}
                            <PilihBerkas
                                id="foto"
                                accept="image/jpeg,image/png,image/webp"
                                berkas={form.data.foto}
                                ariaInvalid={Boolean(galat.foto)}
                                teksKosong="Belum ada foto dipilih"
                                onPilih={(berkas) =>
                                    form.setData('foto', berkas)
                                }
                            />
                            <p className="text-sm text-muted-foreground">
                                JPG, PNG, atau WebP, maksimal 2 MB. Foto
                                disimpan privat dan metadata EXIF dibuang.
                            </p>
                            {aset?.ada_foto && !form.data.foto && (
                                <label className="flex min-h-11 cursor-pointer items-center gap-3 text-sm font-medium">
                                    <input
                                        type="checkbox"
                                        className="size-5 accent-primary"
                                        checked={form.data.hapus_foto}
                                        onChange={(e) =>
                                            form.setData(
                                                'hapus_foto',
                                                e.target.checked,
                                            )
                                        }
                                    />
                                    Hapus foto saat ini tanpa mengganti
                                </label>
                            )}
                            {galat.foto && (
                                <p
                                    role="alert"
                                    className="text-sm text-destructive"
                                >
                                    {galat.foto}
                                </p>
                            )}
                        </div>
                    </section>

                    <section className="rounded-lg border border-border bg-card p-4 text-card-foreground sm:p-5">
                        <Button
                            type="submit"
                            disabled={form.processing}
                            className="w-full"
                        >
                            {form.processing
                                ? 'Menyimpan…'
                                : aset
                                  ? 'Simpan Perubahan'
                                  : 'Tambah Aset'}
                        </Button>
                        {izin.lihat && (
                            <Link
                                href={
                                    aset
                                        ? `/admin/inventaris/${aset.id}`
                                        : '/admin/inventaris'
                                }
                                className={`${buttonVariants({ variant: 'outline' })} mt-2 w-full`}
                            >
                                Batal
                            </Link>
                        )}
                    </section>
                </div>
            </form>
        </AdminLayout>
    );
}
