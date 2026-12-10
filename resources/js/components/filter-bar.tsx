import { RotateCcwIcon, SearchIcon } from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect } from '@/components/ui/native-select';
import { cn } from '@/lib/utils';

/*
 * Bar filter tabel panel satu baris ringkas: cari langsung
 * mengetik (debounce di halaman), dropdown tanpa label besar
 * (aria-label saja), tanpa tombol Terapkan. Di HP barisnya
 * digeser menyamping, tidak menumpuk jadi blok tinggi.
 */
export function FilterBar({
    children,
    className,
}: {
    children: ReactNode;
    className?: string;
}) {
    return (
        <div
            role="search"
            className={cn(
                'mt-4 flex items-center gap-2 overflow-x-auto pb-1 [-ms-overflow-style:none] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function FilterCari({
    id,
    label,
    value,
    placeholder,
    onChange,
    className,
}: {
    id: string;
    label: string;
    value: string;
    placeholder: string;
    onChange: (nilai: string) => void;
    className?: string;
}) {
    return (
        <div className={cn('relative min-w-52 flex-1 sm:max-w-xs', className)}>
            <SearchIcon
                className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                aria-hidden="true"
            />
            <Input
                id={id}
                type="search"
                aria-label={label}
                value={value}
                placeholder={placeholder}
                className="h-9 pl-8"
                onChange={(e) => onChange(e.target.value)}
            />
        </div>
    );
}

export function FilterPilih({
    id,
    label,
    value,
    onChange,
    children,
    className,
    disabled,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (nilai: string) => void;
    children: ReactNode;
    className?: string;
    disabled?: boolean;
}) {
    return (
        <div className="shrink-0">
            <NativeSelect
                id={id}
                aria-label={label}
                title={label}
                value={value}
                disabled={disabled}
                className={cn('h-9 min-h-9 w-auto py-1 text-sm', className)}
                onChange={(e) => onChange(e.target.value)}
            >
                {children}
            </NativeSelect>
        </div>
    );
}

export function FilterTanggal({
    id,
    label,
    value,
    onChange,
}: {
    id: string;
    label: string;
    value: string;
    onChange: (nilai: string) => void;
}) {
    // Format Indonesia dd/mm/yyyy; input date bawaan peramban
    // mengikuti locale perangkat (sering mm/dd/yyyy) dan
    // membingungkan perangkat desa. Nilai ke server tetap ISO.
    const keTampil = (iso: string) => {
        const cocok = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso);
        return cocok ? `${cocok[3]}/${cocok[2]}/${cocok[1]}` : '';
    };
    const [teks, setTeks] = useState(keTampil(value));
    useEffect(() => setTeks(keTampil(value)), [value]);
    return (
        <Input
            id={id}
            type="text"
            inputMode="numeric"
            aria-label={`${label} (dd/mm/yyyy)`}
            title={label}
            placeholder="dd/mm/yyyy"
            value={teks}
            className="h-9 w-32 shrink-0 text-sm"
            onChange={(e) => {
                const mentah = e.target.value;
                setTeks(mentah);
                if (mentah.trim() === '') {
                    onChange('');
                    return;
                }
                const cocok = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(
                    mentah.trim(),
                );
                if (cocok) {
                    const [, hari, bulan, tahun] = cocok;
                    const tanggal = new Date(
                        Number(tahun),
                        Number(bulan) - 1,
                        Number(hari),
                    );
                    if (
                        tanggal.getFullYear() === Number(tahun) &&
                        tanggal.getMonth() === Number(bulan) - 1 &&
                        tanggal.getDate() === Number(hari)
                    ) {
                        onChange(`${tahun}-${bulan}-${hari}`);
                    }
                }
            }}
        />
    );
}

/** Tombol reset kecil, hanya tampil bila filter aktif. */
export function FilterReset({ onClick }: { onClick: () => void }) {
    return (
        <Button
            type="button"
            variant="ghost"
            size="sm"
            className="h-9 shrink-0 px-2 text-muted-foreground"
            onClick={onClick}
        >
            <RotateCcwIcon className="size-4" aria-hidden="true" />
            Reset
        </Button>
    );
}
