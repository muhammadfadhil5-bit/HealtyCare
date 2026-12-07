@extends('layouts.app')
@section('title', 'Pengguna')
@section('content')
@php $roleLabel = fn ($r) => config('rbac.labels.'.$r, $r); $me = auth()->user(); $canCreate = $me->can('users.create'); $canActivate = $me->can('users.activate'); @endphp
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-2xl font-semibold">Pengguna</h1><p class="mt-1 text-sm text-base-content/70">Manajemen Cloud · {{ $users->total() }} pengguna</p></div>
    @if($canCreate)<button type="button" class="btn btn-primary w-full sm:w-auto" onclick="document.getElementById('user-create').showModal()">Tambah Pengguna</button>@endif
</div>
@if($errors->any())<div class="alert alert-error mb-4" role="alert">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
<p class="mb-2 text-xs text-base-content/70 sm:hidden">Geser tabel ke samping untuk melihat semua kolom.</p>
<div class="table-wrap rounded-xl bg-base-100 shadow"><table class="table table-zebra min-w-[900px] text-sm">
    <thead><tr><th>Nama</th><th>Peran</th><th>Outlet</th><th>Status</th><th>Sumber akun</th><th>Aksi</th></tr></thead>
    <tbody>
    @forelse($users as $u)
        <tr>
            <td class="font-medium">{{ $u->name }}<div class="mt-0.5 text-sm font-normal text-base-content/65">{{ $u->email }} · ID {{ $u->id }}</div></td>
            <td>{{ $roleLabel($u->role) }}@if($u->pending_role)<div class="text-xs text-warning">→ {{ $roleLabel($u->pending_role) }} (menunggu aktivasi)</div>@endif<div class="text-xs text-base-content/60">{{ $u->account_type === 'MANAJEMEN' ? 'Manajemen' : 'Outlet' }}</div></td>
            <td>{{ $u->outlet?->name ?? '—' }}</td>
            <td>
                @if($u->pending_activation)<span class="badge badge-warning">Menunggu aktivasi</span><div class="text-xs text-base-content/60">oleh {{ $u->account_type === 'MANAJEMEN' ? 'IT' : 'Admin Outlet' }}</div>
                @elseif(! $u->is_active)<span class="badge badge-ghost">Nonaktif</span>
                @elseif($u->is_locked)<span class="badge badge-error">Terkunci</span>
                @elseif($u->must_change_password)<span class="badge badge-warning">Wajib ganti password</span>
                @else<span class="badge badge-success">Aktif</span>@endif
            </td>
            <td>@if($u->account_source === 'LOKAL')<span class="badge badge-secondary badge-soft">Lokal</span>@else<span class="badge badge-info badge-soft">Cloud</span>@endif</td>
            <td class="whitespace-nowrap">
                @if($canCreate && $u->role !== 'owner')<button type="button" class="btn btn-outline btn-sm min-h-11" onclick="document.getElementById('user-edit-{{ $u->id }}').showModal()">Ubah</button>@endif
                @if(($u->pending_activation || $u->pending_role) && $u->id !== $me->id && (($canActivate && $u->account_type === 'MANAJEMEN') || $me->role === 'owner'))
                    <form method="POST" action="{{ route('users.activate', $u) }}" class="inline">@csrf<button class="btn btn-success btn-sm min-h-11">Aktifkan</button></form>
                @elseif($canActivate && ! $u->pending_activation && $u->id !== $me->id)
                    <form method="POST" action="{{ route('users.toggle', $u) }}" class="inline">@csrf<button class="btn btn-outline btn-sm min-h-11 {{ $u->is_active ? 'btn-error' : 'btn-success' }}">{{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                @endif
                <dialog id="user-edit-{{ $u->id }}" class="modal modal-bottom sm:modal-middle"><div class="modal-box">
                    <h2 class="erp-section-title">Ubah {{ $u->name }}</h2>
                    <form method="POST" action="{{ route('users.update', $u) }}" class="mt-4 grid gap-3">@csrf @method('PUT')
                        <label class="form-control"><span class="label-text">Peran</span><select name="role" class="select select-bordered w-full">@foreach($roles as $r)<option value="{{ $r }}" @selected(($u->pending_role ?? $u->role) === $r)>{{ $roleLabel($r) }}</option>@endforeach</select></label>
                        <label class="form-control"><span class="label-text">IHS nakes</span><input name="ihs_number" value="{{ $u->ihs_number }}" class="input input-bordered w-full"></label>
                        <label class="form-control"><span class="label-text">NIK</span><input name="nik" value="{{ $u->nik }}" maxlength="16" inputmode="numeric" class="input input-bordered w-full"></label>
                        <label class="form-control"><span class="label-text">Password baru <span class="text-base-content/60">(kosongkan jika tidak diganti)</span></span><input name="password" type="password" autocomplete="new-password" class="input input-bordered w-full"></label>
                        <div class="modal-action"><button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Kembali</button><button class="btn btn-primary">Simpan</button></div>
                    </form>
                </div></dialog>
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="py-8 text-center text-base-content/70">Belum ada pengguna. Gunakan tombol “Tambah Pengguna”.</td></tr>
    @endforelse
    </tbody>
</table></div>
@if($users->isNotEmpty())<x-pagination :items="$users" label="pengguna" />@endif

<dialog id="user-create" class="modal modal-bottom sm:modal-middle" @if($errors->any() && old('email')) open @endif><div class="modal-box">
    <h2 class="erp-section-title">Tambah Pengguna</h2>
    <form method="POST" action="{{ route('users.store') }}" class="mt-4 grid gap-3">@csrf
        <label class="form-control"><span class="label-text">Nama</span><input name="name" value="{{ old('name') }}" required class="input input-bordered w-full"></label>
        <label class="form-control"><span class="label-text">Email</span><input name="email" type="email" value="{{ old('email') }}" required class="input input-bordered w-full"></label>
        <label class="form-control"><span class="label-text">Password <span class="text-base-content/60">(min 8)</span></span><input name="password" type="password" autocomplete="new-password" required class="input input-bordered w-full"></label>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="form-control"><span class="label-text">Tipe akun</span><select name="account_type" class="select select-bordered w-full" data-account-type>
                <option value="MANAJEMEN" @selected(old('account_type') === 'MANAJEMEN')>Manajemen (cloud)</option><option value="OUTLET" @selected(old('account_type') === 'OUTLET')>Outlet</option></select></label>
            <label class="form-control"><span class="label-text">Peran</span><select name="role" class="select select-bordered w-full">@foreach($roles as $r)<option value="{{ $r }}" @selected(old('role') === $r)>{{ $roleLabel($r) }}</option>@endforeach</select></label>
        </div>
        <label class="form-control" data-outlet-field><span class="label-text">Outlet</span><select name="outlet_id" class="select select-bordered w-full"><option value="">Pilih outlet aktif</option>@foreach($outlets as $o)<option value="{{ $o->id }}" @selected(old('outlet_id') === $o->id)>{{ $o->name }}</option>@endforeach</select></label>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="form-control"><span class="label-text">IHS nakes</span><input name="ihs_number" value="{{ old('ihs_number') }}" class="input input-bordered w-full"></label>
            <label class="form-control"><span class="label-text">NIK <span class="text-base-content/60">(untuk cari IHS)</span></span><input name="nik" value="{{ old('nik') }}" maxlength="16" inputmode="numeric" class="input input-bordered w-full"></label>
        </div>
        <div class="modal-action"><button type="button" class="btn btn-outline" onclick="this.closest('dialog').close()">Kembali</button><button class="btn btn-primary">Tambah</button></div>
    </form>
</div></dialog>
<script>
(() => { const t = document.querySelector('[data-account-type]'), f = document.querySelector('[data-outlet-field]');
  const sync = () => { f.hidden = t.value !== 'OUTLET'; }; t.addEventListener('change', sync); sync(); })();
</script>
@endsection
