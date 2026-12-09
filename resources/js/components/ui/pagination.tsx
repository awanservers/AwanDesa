import { Link } from '@inertiajs/react';
import { ChevronLeftIcon, ChevronRightIcon } from 'lucide-react';
import type { ComponentProps } from 'react';

import { buttonVariants } from '@/components/ui/button';
import { cn } from '@/lib/utils';

function Pagination({ className, ...props }: ComponentProps<'nav'>) {
    return (
        <nav
            role="navigation"
            aria-label="Navigasi halaman"
            data-slot="pagination"
            className={cn('mx-auto flex w-full justify-center', className)}
            {...props}
        />
    );
}

function PaginationContent({
    className,
    ...props
}: ComponentProps<'ul'>) {
    return (
        <ul
            data-slot="pagination-content"
            className={cn('flex flex-wrap items-center gap-1', className)}
            {...props}
        />
    );
}

function PaginationItem({ ...props }: ComponentProps<'li'>) {
    return <li data-slot="pagination-item" {...props} />;
}

interface PaginationLinkProps {
    isActive?: boolean;
    href: string;
    className?: string;
    children: React.ReactNode;
    'aria-label'?: string;
}

function PaginationLink({
    className,
    isActive,
    href,
    children,
    ...props
}: PaginationLinkProps) {
    return (
        <Link
            href={href}
            preserveScroll
            aria-current={isActive ? 'page' : undefined}
            data-slot="pagination-link"
            data-active={isActive}
            className={cn(
                buttonVariants({
                    variant: isActive ? 'default' : 'ghost',
                    size: 'icon',
                }),
                'min-w-11 px-2',
                className,
            )}
            {...props}
        >
            {children}
        </Link>
    );
}

function PaginationPrevious({
    className,
    href,
    ...props
}: Omit<PaginationLinkProps, 'children'>) {
    return (
        <PaginationLink
            href={href}
            aria-label="Ke halaman sebelumnya"
            className={cn('w-auto gap-1 px-3', className)}
            {...props}
        >
            <ChevronLeftIcon aria-hidden="true" />
            <span className="hidden sm:block">Sebelumnya</span>
        </PaginationLink>
    );
}

function PaginationNext({
    className,
    href,
    ...props
}: Omit<PaginationLinkProps, 'children'>) {
    return (
        <PaginationLink
            href={href}
            aria-label="Ke halaman berikutnya"
            className={cn('w-auto gap-1 px-3', className)}
            {...props}
        >
            <span className="hidden sm:block">Berikutnya</span>
            <ChevronRightIcon aria-hidden="true" />
        </PaginationLink>
    );
}

function PaginationEllipsis({
    className,
    ...props
}: ComponentProps<'span'>) {
    return (
        <span
            aria-hidden="true"
            data-slot="pagination-ellipsis"
            className={cn(
                'flex size-11 items-center justify-center text-muted-foreground',
                className,
            )}
            {...props}
        >
            …
        </span>
    );
}

/** Bentuk tautan dari paginator Laravel (LengthAwarePaginator). */
export interface TautanHalaman {
    url: string | null;
    label: string;
    active: boolean;
}

/*
 * Pagination siap pakai untuk data Laravel: terima `links` dari
 * paginator, sisanya diurus di sini. Tautan tanpa url (ujung rentang)
 * tampil nonaktif, bukan tombol palsu.
 */
function PaginationDariLaravel({
    links,
    className,
}: {
    links: TautanHalaman[];
    className?: string;
}) {
    if (links.length <= 3) {
        return null;
    }

    return (
        <Pagination className={className}>
            <PaginationContent>
                {links.map((tautan, indeks) => {
                    const labelBersih = tautan.label
                        .replace(/&laquo;|&raquo;/g, '')
                        .trim();
                    const pertama = indeks === 0;
                    const terakhir = indeks === links.length - 1;

                    if (tautan.url === null) {
                        return (
                            <PaginationItem key={indeks}>
                                <span
                                    aria-disabled="true"
                                    className={cn(
                                        buttonVariants({
                                            variant: 'ghost',
                                            size: 'icon',
                                        }),
                                        'min-w-11 cursor-not-allowed px-2 opacity-50',
                                    )}
                                >
                                    {pertama ? (
                                        <>
                                            <ChevronLeftIcon aria-hidden="true" />
                                            <span className="sr-only">
                                                Halaman sebelumnya tidak
                                                tersedia
                                            </span>
                                        </>
                                    ) : terakhir ? (
                                        <>
                                            <ChevronRightIcon aria-hidden="true" />
                                            <span className="sr-only">
                                                Halaman berikutnya tidak
                                                tersedia
                                            </span>
                                        </>
                                    ) : (
                                        labelBersih
                                    )}
                                </span>
                            </PaginationItem>
                        );
                    }

                    if (pertama) {
                        return (
                            <PaginationItem key={indeks}>
                                <PaginationPrevious href={tautan.url} />
                            </PaginationItem>
                        );
                    }

                    if (terakhir) {
                        return (
                            <PaginationItem key={indeks}>
                                <PaginationNext href={tautan.url} />
                            </PaginationItem>
                        );
                    }

                    if (labelBersih === '...') {
                        return (
                            <PaginationItem key={indeks}>
                                <PaginationEllipsis />
                            </PaginationItem>
                        );
                    }

                    return (
                        <PaginationItem key={indeks}>
                            <PaginationLink
                                href={tautan.url}
                                isActive={tautan.active}
                                aria-label={`Ke halaman ${labelBersih}`}
                            >
                                {labelBersih}
                            </PaginationLink>
                        </PaginationItem>
                    );
                })}
            </PaginationContent>
        </Pagination>
    );
}

export {
    Pagination,
    PaginationContent,
    PaginationDariLaravel,
    PaginationEllipsis,
    PaginationItem,
    PaginationLink,
    PaginationNext,
    PaginationPrevious,
};
