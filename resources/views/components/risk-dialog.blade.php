@props([
    'id', 'action', 'title', 'summary', 'trigger', 'submit', 'reasonName' => 'reason', 'reasonLabel' => 'Alasan', 'emptyMessage' => 'Isi alasan.', 'triggerClass' => 'btn btn-error btn-outline',
])
<button type="button" class="{{ $triggerClass }}" onclick="document.getElementById('{{ $id }}').showModal()">{{ $trigger }}</button>
<dialog id="{{ $id }}" class="modal modal-bottom sm:modal-middle">
    <div class="modal-box">
        <h2 class="erp-section-title">{{ $title }}</h2>
        <p class="mt-2 text-base-content/75">{{ $summary }}</p>
        <form method="POST" action="{{ $action }}" class="mt-4 space-y-2" novalidate onsubmit="const r=this.querySelector('textarea'); if(!r.value.trim()){ this.querySelector('[data-empty]').hidden=false; r.focus(); return false; }">@csrf
            <label class="form-control w-full">
                <span class="label-text">{{ $reasonLabel }} <span class="text-error">* wajib</span></span>
                <textarea name="{{ $reasonName }}" rows="3" required maxlength="300" class="textarea textarea-bordered w-full" oninput="this.form.querySelector('[data-empty]').hidden = true"></textarea>
                <span data-empty hidden class="text-sm text-error" role="alert">{{ $emptyMessage }}</span>
            </label>
            <div class="modal-action">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('{{ $id }}').close()">Kembali</button>
                <button id="{{ $id }}-confirm" type="submit" class="btn btn-error">{{ $submit }}</button>
            </div>
        </form>
    </div>
    <form method="dialog" class="modal-backdrop"><button aria-label="Kembali">Kembali</button></form>
</dialog>
