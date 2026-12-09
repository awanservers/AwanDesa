{{--
    Paginasi daftar publik. Menerima $paginator LengthAwarePaginator.
    Nomor halaman dibatasi jendela di sekitar halaman aktif agar
    daftar panjang tidak memenuhi layar HP.
--}}
@if ($paginator->hasPages())
    @php
        $aktif = $paginator->currentPage();
        $terakhir = $paginator->lastPage();
        $nomor = collect(range(
            max(1, $aktif - 2),
            min($terakhir, $aktif + 2),
        ))->push(1)->push($terakhir)->unique()->sort()->values();
    @endphp
    <nav class="paginasi" aria-label="Navigasi halaman">
        <ul>
            @if ($paginator->previousPageUrl())
                <li><a href="{{ $paginator->previousPageUrl() }}" rel="prev">Sebelumnya</a></li>
            @endif
            @foreach ($nomor as $satu)
                @if (! $loop->first && $satu > $nomor[$loop->index - 1] + 1)
                    <li><span aria-hidden="true">&hellip;</span></li>
                @endif
                <li>
                    <a href="{{ $paginator->url($satu) }}"
                        @if ($satu === $aktif) aria-current="page" @endif
                        aria-label="Halaman {{ $satu }}">{{ $satu }}</a>
                </li>
            @endforeach
            @if ($paginator->nextPageUrl())
                <li><a href="{{ $paginator->nextPageUrl() }}" rel="next">Berikutnya</a></li>
            @endif
        </ul>
    </nav>
@endif
