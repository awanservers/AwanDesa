import { useEffect, useState } from 'react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';

interface DialogHapusProps {
    terbuka: boolean;
    judul: string;
    keterangan: string;
    memproses: boolean;
    galat?: string;
    onTutup: () => void;
    onHapus: (alasan: string) => void;
}

/*
 * Konfirmasi hapus lunak dengan alasan wajib. Alasan tersimpan pada
 * data dan tercatat di audit log.
 */
function DialogHapus({
    terbuka,
    judul,
    keterangan,
    memproses,
    galat,
    onTutup,
    onHapus,
}: DialogHapusProps) {
    const [alasan, setAlasan] = useState('');
    const [galatLokal, setGalatLokal] = useState<string | undefined>();

    useEffect(() => {
        if (terbuka) {
            setAlasan('');
            setGalatLokal(undefined);
        }
    }, [terbuka]);

    function kirim() {
        if (alasan.trim().length < 3) {
            setGalatLokal('Alasan penghapusan wajib diisi, minimal 3 karakter.');
            return;
        }
        onHapus(alasan.trim());
    }

    const pesanGalat = galat ?? galatLokal;

    return (
        <Dialog
            open={terbuka}
            onOpenChange={(buka) => {
                if (!buka) {
                    onTutup();
                }
            }}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{judul}</DialogTitle>
                    <DialogDescription>{keterangan}</DialogDescription>
                </DialogHeader>
                <div className="flex flex-col gap-2">
                    <Label htmlFor="alasan_hapus">Alasan penghapusan</Label>
                    <textarea
                        id="alasan_hapus"
                        value={alasan}
                        onChange={(e) => setAlasan(e.target.value)}
                        rows={3}
                        maxLength={255}
                        aria-invalid={Boolean(pesanGalat)}
                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring aria-invalid:border-destructive md:text-sm dark:bg-input/30"
                        placeholder="Contoh: data ganda, sudah tercatat dengan NIK yang benar"
                    />
                    {pesanGalat && (
                        <p role="alert" className="text-sm text-destructive">
                            {pesanGalat}
                        </p>
                    )}
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onTutup}>
                        Batal
                    </Button>
                    <Button
                        type="button"
                        variant="destructive"
                        disabled={memproses}
                        onClick={kirim}
                    >
                        {memproses ? 'Menghapus…' : 'Hapus Data'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export { DialogHapus };
