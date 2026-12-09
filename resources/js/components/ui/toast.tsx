import { Toaster as Sonner, toast } from 'sonner';
import type { ComponentProps } from 'react';

import { useTheme } from '@/lib/theme';

/*
 * Wadah toast mengikuti tema aktif. Panggil toast.success(...) dan
 * kawan-kawannya dari layar mana pun; wadah ini dipasang sekali di
 * AdminLayout.
 */
function Toaster(props: ComponentProps<typeof Sonner>) {
    const { tema } = useTheme();

    return (
        <Sonner
            theme={tema}
            position="bottom-right"
            mobileOffset={{ bottom: '6rem' }}
            closeButton
            toastOptions={{
                classNames: {
                    toast: 'group toast group-[.toaster]:border-border group-[.toaster]:bg-card group-[.toaster]:text-card-foreground group-[.toaster]:shadow-lg',
                    description: 'group-[.toast]:text-muted-foreground',
                    actionButton:
                        'group-[.toast]:bg-primary group-[.toast]:text-primary-foreground',
                    cancelButton:
                        'group-[.toast]:bg-muted group-[.toast]:text-muted-foreground',
                },
            }}
            {...props}
        />
    );
}

export { Toaster, toast };
