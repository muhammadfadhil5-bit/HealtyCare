@if(auth()->check() && in_array(auth()->user()->role, ['registration', 'outlet_admin'], true))
<div data-booking-notifications class="relative">
    <button type="button" data-notification-toggle class="btn btn-ghost btn-square btn-sm relative text-neutral-content/70 hover:bg-white/10 hover:text-white" aria-label="Notifikasi booking" aria-expanded="false">
        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="size-5"><path stroke-linecap="round" stroke-linejoin="round" d="M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9ZM10 21h4"/></svg>
        <span data-notification-bell-count class="badge badge-error badge-xs absolute -right-1 -top-1 hidden">0</span>
    </button>
    <section data-notification-panel class="fixed left-3 top-20 z-50 hidden lg:left-[17.75rem] lg:top-5 w-[min(92vw,390px)] overflow-hidden rounded-xl border border-base-300 bg-base-100 text-base-content shadow-xl">
        <header class="flex items-center justify-between gap-3 border-b border-base-300 p-3"><div><h2 class="font-semibold">Booking masuk</h2><p class="text-xs text-base-content/60"><span data-notification-panel-count>0</span> belum dibaca</p></div><button type="button" data-notification-sound class="btn btn-ghost btn-xs" aria-pressed="true">Suara: aktif</button></header>
        <div data-notification-list class="max-h-[65vh] overflow-y-auto"><p class="p-5 text-center text-sm text-base-content/60">Memuat notifikasi…</p></div>
        <footer class="border-t border-base-300 p-2 text-right"><a href="{{ route('bookingdesk.index') }}" class="link link-primary text-sm">Buka Booking masuk</a></footer>
    </section>
</div>
<script>
(() => {
    const root = document.querySelector('[data-booking-notifications]');
    if (!root || root.dataset.initialized) return;
    root.dataset.initialized = 'true';
    const toggle = root.querySelector('[data-notification-toggle]');
    const panel = root.querySelector('[data-notification-panel]');
    const list = root.querySelector('[data-notification-list]');
    const badge = root.querySelector('[data-notification-bell-count]');
    const soundButton = root.querySelector('[data-notification-sound]');
    const endpoint = @json(route('bookingdesk.notifications.index'));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let soundOn = localStorage.getItem('bookingBookingSound') !== 'off';
    let knownIds = null;
    const updateSoundLabel = () => { soundButton.textContent = `Suara: ${soundOn ? 'aktif' : 'mati'}`; soundButton.setAttribute('aria-pressed', soundOn ? 'true' : 'false'); };
    const playSound = () => {
        if (!soundOn) return;
        try {
            const Audio = window.AudioContext || window.webkitAudioContext;
            if (!Audio) return;
            const context = new Audio();
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            oscillator.type = 'sine'; oscillator.frequency.value = 880;
            gain.gain.setValueAtTime(0.0001, context.currentTime); gain.gain.exponentialRampToValueAtTime(0.15, context.currentTime + 0.03); gain.gain.exponentialRampToValueAtTime(0.0001, context.currentTime + 0.35);
            oscillator.connect(gain); gain.connect(context.destination); oscillator.start(); oscillator.stop(context.currentTime + 0.36);
            oscillator.onended = () => context.close();
        } catch (_) {}
    };
    const escapeHtml = (value) => { const node = document.createElement('span'); node.textContent = value ?? ''; return node.innerHTML; };
    const render = (data) => {
        const count = Number(data.unread_count || 0);
        badge.textContent = count > 99 ? '99+' : count;
        badge.classList.toggle('hidden', count < 1);
        document.querySelectorAll('[data-booking-sidebar-badge]').forEach((node) => {
            node.textContent = count > 99 ? '99+' : count;
            node.classList.toggle('hidden', count < 1);
        });
        root.querySelector('[data-notification-panel-count]').textContent = count;
        if (!data.notifications?.length) { list.innerHTML = '<p class="p-5 text-center text-sm text-base-content/60">Belum ada notifikasi booking.</p>'; return; }
        list.innerHTML = data.notifications.map((item) => `<article class="flex gap-2 border-b border-base-200 p-3 ${item.is_read ? '' : 'bg-primary/5'}"><a class="min-w-0 flex-1 ${item.is_read ? 'font-normal' : 'font-semibold'}" href="${item.open_url}"><span class="block truncate">${escapeHtml(item.booking_code)} · ${escapeHtml(item.patient_name)}</span><span class="mt-1 block text-xs text-base-content/65">${escapeHtml(item.poli)} · ${escapeHtml(item.doctor)}<br>${escapeHtml(item.visit_date)} ${escapeHtml(item.visit_time)} · ${escapeHtml(item.status)}</span></a><div class="flex shrink-0 flex-col gap-1"><button type="button" class="btn btn-ghost btn-xs" data-archive="${item.id}" aria-label="Arsipkan">Arsip</button><button type="button" class="btn btn-ghost btn-xs text-error" data-delete="${item.id}" aria-label="Hapus">Hapus</button></div></article>`).join('');
    };
    const refresh = async () => {
        try {
            const response = await fetch(endpoint, {headers:{Accept:'application/json'}, cache:'no-store'});
            if (!response.ok) return;
            const data = await response.json();
            const ids = new Set((data.notifications || []).map((item) => String(item.id)));
            if (knownIds !== null && [...ids].some((id) => !knownIds.has(id))) playSound();
            knownIds = ids;
            render(data);
        } catch (_) {}
    };
    toggle.addEventListener('click', () => { panel.classList.toggle('hidden'); toggle.setAttribute('aria-expanded', panel.classList.contains('hidden') ? 'false' : 'true'); if (!panel.classList.contains('hidden')) refresh(); });
    soundButton.addEventListener('click', () => { soundOn = !soundOn; localStorage.setItem('bookingBookingSound', soundOn ? 'on' : 'off'); updateSoundLabel(); if (soundOn) playSound(); });
    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-archive], [data-delete]');
        if (!button) return;
        const deleting = button.hasAttribute('data-delete');
        const id = button.getAttribute(deleting ? 'data-delete' : 'data-archive');
        const response = await fetch(`${@json(url('/booking-desk/notifications'))}/${id}${deleting ? '' : '/archive'}`, {method: deleting ? 'DELETE' : 'POST', headers:{Accept:'application/json','X-CSRF-TOKEN':csrf}});
        if (response.ok) refresh();
    });
    document.addEventListener('click', (event) => { if (!root.contains(event.target)) { panel.classList.add('hidden'); toggle.setAttribute('aria-expanded','false'); } });
    updateSoundLabel(); refresh(); setInterval(refresh, 5000);
})();
</script>
@endif
