@extends('layouts.app')
@section('title', 'Pengguna')
@section('content')
<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
    <div><h1 class="text-2xl font-semibold">Pengguna</h1><p class="mt-1 text-sm text-base-content/70">{{ $outlet?->name }} · {{ $users->total() }} pengguna</p></div>
    <a href="{{ route('users.create') }}" class="btn btn-primary w-full sm:w-auto">Tambah Pengguna</a>
</div>
@if($errors->any())<div class="alert alert-error mb-4" role="alert">@foreach($errors->all() as $error)<div>{{ $error }}</div>@endforeach</div>@endif
<p class="mb-2 text-xs text-base-content/70 sm:hidden">Geser tabel ke samping untuk melihat semua kolom.</p>
<div class="table-wrap rounded-xl bg-base-100 shadow"><table class="table table-zebra min-w-[900px] text-sm">
        <thead><tr><th>Nama</th><th>Peran</th><th>Status</th><th>Sumber akun</th><th>Riwayat reset password</th><th>Aksi</th></tr></thead>
        <tbody>
        @if($users->isEmpty())
            <tr><td colspan="6" class="py-8 text-center text-base-content/70">Belum ada pengguna di outlet ini. Gunakan tombol “Tambah Pengguna” untuk membuat akun staf.</td></tr>
        @else
        @foreach($users as $staff)
            @php($lastReset = $staff->passwordResetAudits->first())
            <tr>
                <td class="font-medium">{{ $staff->name }}<div class="mt-0.5 text-sm font-normal text-base-content/65">{{ $staff->email }}</div></td>
                <td>{{ collect(config('rbac.outlet_staff_roles'))->mapWithKeys(fn ($r) => [$r => config("rbac.labels.$r")])->all()[$staff->role] ?? $staff->role }}</td>
                <td>
                    @if($staff->pending_activation)<span class="badge badge-warning">Menunggu aktivasi</span><div class="text-xs">Dibuat SDM pusat</div>
                    @elseif(!$staff->is_active)<span class="badge badge-ghost">Nonaktif</span><div class="text-xs">Diubah oleh pusat</div>
                    @elseif($staff->is_locked)<span class="badge badge-error">Terkunci</span><div class="text-xs">{{ $staff->failed_login_attempts }} kali gagal login</div>
                    @elseif($staff->must_change_password)<span class="badge badge-warning">Wajib ganti password</span>
                    @else<span class="badge badge-success">Aktif</span>@endif
                </td>
                <td>@if($staff->account_source === 'CLOUD')<span class="badge badge-info badge-soft">Cloud</span>@else<span class="badge badge-secondary badge-soft">Lokal</span>@endif</td>
                <td>
                    @if($lastReset)
                        Reset terakhir: {{ $lastReset->created_at->format('d/m/Y H:i') }}<br>
                        oleh {{ $lastReset->actor?->name ?? 'Manajemen' }}
                    @else
                        Belum pernah
                    @endif
                    <br><a class="link link-primary text-xs" href="{{ route('users.reset-history', $staff) }}">Lihat riwayat ({{ $staff->password_reset_audits_count }})</a>
                </td>
                <td class="whitespace-nowrap">
                    @if($staff->pending_activation || $staff->pending_role)<form method="POST" action="{{ route('users.activate', $staff) }}">@csrf<button class="btn btn-success btn-sm min-h-11">Aktifkan</button></form>
                    @elseif(!$staff->is_active)<span class="text-sm text-base-content/70">Tidak ada aksi</span>
                    @else
                        <button type="button" class="btn btn-outline btn-sm min-h-11" onclick="document.getElementById('reset-{{ $staff->id }}').showModal()">Reset password</button>
                        <a class="btn btn-outline btn-sm min-h-11" href="{{ route('users.profile', $staff) }}">Ubah profil</a>
                        <dialog id="reset-{{ $staff->id }}" data-username="{{ $staff->username }}" data-name="{{ $staff->name }}" data-reset-url="{{ route('users.reset-password', $staff) }}" class="modal modal-bottom sm:modal-middle"><div class="modal-box"><h2 class="erp-section-title">Reset password {{ $staff->name }}?</h2><p class="mt-2">Staf wajib menggantinya saat login berikutnya.</p><p class="mt-3 text-sm text-error" data-reset-error role="alert"></p><div class="modal-action"><form method="dialog"><button class="btn btn-outline">Kembali</button></form><button type="button" class="btn btn-primary" onclick="resetStaffPassword('{{ $staff->id }}')">Reset password</button></div></div></dialog>
                    @endif
                </td>
            </tr>
        @endforeach
        @endif
        </tbody>
    </table></div>
@if($users->isNotEmpty())
    <x-pagination :items="$users" label="pengguna" />
@endif
<dialog id="temporary-password-dialog" class="modal modal-bottom sm:modal-middle" onclose="window.location.reload()"><div class="modal-box"><h2 class="erp-section-title">Password sementara</h2><p id="temporary-user" class="mt-2"></p><label class="form-control mt-4"><span class="label-text">Nama pengguna</span><input id="temporary-username" class="input input-bordered" readonly></label><label class="form-control mt-3"><span class="label-text">Password sementara</span><input id="temporary-password" class="input input-bordered font-mono" readonly></label><p class="mt-3 text-sm">Password ini hanya tampil sekali.</p><div class="modal-action"><button type="button" class="btn btn-outline" onclick="navigator.clipboard.writeText(document.getElementById('temporary-password').value)">Salin</button><form method="dialog"><button class="btn btn-primary">Selesai</button></form></div></div></dialog>
@if(session('new_account_once'))
<script>window.addEventListener('DOMContentLoaded',()=>showTemporaryPassword(@json(session('new_account_once'))));</script>
@endif
<script>
const resetToast=sessionStorage.getItem('users-status');if(resetToast){const toast=document.createElement('div');toast.className='alert alert-success mb-4';toast.setAttribute('role','status');toast.textContent=resetToast;document.querySelector('main')?.prepend(toast);sessionStorage.removeItem('users-status');window.setTimeout(()=>toast.remove(),4000);}
function showTemporaryPassword(data){document.getElementById('temporary-user').textContent=data.name;document.getElementById('temporary-username').value=data.username;document.getElementById('temporary-password').value=data.password;document.getElementById('temporary-password-dialog').showModal();}
async function resetStaffPassword(id){const dialog=document.getElementById(`reset-${id}`);const token=document.querySelector('meta[name="csrf-token"]')?.content;const button=dialog.querySelector('.btn-primary');const errorBox=dialog.querySelector('[data-reset-error]');errorBox.textContent='';button.disabled=true;try{const res=await fetch(dialog.dataset.resetUrl,{method:'POST',headers:{'X-CSRF-TOKEN':token,'Accept':'application/json'}});if(!res.ok)throw new Error('Password belum berhasil direset. Periksa sambungan lalu coba lagi.');const result=await res.json();sessionStorage.setItem('users-status','Password direset. Staf wajib menggantinya saat login berikutnya.');dialog.close();showTemporaryPassword({name:dialog.dataset.name,username:dialog.dataset.username,password:result.temporary_password});}catch(error){errorBox.textContent=error.message;}finally{button.disabled=false;}}
</script>
@endsection
