import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { MouseEventHandler, ReactNode } from 'react';

import { Button, buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

/*
 * Tombol aksi per baris tabel/daftar panel: ikon saja agar kolom Aksi
 * tidak makan tempat. Nama aksinya tetap terbaca lewat tooltip
 * (title) saat diarahkan/disentuh lama, dan lewat aria-label untuk
 * pembaca layar — keduanya menyertakan nama barisnya, mis.
 * "Hapus penduduk Budi". Ukuran sentuh 40x40px (size-10), varian
 * hapus memakai destructive-outline supaya tetap jelas merah.
 */

interface TombolAksiBarisProps {
    /** Label lengkap termasuk nama baris, untuk title + aria-label. */
    label: string;
    ikon: LucideIcon;
    /** Bila diisi, dirender sebagai tautan Inertia. */
    href?: string;
    /** Tautan <a> biasa (mis. unduhan berkas), bukan navigasi Inertia. */
    tautanPenuh?: boolean;
    onClick?: MouseEventHandler<HTMLButtonElement>;
    variant?: 'outline' | 'destructive-outline';
    disabled?: boolean;
    'aria-expanded'?: boolean;
    className?: string;
}

export function TombolAksiBaris({
    label,
    ikon: Ikon,
    href,
    tautanPenuh = false,
    onClick,
    variant = 'outline',
    disabled,
    'aria-expanded': ariaExpanded,
    className,
}: TombolAksiBarisProps) {
    const kelas = cn('size-10 min-h-10 shrink-0 p-0', className);
    const isi = <Ikon aria-hidden="true" className="size-[18px]" />;

    if (href !== undefined) {
        const kelasTautan = buttonVariants({
            variant,
            size: 'icon',
            className: kelas,
        });

        return tautanPenuh ? (
            <a
                href={href}
                title={label}
                aria-label={label}
                className={kelasTautan}
            >
                {isi}
            </a>
        ) : (
            <Link
                href={href}
                title={label}
                aria-label={label}
                className={kelasTautan}
            >
                {isi}
            </Link>
        );
    }

    return (
        <Button
            type="button"
            variant={variant}
            size="icon"
            title={label}
            aria-label={label}
            aria-expanded={ariaExpanded}
            disabled={disabled}
            onClick={onClick}
            className={kelas}
        >
            {isi}
        </Button>
    );
}

/** Wadah sebaris tombol aksi baris, rata kanan secara bawaan. */
export function AksiBaris({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('flex flex-nowrap justify-end gap-1', className)}>
            {children}
        </div>
    );
}
