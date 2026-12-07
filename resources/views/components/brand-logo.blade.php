@props(['size' => 'size-16'])
{{-- Logo HealtyCare: palang medis putih di kotak bergradasi hijau. --}}
<svg {{ $attributes->merge(['class' => $size]) }} viewBox="0 0 64 64" role="img" aria-label="Logo HealtyCare" xmlns="http://www.w3.org/2000/svg">
    <defs>
        <linearGradient id="hc-bg" x1="8" y1="4" x2="56" y2="60" gradientUnits="userSpaceOnUse">
            <stop offset="0" stop-color="#3aa58f"/>
            <stop offset="1" stop-color="#0b5f56"/>
        </linearGradient>
        <filter id="hc-shadow" x="-20%" y="-20%" width="140%" height="150%">
            <feDropShadow dx="0" dy="2" stdDeviation="2" flood-color="#04332e" flood-opacity=".25"/>
        </filter>
    </defs>
    <rect x="2" y="2" width="60" height="60" rx="16" fill="url(#hc-bg)"/>
    <path d="M26 15h12a2 2 0 0 1 2 2v9h9a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-9v9a2 2 0 0 1-2 2H26a2 2 0 0 1-2-2v-9h-9a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h9v-9a2 2 0 0 1 2-2Z" fill="#fff" filter="url(#hc-shadow)"/>
    <circle cx="32" cy="32" r="3.2" fill="#0b5f56"/>
</svg>
