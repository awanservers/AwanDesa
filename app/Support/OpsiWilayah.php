<?php

namespace App\Support;

use App\Models\Dusun;
use App\Models\Rt;
use App\Models\Rw;
use Illuminate\Validation\ValidationException;

/** Pilihan wilayah berjenjang dan pemeriksaan konsistensi hierarkinya. */
class OpsiWilayah
{
    /**
     * @return list<array{id: int, nama: string, rw: list<array{id: int, dusun_id: int, nama: string, rt: list<array{id: int, rw_id: int, nama: string}>}>}>
     */
    public static function daftar(): array
    {
        return Dusun::query()
            ->with(['rw' => fn ($query) => $query->orderBy('nama')->with([
                'rt' => fn ($query) => $query->orderBy('nama'),
            ])])
            ->orderBy('nama')
            ->get()
            ->map(fn (Dusun $dusun): array => [
                'id' => $dusun->id,
                'nama' => $dusun->nama,
                'rw' => $dusun->rw->map(fn (Rw $rw): array => [
                    'id' => $rw->id,
                    'dusun_id' => $rw->dusun_id,
                    'nama' => $rw->nama,
                    'rt' => $rw->rt->map(fn (Rt $rt): array => [
                        'id' => $rt->id,
                        'rw_id' => $rt->rw_id,
                        'nama' => $rt->nama,
                    ])->all(),
                ])->all(),
            ])
            ->all();
    }

    /**
     * RT harus milik RW yang dipilih dan RW harus milik dusun yang
     * dipilih. Bila $wajib false, ketiganya boleh kosong bersama-sama,
     * tetapi isian sebagian tetap harus konsisten.
     */
    public static function pastikanHierarki(
        ?int $dusunId,
        ?int $rwId,
        ?int $rtId,
        bool $wajib,
    ): void {
        if (! $wajib && $dusunId === null && $rwId === null && $rtId === null) {
            return;
        }
        if ($dusunId === null || $rwId === null || $rtId === null) {
            throw ValidationException::withMessages([
                'dusun_id' => 'Dusun, RW, dan RT harus dipilih lengkap.',
            ]);
        }

        $rw = Rw::find($rwId);
        if ($rw === null || $rw->dusun_id !== $dusunId) {
            throw ValidationException::withMessages([
                'rw_id' => 'RW yang dipilih bukan bagian dari dusun tersebut.',
            ]);
        }
        $rt = Rt::find($rtId);
        if ($rt === null || $rt->rw_id !== $rwId) {
            throw ValidationException::withMessages([
                'rt_id' => 'RT yang dipilih bukan bagian dari RW tersebut.',
            ]);
        }
    }
}
