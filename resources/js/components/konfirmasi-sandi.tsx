import { Link } from '@inertiajs/react';

import { buttonVariants } from '@/components/ui/button';

/** Konfirmasi sandi masih berlaku pada detik ini (cek ulang saat kirim). */
export function konfirmasiSandiBerlaku(
    berlakuSampai: number | null,
): boolean {
    return berlakuSampai !== null && Date.now() < berlakuSampai * 1000;
}

/**
 * Gerbang konfirmasi kata sandi sebelum aksi sensitif yang mengunggah
 * berkas (update/restore) atau mengunduh backup. Konfirmasi diminta di
 * depan: bila diminta sesudah unggahan, paket yang sudah terunggah
 * penuh hilang di pengalihan dan aksi batal diam-diam.
 */
export function GerbangKonfirmasiSandi({
    tujuan,
    aksi,
    className,
}: {
    tujuan: 'update' | 'backup';
    aksi: string;
    className?: string;
}) {
    return (
        <div
            role="alert"
            className={`rounded-md border border-border bg-muted px-3 py-3 text-sm ${className ?? ''}`}
        >
            <p className="font-medium">
                Konfirmasi kata sandi dulu sebelum {aksi}.
            </p>
            <p className="mt-1 text-muted-foreground">
                Demi keamanan, aksi ini wajib konfirmasi kata sandi yang
                masih segar. Konfirmasi sekarang agar unggahan tidak
                terputus di tengah jalan; sesudahnya Anda kembali ke
                halaman ini dan dapat langsung melanjutkan.
            </p>
            <Link
                href={`/admin/konfirmasi-kata-sandi?tujuan=${tujuan}`}
                className={`${buttonVariants({ size: 'sm' })} mt-3`}
            >
                Konfirmasi kata sandi
            </Link>
        </div>
    );
}
