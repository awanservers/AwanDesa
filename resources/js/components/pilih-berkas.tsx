import { FileUpIcon, XIcon } from 'lucide-react';
import { useRef } from 'react';

import { Button } from '@/components/ui/button';

function formatUkuran(byte: number): string {
    if (byte >= 1048576) {
        return `${(byte / 1048576).toFixed(1).replace('.', ',')} MB`;
    }
    return `${Math.max(1, Math.round(byte / 1024))} KB`;
}

interface PilihBerkasProps {
    id: string;
    accept: string;
    berkas: File | null;
    onPilih: (berkas: File | null) => void;
    disabled?: boolean;
    /** Teks saat belum ada berkas, mis. "Belum ada paket dipilih". */
    teksKosong?: string;
    ariaInvalid?: boolean;
    ariaDescribedBy?: string;
}

/**
 * Tombol unggah berbahasa Indonesia: input file bawaan browser
 * ("Choose File / No file chosen") disembunyikan, diganti tombol
 * "Pilih berkas" dan nama + ukuran berkas terpilih.
 */
export function PilihBerkas({
    id,
    accept,
    berkas,
    onPilih,
    disabled = false,
    teksKosong = 'Belum ada berkas dipilih',
    ariaInvalid,
    ariaDescribedBy,
}: PilihBerkasProps) {
    const inputRef = useRef<HTMLInputElement>(null);

    return (
        <div className="flex min-h-11 flex-wrap items-center gap-3">
            <input
                ref={inputRef}
                id={id}
                type="file"
                accept={accept}
                className="sr-only"
                tabIndex={-1}
                disabled={disabled}
                onChange={(e) => onPilih(e.target.files?.[0] ?? null)}
            />
            <Button
                type="button"
                variant="outline"
                disabled={disabled}
                aria-invalid={ariaInvalid}
                aria-describedby={ariaDescribedBy}
                onClick={() => inputRef.current?.click()}
            >
                <FileUpIcon aria-hidden />
                {berkas ? 'Ganti berkas' : 'Pilih berkas'}
            </Button>
            {berkas ? (
                <span className="flex min-w-0 items-center gap-2 text-sm">
                    <span className="min-w-0">
                        <span className="block break-all font-medium">
                            {berkas.name}
                        </span>
                        <span className="text-muted-foreground">
                            {formatUkuran(berkas.size)}
                        </span>
                    </span>
                    <button
                        type="button"
                        disabled={disabled}
                        aria-label={`Hapus pilihan ${berkas.name}`}
                        className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-md text-muted-foreground hover:bg-accent hover:text-foreground disabled:opacity-50"
                        onClick={() => {
                            if (inputRef.current) {
                                inputRef.current.value = '';
                            }
                            onPilih(null);
                        }}
                    >
                        <XIcon aria-hidden className="size-4" />
                    </button>
                </span>
            ) : (
                <span className="text-sm text-muted-foreground">
                    {teksKosong}
                </span>
            )}
        </div>
    );
}
