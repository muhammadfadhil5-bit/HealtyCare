@props(['name'])
<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="size-5 shrink-0">
    @switch($name)
        @case('clipboard')<rect x="6" y="4" width="12" height="17" rx="2"/><path d="M9 4V3h6v1M9 11l2 2 4-4M9 17h6"/>@break
        @case('eye')<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>@break
        @case('layout-dashboard')<rect x="3" y="3" width="8" height="8" rx="1"/><rect x="13" y="3" width="8" height="5" rx="1"/><rect x="13" y="10" width="8" height="11" rx="1"/><rect x="3" y="13" width="8" height="8" rx="1"/>@break
        @case('building-2')<path d="M3 21h18M5 21V5l7-3 7 3v16M9 9h.01M15 9h.01M9 13h.01M15 13h.01M10 21v-4h4v4"/>@break
        @case('activity')<path d="M3 12h4l3-8 4 16 3-8h4"/>@break
        @case('calendar-check')<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18m-13 5 2 2 4-4"/>@break
        @case('user-plus')<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m8-14a4 4 0 1 1-8 0 4 4 0 0 1 8 0m6 2v6m-3-3h6"/>@break
        @case('stethoscope')<path d="M6 3v5a4 4 0 0 0 8 0V3M4 3h4m4 0h4m-6 9v2a5 5 0 0 0 10 0v-1m0 0a2 2 0 1 0 0-4 2 2 0 0 0 0 4"/>@break
        @case('receipt')<path d="M4 3v18l3-2 3 2 2-2 3 2 2-2 3 2V3l-3 2-2-2-3 2-2-2-3 2-3-2Zm4 5h8m-8 4h8m-8 4h5"/>@break
        @case('bed-double')<path d="M3 20v-8m18 8v-8M3 16h18M5 12V7a2 2 0 0 1 2-2h3a2 2 0 0 1 2 2v5m0-3h5a3 3 0 0 1 3 3"/>@break
        @case('flask-conical')<path d="M9 3h6m-5 0v7l-5 8a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-8V3m-7 12h12"/>@break
        @case('scan')<path d="M4 7V5a1 1 0 0 1 1-1h2m10 0h2a1 1 0 0 1 1 1v2M20 17v2a1 1 0 0 1-1 1h-2m-10 0H5a1 1 0 0 1-1-1v-2M4 12h16"/>@break
        @case('pill')<path d="M10 14 14 10m-6 8 8-8a4 4 0 0 0-6-6l-8 8a4 4 0 0 0 6 6Z"/>@break
        @case('boxes')<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5m-18 5 9 5 9-5M12 8v5m0 4v5"/>@break
        @case('smile')<circle cx="12" cy="12" r="9"/><path d="M8 14s1.5 3 4 3 4-3 4-3M9 9h.01M15 9h.01"/>@break
        @case('sparkles')<path d="m12 3 1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8L12 3Zm7 11 .9 2.1L22 17l-2.1.9L19 20l-.9-2.1L16 17l2.1-.9L19 14ZM5 3l.7 1.8L7.5 5.5l-1.8.7L5 8l-.7-1.8-1.8-.7 1.8-.7L5 3Z"/>@break
        @case('baby')<circle cx="12" cy="12" r="9"/><path d="M9 10h.01M15 10h.01M9 15s1 2 3 2 3-2 3-2m-3-12v2m-7 2 2 1"/>@break
        @case('siren')<path d="M5 18h14l-1-9a6 6 0 0 0-12 0l-1 9Zm-2 3h18M12 3V1M4 5 2 3m18 2 2-2M2 12H1m22 0h-1"/>@break
        @case('shopping-cart')<circle cx="9" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2 3h2l3 12h12l3-9H5"/>@break
        @case('users')<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m8-14a4 4 0 1 1-8 0 4 4 0 0 1 8 0m4 2a4 4 0 0 1 0 8m2 4h2v-2a4 4 0 0 0-3-3.9"/>@break
        @case('user')<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>@break
        @case('database')<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.7 4 3 9 3s9-1.3 9-3V5m-18 7c0 1.7 4 3 9 3s9-1.3 9-3m-18 7c0 1.7 4 3 9 3s9-1.3 9-3"/>@break
        @case('shield-check')<path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Zm-4-11 3 3 5-5"/>@break
        @case('truck')<path d="M3 6h12v12H3zM15 10h4l3 4v4h-7m-8 0a2 2 0 1 0 4 0m8 0a2 2 0 1 0 4 0"/>@break
        @case('warehouse')<path d="m3 10 9-7 9 7v11H3V10Zm5 11v-7h8v7m-8-3h8"/>@break
        @case('landmark')<path d="m3 10 9-7 9 7M4 10h16M5 10v9m5-9v9m4-9v9m5-9v9M3 21h18"/>@break
        @case('credit-card')<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20m-15 5h3"/>@break
        @case('briefcase')<rect x="3" y="7" width="18" height="14" rx="2"/><path d="M8 7V5a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m-13 5h18m-11 0v2h4v-2"/>@break
        @case('megaphone')<path d="m3 11 18-5v12l-18-5v-2Zm0 2 2 7h4l-2-6m14-6a4 4 0 0 1 0 12"/>@break
        @case('wrench')<path d="M14 6a5 5 0 0 0-6 6l-5 5a2 2 0 0 0 3 3l5-5a5 5 0 0 0 6-6l-3 3-3-3 3-3Z"/>@break
        @case('video')<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/>@break
        @case('monitor')<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M8 21h8m-4-4v4M7 9h10m-10 4h6"/>@break
        @case('bar-chart-3')<path d="M3 3v18h18M8 16v-5m5 5V6m5 10v-8"/>@break
        @case('scroll-text')<path d="M8 21h12a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2H8m0 18a3 3 0 0 1-3-3V6a3 3 0 0 1 3-3m3 5h7m-7 4h7m-7 4h4"/>@break
        @case('map-pin')<path d="M20 10c0 5-8 12-8 12S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>@break
        @case('coins')<ellipse cx="9" cy="6" rx="6" ry="3"/><path d="M3 6v5c0 1.7 2.7 3 6 3m-6-3c0 1.7 2.7 3 6 3m6-1c3.3 0 6 1.3 6 3s-2.7 3-6 3-6-1.3-6-3 2.7-3 6-3Zm-6 3v3c0 1.7 2.7 3 6 3s6-1.3 6-3v-3"/>@break
        @case('package')<path d="m12 3 9 5-9 5-9-5 9-5Zm-9 5v9l9 5 9-5V8m-9 5v9m-4-17 9 5"/>@break
        @case('brush')<path d="m14 6 4 4m-2-6 4 4-9 9a4 4 0 0 1-3 1H5l-2 3h9l9-9a3 3 0 0 0-5-5l-2 2Z"/>@break
        @default<circle cx="12" cy="12" r="9"/><path d="M12 8v8m-4-4h8"/>
    @endswitch
</svg>
