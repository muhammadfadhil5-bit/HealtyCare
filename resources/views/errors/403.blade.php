<!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Akses ditolak</title>
<style>body{font-family:system-ui,sans-serif;background:#f1f5f9;display:grid;place-items:center;min-height:100vh;margin:0;color:#0f172a}.c{background:#fff;padding:2rem;border-radius:1rem;box-shadow:0 1px 3px #0002;max-width:28rem;text-align:center}a{color:#0f766e}</style></head>
<body><div class="c"><div style="font-size:2.5rem;font-weight:700">403</div><p>{{ $message ?? ($exception?->getMessage() ?: 'Anda tidak memiliki akses ke halaman ini.') }}</p><a href="{{ url('/dashboard') }}">Kembali ke dashboard</a></div></body></html>
