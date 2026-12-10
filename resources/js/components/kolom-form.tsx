import type { ReactNode } from 'react';

import { FilterPilih } from '@/components/filter-bar';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import type { Dusun } from '@/lib/tipe-data';

interface KolomProps {
    id: string;
    label: string;
    galat?: string;
    bantuan?: string;
    className?: string;
    children: ReactNode;
}

/** Satu kolom formulir: label terlihat, bantuan, dan galat di bawahnya. */
function Kolom({ id, label, galat, bantuan, className, children }: KolomProps) {
    return (
        <div className={`flex min-w-0 flex-col gap-1.5 ${className ?? ''}`}>
            <Label htmlFor={id} className="text-xs font-medium text-muted-foreground">{label}</Label>
            {children}
            {bantuan && !galat && (
                <p className="text-xs leading-snug text-muted-foreground">{bantuan}</p>
            )}
            {galat && (
                <p id={`galat-${id}`} role="alert" className="text-xs text-destructive">
                    {galat}
                </p>
            )}
        </div>
    );
}

export interface NilaiWilayah {
    dusun_id: string;
    rw_id: string;
    rt_id: string;
}

interface PilihanWilayahProps {
    wilayah: Dusun[];
    nilai: NilaiWilayah;
    onUbah: (nilai: NilaiWilayah) => void;
    galat: Partial<Record<'dusun_id' | 'rw_id' | 'rt_id', string>>;
    /** Label pilihan kosong; kosong berarti wilayah wajib dipilih. */
    labelKosong?: string;
    awalanId?: string;
    /** Mode filter satu baris: dropdown ringkas tanpa label besar. */
    ringkas?: boolean;
}

/*
 * Pilihan dusun, RW, RT berjenjang: RW hanya dari dusun terpilih dan
 * RT hanya dari RW terpilih, sesuai validasi hierarki di server.
 */
function PilihanWilayah({
    wilayah,
    nilai,
    onUbah,
    galat,
    labelKosong,
    awalanId = '',
    ringkas = false,
}: PilihanWilayahProps) {
    const dusunTerpilih = wilayah.find((d) => String(d.id) === nilai.dusun_id);
    const rwTerpilih = dusunTerpilih?.rw.find(
        (r) => String(r.id) === nilai.rw_id,
    );

    if (ringkas) {
        return (
            <>
                <FilterPilih
                    id={`${awalanId}dusun_id`}
                    label="Dusun"
                    value={nilai.dusun_id}
                    onChange={(nilaiBaru) =>
                        onUbah({ dusun_id: nilaiBaru, rw_id: '', rt_id: '' })
                    }
                >
                    <option value="">Semua dusun</option>
                    {wilayah.map((dusun) => (
                        <option key={dusun.id} value={dusun.id}>
                            {dusun.nama}
                        </option>
                    ))}
                </FilterPilih>
                <FilterPilih
                    id={`${awalanId}rw_id`}
                    label="RW"
                    value={nilai.rw_id}
                    disabled={!dusunTerpilih}
                    onChange={(nilaiBaru) =>
                        onUbah({ ...nilai, rw_id: nilaiBaru, rt_id: '' })
                    }
                >
                    <option value="">Semua RW</option>
                    {(dusunTerpilih?.rw ?? []).map((rw) => (
                        <option key={rw.id} value={rw.id}>
                            RW {rw.nama}
                        </option>
                    ))}
                </FilterPilih>
                <FilterPilih
                    id={`${awalanId}rt_id`}
                    label="RT"
                    value={nilai.rt_id}
                    disabled={!rwTerpilih}
                    onChange={(nilaiBaru) =>
                        onUbah({ ...nilai, rt_id: nilaiBaru })
                    }
                >
                    <option value="">Semua RT</option>
                    {(rwTerpilih?.rt ?? []).map((rt) => (
                        <option key={rt.id} value={rt.id}>
                            RT {rt.nama}
                        </option>
                    ))}
                </FilterPilih>
            </>
        );
    }

    return (
        <>
            <Kolom id={`${awalanId}dusun_id`} label="Dusun" galat={galat.dusun_id}>
                <NativeSelect
                    id={`${awalanId}dusun_id`}
                    value={nilai.dusun_id}
                    aria-invalid={Boolean(galat.dusun_id)}
                    onChange={(e) =>
                        onUbah({ dusun_id: e.target.value, rw_id: '', rt_id: '' })
                    }
                >
                    <option value="">{labelKosong ?? 'Pilih dusun'}</option>
                    {wilayah.map((dusun) => (
                        <option key={dusun.id} value={dusun.id}>
                            {dusun.nama}
                        </option>
                    ))}
                </NativeSelect>
            </Kolom>
            <Kolom id={`${awalanId}rw_id`} label="RW" galat={galat.rw_id}>
                <NativeSelect
                    id={`${awalanId}rw_id`}
                    value={nilai.rw_id}
                    disabled={!dusunTerpilih}
                    aria-invalid={Boolean(galat.rw_id)}
                    onChange={(e) =>
                        onUbah({ ...nilai, rw_id: e.target.value, rt_id: '' })
                    }
                >
                    <option value="">
                        {labelKosong ?? (dusunTerpilih ? 'Pilih RW' : 'Pilih dusun dahulu')}
                    </option>
                    {(dusunTerpilih?.rw ?? []).map((rw) => (
                        <option key={rw.id} value={rw.id}>
                            RW {rw.nama}
                        </option>
                    ))}
                </NativeSelect>
            </Kolom>
            <Kolom id={`${awalanId}rt_id`} label="RT" galat={galat.rt_id}>
                <NativeSelect
                    id={`${awalanId}rt_id`}
                    value={nilai.rt_id}
                    disabled={!rwTerpilih}
                    aria-invalid={Boolean(galat.rt_id)}
                    onChange={(e) => onUbah({ ...nilai, rt_id: e.target.value })}
                >
                    <option value="">
                        {labelKosong ?? (rwTerpilih ? 'Pilih RT' : 'Pilih RW dahulu')}
                    </option>
                    {(rwTerpilih?.rt ?? []).map((rt) => (
                        <option key={rt.id} value={rt.id}>
                            RT {rt.nama}
                        </option>
                    ))}
                </NativeSelect>
            </Kolom>
        </>
    );
}

export { Kolom, PilihanWilayah };
