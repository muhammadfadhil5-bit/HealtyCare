@props(['items' => []])
{{-- Tab navigasi submenu: satu baris, bisa digeser di layar sempit. items: [['label' => .., 'url' => .., 'active' => bool, 'count' => ?int]] --}}
<nav class="mb-4 overflow-x-auto [scrollbar-width:thin]" aria-label="Submenu">
    <div role="tablist" class="tabs tabs-box tabs-sm w-max flex-nowrap bg-base-100 shadow-sm">
        @foreach($items as $it)
            <a role="tab" href="{{ $it['url'] }}" @if($it['active'] ?? false) aria-current="page" @endif class="tab whitespace-nowrap {{ ($it['active'] ?? false) ? 'tab-active' : '' }}">{{ $it['label'] }}@isset($it['count'])<span class="badge badge-xs badge-ghost ml-1.5">{{ $it['count'] }}</span>@endisset</a>
        @endforeach
    </div>
</nav>
