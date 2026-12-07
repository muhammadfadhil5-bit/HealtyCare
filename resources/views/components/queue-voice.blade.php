{{-- Suara panggilan antrian bahasa Indonesia (bel + ucapan). Dipakai Layar Antrian dan Antrian Triase. --}}
<script>
(() => {
    if (window.QueueVoice) return;
    let audioCtx = null, voice = null, unlocked = false, speaking = false;
    const speakQueue = [], idleWaiters = [];
    // Urutan suara: perempuan Indonesia → Indonesia lain (bukan laki-laki) → perempuan lain → suara Indonesia apa
    // pun → suara bawaan. Suara "online/Google" butuh internet, jadi saat offline dipakai paling akhir.
    // Lebih baik tetap bersuara daripada sunyi.
    const MALE = /\b(ardi|david|mark|guy|james|george|richard|ravi|andika|male|pria)\b/i;
    const FEMALE = /\b(gadis|damayanti|zira|hazel|susan|aria|jenny|female|wanita)\b/i;
    const isId = (v) => /^id([-_]|$)/i.test(v.lang || '') || /indonesia/i.test(v.name);
    const isOnlineVoice = (v) => !v.localService || /google|online|natural/i.test(v.name);
    let candidates = [];
    const pickVoice = () => {
        const all = speechSynthesis.getVoices();
        const usable = (v) => navigator.onLine || !isOnlineVoice(v);
        const ranked = [
            ...all.filter((v) => isId(v) && FEMALE.test(v.name) && usable(v)),
            ...all.filter((v) => isId(v) && !MALE.test(v.name) && usable(v)),
            ...all.filter((v) => FEMALE.test(v.name) && usable(v)),
            ...all.filter((v) => isId(v) && usable(v)),
            ...all.filter((v) => isId(v) || FEMALE.test(v.name)),
            ...all.filter((v) => v.default),
        ];
        candidates = [...new Set(ranked)];
        voice = candidates[0] || null;
        document.querySelectorAll('[data-voice-warning]').forEach((el) => { el.hidden = !!(voice && isId(voice)) || !all.length; });
        document.querySelectorAll('[data-voice-name]').forEach((el) => { el.textContent = voice ? voice.name : 'suara bawaan browser'; });
    };
    if ('speechSynthesis' in window) { pickVoice(); speechSynthesis.addEventListener('voiceschanged', pickVoice); document.addEventListener('DOMContentLoaded', pickVoice); }
    const chime = () => new Promise(async (resolve) => {
        if (!audioCtx) return resolve();
        try { if (audioCtx.state !== 'running') await audioCtx.resume(); } catch (_) {} // bangunkan audio yang tertidur
        const t = audioCtx.currentTime;
        [[659.25, 0], [523.25, 0.45]].forEach(([freq, offset]) => {
            const osc = audioCtx.createOscillator(), gain = audioCtx.createGain();
            osc.frequency.value = freq; osc.type = 'sine';
            gain.gain.setValueAtTime(0.0001, t + offset); gain.gain.exponentialRampToValueAtTime(0.4, t + offset + 0.03); gain.gain.exponentialRampToValueAtTime(0.0001, t + offset + 0.8);
            osc.connect(gain).connect(audioCtx.destination); osc.start(t + offset); osc.stop(t + offset + 0.85);
        });
        setTimeout(resolve, 1300);
    });
    // Daftar suara kadang baru tersedia beberapa saat setelah halaman dibuka; tunggu sebentar supaya
    // suara tidak berganti di tengah pengumuman.
    const voicesReady = () => new Promise((resolve) => {
        if (!('speechSynthesis' in window) || speechSynthesis.getVoices().length) return resolve();
        const t = setTimeout(resolve, 1500);
        speechSynthesis.addEventListener('voiceschanged', () => { clearTimeout(t); resolve(); }, {once: true});
    });
    // Ucapkan satu kali. Hasil: true bila terdengar sampai selesai, false bila mesin suara menolak/gagal.
    const sayOnce = (text, chosen) => new Promise((resolve) => {
        if (!('speechSynthesis' in window)) return resolve(false);
        const u = new SpeechSynthesisUtterance(text);
        u.lang = chosen?.lang || 'id-ID'; u.rate = 0.88; u.volume = 1; if (chosen) u.voice = chosen;
        let started = false;
        const finish = (ok) => { clearTimeout(guard); clearTimeout(startGuard); resolve(ok); };
        const guard = setTimeout(() => finish(started), 15000); // Chrome kadang tidak mengirim onend
        const startGuard = setTimeout(() => { if (!started) { speechSynthesis.cancel(); finish(false); } }, 4000); // tidak mulai bicara = gagal
        u.onstart = () => { started = true; };
        u.onend = () => finish(true);
        u.onerror = (e) => { lastError = e.error || 'error'; finish(started); };
        if (speechSynthesis.speaking || speechSynthesis.pending) speechSynthesis.cancel(); // antrean macet di Chrome
        speechSynthesis.resume(); speechSynthesis.speak(u);
    });
    let lastError = null;
    // Coba suara terpilih; bila gagal (mis. suara online saat offline) pindah ke suara berikutnya.
    const say = async (text) => {
        const list = candidates.length ? candidates : [null];
        for (const v of [voice, ...list.filter((x) => x !== voice)]) {
            if (await sayOnce(text, v)) { if (v && v !== voice) { voice = v; document.querySelectorAll('[data-voice-name]').forEach((el) => { el.textContent = v.name; }); } return true; }
        }
        return false;
    };
    const playNext = async () => {
        if (speaking) return;
        if (!speakQueue.length) { idleWaiters.splice(0).forEach((r) => r()); return; }
        speaking = true;
        const text = speakQueue.shift();
        // Bel selalu berbunyi, lalu pengumuman dibacakan 3 kali dengan suara yang sama.
        await voicesReady(); if (!voice || !candidates.length) pickVoice(); // suara yang terbukti berhasil dipakai terus
        await chime();
        for (let i = 0; i < 3; i++) { if (i) await new Promise((r) => setTimeout(r, 700)); if (!(await say(text))) break; }
        speaking = false; playNext();
    };
    // Nomor dibacakan sebagai kata bahasa Indonesia supaya lafalnya benar: "U008" → "u, delapan".
    const huruf = {A:'a',B:'be',C:'ce',D:'de',E:'e',F:'ef',G:'ge',H:'ha',I:'i',J:'je',K:'ka',L:'el',M:'em',N:'en',O:'o',P:'pe',Q:'ki',R:'er',S:'es',T:'te',U:'u',V:'fe',W:'we',X:'eks',Y:'ye',Z:'zet'};
    const satuan = ['','satu','dua','tiga','empat','lima','enam','tujuh','delapan','sembilan','sepuluh','sebelas'];
    const terbilang = (n) => {
        if (n < 12) return satuan[n];
        if (n < 20) return `${satuan[n - 10]} belas`;
        if (n < 100) return `${satuan[Math.floor(n / 10)]} puluh ${satuan[n % 10]}`.trim();
        if (n < 200) return `seratus ${terbilang(n - 100)}`.trim();
        if (n < 1000) return `${satuan[Math.floor(n / 100)]} ratus ${terbilang(n % 100)}`.trim();
        if (n < 2000) return `seribu ${terbilang(n - 1000)}`.trim();
        return `${terbilang(Math.floor(n / 1000))} ribu ${terbilang(n % 1000)}`.trim();
    };
    const spellCode = (code) => code.replace(/^([A-Z])-?0*(\d+)$/, (_, l, n) => `${huruf[l] || l}, ${+n === 0 ? 'nol' : terbilang(+n)}`);
    const spellRoom = (room) => room.replace(/\d+/g, (n) => terbilang(+n) || 'nol');

    window.QueueVoice = {
        /** Wajib dipanggil di dalam klik pengguna: browser baru mengizinkan audio/ucapan setelah itu. */
        unlock() {
            try { audioCtx = audioCtx || new (window.AudioContext || window.webkitAudioContext)(); audioCtx.resume(); } catch (_) {}
            if (!unlocked && 'speechSynthesis' in window) { const u = new SpeechSynthesisUtterance(' '); u.volume = 0; speechSynthesis.speak(u); }
            unlocked = true;
        },
        get unlocked() { return unlocked; },
        get voiceName() { return voice?.name || null; },
        get lastError() { return lastError; },
        get speaking() { return speaking || speakQueue.length > 0; },
        text: (code, room) => `Nomor antrian, ${spellCode(code)}. Silakan menuju, ${spellRoom(room)}.`,
        /**
         * Bacakan panggilan. key = id panggilan (sama di Layar Antrian dan halaman perawat): tab mana pun yang
         * pertama mengklaimnya di browser ini yang bersuara, tab lain diam. Jadi tidak ada suara dobel.
         */
        announce(code, room, key = null) {
            if (key) {
                const k = 'queueSpoken:' + key;
                if (localStorage.getItem(k)) return;
                localStorage.setItem(k, String(Date.now()));
                Object.keys(localStorage).filter((x) => x.startsWith('queueSpoken:') && Date.now() - Number(localStorage.getItem(x)) > 600000).forEach((x) => localStorage.removeItem(x));
            }
            speakQueue.push(this.text(code, room)); playNext();
        },
        idle: () => new Promise((r) => { if (!speaking && !speakQueue.length) r(); else idleWaiters.push(r); }),
        spellCode, spellRoom,
        /** Layar Antrian yang aktif bersuara di browser ini mengirim tanda hidup; halaman perawat lalu diam supaya tidak dobel. */
        markScreenAlive() { localStorage.setItem('queueScreenAlive', String(Date.now())); },
        screenAlive: () => Date.now() - Number(localStorage.getItem('queueScreenAlive') || 0) < 90000,
    };
})();
</script>
