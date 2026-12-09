import { ChevronDownIcon } from 'lucide-react';
import type { ComponentProps } from 'react';

import { cn } from '@/lib/utils';

/*
 * Pilihan bawaan peramban untuk formulir panjang: tetap dapat dicari
 * dengan papan ketik dan nyaman di HP, tampilannya mengikuti Input.
 */
function NativeSelect({ className, children, ...props }: ComponentProps<'select'>) {
    return (
        <span className="relative block w-full">
            <select
                data-slot="native-select"
                className={cn(
                    'flex min-h-11 w-full min-w-0 appearance-none rounded-md border border-input bg-transparent px-3 py-2 pr-10 text-base shadow-xs transition-[color,box-shadow] outline-none disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30 [&>option]:bg-background [&>option]:text-foreground',
                    'focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring',
                    'aria-invalid:border-destructive aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40',
                    className,
                )}
                {...props}
            >
                {children}
            </select>
            <ChevronDownIcon
                aria-hidden="true"
                className="pointer-events-none absolute top-1/2 right-3 size-4 -translate-y-1/2 text-muted-foreground"
            />
        </span>
    );
}

export { NativeSelect };
