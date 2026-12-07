<form method="POST" action="{{ route('billing.deposit', $inv) }}" class="bg-base-100 rounded-xl shadow p-4 text-sm space-y-2" data-deposit-form>@csrf
    <h3 class="font-semibold">Terima Deposit</h3>
    <div class="grid grid-cols-2 gap-2">
        <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Nominal</span><input name="amount" value="{{ (int) $nominal }}" inputmode="numeric" class="input input-bordered input-sm w-full"></label>
        <label class="form-control flex flex-col gap-1"><span class="label-text text-xs">Metode</span><select name="method" class="select select-bordered select-sm w-full">@foreach(config('erp.cashier_methods') as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
    </div>
    <input name="reference" placeholder="No. referensi (non-tunai)" aria-label="Nomor referensi" class="input input-bordered input-sm w-full">
    <button class="btn btn-sm btn-outline w-full">Terima Deposit</button>
</form>
