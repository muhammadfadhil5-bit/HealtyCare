@php $cls = ['merah' => 'badge-error', 'kuning' => 'badge-warning', 'hijau' => 'badge-success'][$cat] ?? 'badge-ghost'; @endphp
<span class="badge {{ $cls }} font-semibold">{{ \App\Models\ErCase::CATEGORY[$cat] ?? 'Belum triase' }}</span>
