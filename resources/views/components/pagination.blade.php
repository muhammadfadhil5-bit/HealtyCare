@props(['items', 'label' => 'data'])
<div class="mt-4 flex flex-col gap-3 md:flex-row md:items-center md:justify-between" aria-label="Navigasi halaman">
    <div class="flex flex-wrap items-center gap-3 text-sm text-base-content/75">
        <span>
            @if($items->total())
                Menampilkan {{ $items->firstItem() }}–{{ $items->lastItem() }} dari {{ $items->total() }} {{ $label }}
            @else
                Tidak ada {{ $label }} yang cocok.
            @endif
        </span>
        <form method="GET" class="flex items-center gap-2">
            @foreach(request()->except(['per_page', 'page']) as $key => $value)
                @if(is_array($value))
                    @foreach($value as $subKey => $subValue)<input type="hidden" name="{{ $key }}[{{ $subKey }}]" value="{{ $subValue }}">@endforeach
                @else
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <label for="per-page-{{ $items->currentPage() }}" class="whitespace-nowrap">Baris per halaman</label>
            <select id="per-page-{{ $items->currentPage() }}" name="per_page" class="select select-bordered select-sm min-h-11" onchange="this.form.submit()">
                @foreach([10, 20, 50] as $size)<option value="{{ $size }}" @selected($items->perPage() === $size)>{{ $size }}</option>@endforeach
            </select>
        </form>
    </div>
    @if($items->lastPage() > 1)
        @php $start = max(1, $items->currentPage() - 1); $end = min($items->lastPage(), $items->currentPage() + 1); @endphp
        <nav class="join self-start md:self-auto" aria-label="Halaman data">
            <a class="join-item btn btn-outline btn-sm {{ $items->onFirstPage() ? 'btn-disabled' : '' }}" @unless($items->onFirstPage()) href="{{ $items->previousPageUrl() }}" @endunless aria-label="Halaman sebelumnya">‹</a>
            <span class="join-item btn btn-ghost btn-sm md:hidden" aria-current="page">{{ $items->currentPage() }} / {{ $items->lastPage() }}</span>
            @foreach($items->getUrlRange($start, $end) as $page => $url)
                <a class="join-item btn btn-sm hidden md:inline-flex {{ $items->currentPage() === $page ? 'btn-primary' : 'btn-outline' }}" href="{{ $url }}" @if($items->currentPage() === $page) aria-current="page" @endif>{{ $page }}</a>
            @endforeach
            <a class="join-item btn btn-outline btn-sm {{ $items->hasMorePages() ? '' : 'btn-disabled' }}" @if($items->hasMorePages()) href="{{ $items->nextPageUrl() }}" @endif aria-label="Halaman berikutnya">›</a>
        </nav>
    @endif
</div>
