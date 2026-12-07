<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <title>Layar Antrian</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        body{margin:0;background:#071e27;color:#f4fbfb;font-family:Inter,ui-sans-serif,system-ui,sans-serif}.queue-screen{min-height:100vh;padding:clamp(20px,4vw,56px);background:radial-gradient(ellipse at 80% 0%,#15505a 0,transparent 42%),#071e27}.queue-top{display:flex;align-items:center;justify-content:space-between;gap:24px;border-bottom:1px solid #ffffff24;padding-bottom:24px}.queue-brand{font-size:clamp(24px,3vw,42px);font-weight:700;letter-spacing:-.03em}.queue-date{color:#afc4c8;font-size:15px}.queue-clock{font-size:clamp(28px,4vw,52px);font-weight:700;font-variant-numeric:tabular-nums}.queue-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,340px),1fr));gap:20px;margin-top:32px}.poli-card{border:1px solid #ffffff22;border-radius:20px;background:#ffffff08;overflow:hidden}.poli-head{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:20px 22px;border-bottom:1px solid #ffffff1c}.poli-head h2{margin:0;font-size:clamp(21px,2vw,28px)}.poli-count{color:#afc4c8;font-size:13px}.poli-current{padding:22px;background:#0c514e}.poli-current-label,.poli-detail-label{color:#afc4c8;font-size:13px}.poli-current-number{margin-top:6px;font-size:clamp(42px,6vw,68px);font-weight:800;line-height:1;color:#fff;font-variant-numeric:tabular-nums}.poli-details{display:grid;grid-template-columns:1fr 1fr;gap:0}.poli-detail{padding:18px 22px;border-top:1px solid #ffffff18}.poli-detail-number{margin-top:5px;font-size:clamp(25px,3vw,36px);font-weight:750;color:#63e1cf;font-variant-numeric:tabular-nums}.poli-empty{padding:32px 22px;color:#afc4c8}.queue-footer{display:flex;justify-content:space-between;gap:16px;margin-top:26px;color:#afc4c8;font-size:13px}.queue-error{color:#ffb1a9}@media(max-width:600px){.queue-top{align-items:flex-start;flex-direction:column}.poli-head,.poli-current,.poli-detail{padding:16px}.queue-footer{flex-direction:column}}
        .poli-card.flash{animation:flash 1.1s ease-in-out 4}.poli-card.flash .poli-current{background:#f5b301;color:#071e27}.poli-card.flash .poli-current-number,.poli-card.flash .poli-current-label,.poli-card.flash .poli-room{color:#071e27}.poli-room{margin-top:8px;font-size:clamp(18px,2vw,26px);font-weight:700;color:#fff}@keyframes flash{50%{transform:scale(1.02)}}.triage-call{margin-top:24px;display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px}.triage-card{border-radius:20px;padding:20px 24px;background:#0f3a44;border:1px solid #ffffff24}.triage-card.calling{background:#f5b301;color:#071e27;border-color:transparent;animation:pulse 1.2s ease-in-out 3}.triage-label{font-size:14px;letter-spacing:.12em;font-weight:700;opacity:.8}.triage-number{font-size:clamp(48px,7vw,96px);font-weight:800;line-height:1.05}.triage-room{font-size:clamp(20px,2.4vw,32px);font-weight:700}@keyframes pulse{50%{transform:scale(1.03)}}.sound-gate{position:fixed;inset:0;z-index:50;display:grid;place-items:center;background:#071e27e8}.sound-gate button{border:0;border-radius:20px;padding:28px 44px;background:#f5b301;color:#071e27;font-size:clamp(22px,3vw,34px);font-weight:800;cursor:pointer}.sound-gate p{margin-top:16px;color:#afc4c8;text-align:center}.sound-state{cursor:pointer;background:none;border:1px solid #ffffff33;border-radius:999px;color:#afc4c8;padding:4px 12px;font:inherit}
    </style>
</head>
<body>
<main class="queue-screen">
    <header class="queue-top"><div><div id="clinic-name" class="queue-brand">Layar Antrian</div><div id="queue-date" class="queue-date"></div></div><time id="queue-clock" class="queue-clock">--:--:--</time></header>
    <div id="queue-alert" hidden role="alert" style="margin-top:20px;border-radius:14px;padding:14px 18px;background:#7f1d1d;color:#fff;font-weight:700"></div>
    <section id="poli-grid" class="queue-grid" aria-live="polite"><div class="poli-empty">Memuat antrian…</div></section>
    <footer class="queue-footer"><span>Mohon perhatikan nomor antrian dan panggilan Anda.</span><span><button type="button" id="sound-state" class="sound-state" onclick="testSound()">🔇 Suara belum aktif</button> <span style="opacity:.7">· Suara: <span data-voice-name>—</span></span></span><span id="queue-updated">Menghubungkan…</span></footer>
</main>
<x-queue-voice />
<div id="sound-gate" class="sound-gate"><div><button type="button" onclick="enableSound()">🔊 Aktifkan suara panggilan</button><p>Browser hanya mengizinkan suara setelah layar ini diklik sekali.</p><p id="voice-warning" data-voice-warning hidden style="color:#ffb1a9">Suara bahasa Indonesia tidak ditemukan di perangkat ini. Pakai Chrome atau Edge, atau pasang paket suara Indonesia di pengaturan Windows (Waktu &amp; bahasa → Ucapan).</p></div></div>
<script>
    const displayClock = () => {
        const now = new Date();
        document.getElementById('queue-clock').textContent = new Intl.DateTimeFormat('id-ID', {hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false}).format(now);
        document.getElementById('queue-date').textContent = new Intl.DateTimeFormat('id-ID', {weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(now);
    };
    const appendText = (parent, className, text) => { const node = document.createElement('div'); node.className = className; node.textContent = text; parent.append(node); return node; };
    const renderPolis = (polis) => {
        const grid = document.getElementById('poli-grid'); grid.replaceChildren();
        polis.forEach((poli) => {
            const card = document.createElement('article'); card.className = 'poli-card';
            const head = document.createElement('div'); head.className = 'poli-head'; appendText(head, '', poli.label); appendText(head, 'poli-count', `${poli.waiting_count} menunggu`); card.append(head);
            const current = document.createElement('div'); current.className = 'poli-current';
            appendText(current, 'poli-current-label', poli.calling ? 'SEDANG DIPANGGIL' : (poli.last_done ? 'TERAKHIR SELESAI' : 'BELUM ADA PANGGILAN'));
            appendText(current, 'poli-current-number', poli.calling || poli.last_done || '—');
            if (poli.calling) appendText(current, 'poli-room', `Silakan ke ${poli.calling_room}`);
            card.append(current);
            card.dataset.poli = poli.key;
            if (flashing.has(poli.key)) card.classList.add('flash');
            const details = document.createElement('div'); details.className = 'poli-details';
            const next = document.createElement('div'); next.className = 'poli-detail'; appendText(next, 'poli-detail-label', 'ANTRIAN BERIKUTNYA'); appendText(next, 'poli-detail-number', poli.next || '—');
            const through = document.createElement('div'); through.className = 'poli-detail'; appendText(through, 'poli-detail-label', 'TERDAFTAR SAMPAI'); appendText(through, 'poli-detail-number', poli.registered_through || '—');
            details.append(next, through); card.append(details); grid.append(card);
        });
        if (!polis.length) appendText(grid, 'poli-empty', 'Belum ada poli aktif di outlet ini.');
    };
    // Suara panggilan (components/queue-voice). Browser memblokir suara sebelum layar diklik sekali.
    const announced = new Set();
    let primed = false, soundOn = false;
    const announce = (code, room, key) => { if (soundOn) QueueVoice.announce(code, room, key); };
    const setSoundState = () => { document.getElementById('sound-state').textContent = soundOn ? '🔊 Suara aktif · klik untuk tes' : '🔇 Suara belum aktif'; };
    window.enableSound = () => { QueueVoice.unlock(); soundOn = true; QueueVoice.markScreenAlive(); setInterval(() => QueueVoice.markScreenAlive(), 2000); addEventListener('pagehide', () => localStorage.removeItem('queueScreenAlive')); setSoundState(); document.getElementById('sound-gate').hidden = true; };
    window.testSound = () => { if (!soundOn) return enableSound(); announce('A012', 'Ruang Triase 1'); };
    const spellCode = QueueVoice.spellCode, spellRoom = QueueVoice.spellRoom;
    // Panggilan baru: kartu poli pasien itu menyala beberapa detik dan suaranya dibacakan. Tidak ada kartu tambahan.
    const flashing = new Map();
    const handleAnnouncements = (announcements) => {
        // Muatan pertama hanya menandai panggilan lama supaya tidak dibacakan ulang saat layar dibuka.
        announcements.forEach((a) => {
            if (announced.has(a.key)) return;
            announced.add(a.key);
            if (!primed) return;
            announce(a.code, a.room, a.key);
            if (a.poli) { clearTimeout(flashing.get(a.poli)); flashing.set(a.poli, setTimeout(() => { flashing.delete(a.poli); document.querySelector(`[data-poli="${a.poli}"]`)?.classList.remove('flash'); }, 8000)); }
        });
        primed = true;
    };
    async function refreshQueue() {
        try {
            const response = await fetch(@json(route('queue.screen.data')), {headers:{Accept:'application/json'},cache:'no-store',redirect:'manual'});
            // Sesi login layar berakhir (logout / ganti akun di tab lain): beri tahu jelas, jangan diam-diam berhenti.
            if (response.type === 'opaqueredirect' || response.status === 401 || response.status === 419) throw new Error('Sesi layar berakhir. Login ulang lalu buka Layar Antrian lagi.');
            if (response.status === 403) throw new Error('Akun yang login di browser ini tidak boleh membuka Layar Antrian.');
            if (!response.ok) throw new Error('Koneksi terputus · mencoba kembali');
            const data = await response.json();
            document.getElementById('clinic-name').textContent = data.clinic;
            handleAnnouncements(data.announcements || []);
            renderPolis(data.polis);
            document.getElementById('queue-updated').classList.remove('queue-error');
            document.getElementById('queue-alert').hidden = true;
            document.getElementById('queue-updated').textContent = `Diperbarui ${new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false}).format(new Date(data.updated_at))}`;
        } catch (error) {
            const el = document.getElementById('queue-updated');
            el.textContent = error.message && !/fetch|JSON/i.test(error.message) ? error.message : 'Koneksi terputus · mencoba kembali';
            el.classList.add('queue-error');
            const banner = document.getElementById('queue-alert');
            banner.textContent = el.textContent; banner.hidden = false;
        }
    }
    displayClock(); setInterval(displayClock, 1000); refreshQueue(); setInterval(refreshQueue, 2000);
</script>
</body>
</html>
