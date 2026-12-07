<div class="mb-4"><a href="{{ route('warehouse.index') }}" class="btn btn-ghost btn-sm -ml-2">← Kembali ke Gudang Pusat</a></div>
@if($frozen ?? null)<div class="alert alert-error mb-4 font-semibold">Gudang sedang opname — transaksi stok ditunda sampai opname selesai.</div>@endif
@if(session('status'))<div class="alert alert-success mb-4">{{ session('status') }}</div>@endif
@if($errors->any())<div class="alert alert-error mb-4">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
