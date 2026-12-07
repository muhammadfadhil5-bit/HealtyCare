@extends('layouts.app')
@section('title', 'Riwayat reset password')
@section('content')
<a class="link link-primary text-sm" href="{{ route('users.index') }}">← Kembali ke Pengguna</a><h1 class="mt-2 mb-4 text-2xl font-semibold">Riwayat reset password</h1><p class="mb-4">{{ $staff->name }} · {{ $staff->username }}</p>
<div class="table-wrap rounded-xl bg-base-100 shadow"><table class="table"><thead><tr><th>Waktu</th><th>Oleh</th><th>Dari</th></tr></thead><tbody>
@forelse($history as $record)<tr><td>{{ \Illuminate\Support\Carbon::parse($record->created_at)->format('d/m/Y H:i') }}</td><td>{{ $record->actor_name ?? 'Manajemen pusat' }}</td><td>{{ $record->source === 'CLOUD' ? 'Cloud' : 'Lokal' }}</td></tr>@empty<tr><td colspan="3">Belum ada reset password.</td></tr>@endforelse
</tbody></table></div>
@endsection
