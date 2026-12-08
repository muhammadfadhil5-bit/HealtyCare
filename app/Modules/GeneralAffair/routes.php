<?php

use Illuminate\Support\Facades\Route;

// Spec Integrasi §5.5 (H15): GA menandai barang non-medis sebagai aset tetap; Finance mengonfirmasi nilainya.
Route::middleware(['auth', 'can:ga.view'])->prefix('ga')->name('ga.')->group(function () {
    Route::get('/aset', function () {
        return view('generalaffair::assets', ['rows' => \App\Models\Entity::for('ga_assets')->newQuery()->orderBy('name')->get(),
            'pos' => \Illuminate\Support\Facades\DB::table('e_purchase_orders')->where('status', 'received')->orderByDesc('po_no')->pluck('po_no', 'id')]);
    })->name('assets');
    Route::post('/aset/{id}/usulkan', function (\Illuminate\Http\Request $request, string $id) {
        $d = $request->validate(['location' => 'required|string|max:200', 'pic' => 'required|string|max:100', 'po_id' => 'nullable|string']);
        \App\Core\Integration\IntegrationService::proposeAsset($id, $d);

        return back()->with('status', 'Diusulkan sebagai aset tetap; menunggu konfirmasi Finance.');
    })->middleware('can:assets.propose')->name('assets.propose');
});
