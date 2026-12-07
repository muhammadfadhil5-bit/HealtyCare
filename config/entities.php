<?php

/*
 * Spesifikasi entitas generik. Tiap entitas -> tabel e_{key} + halaman daftar/form (tanpa hapus, ada audit).
 *  mode  : cloud | local | both   (di mana halamannya tersedia)
 *  down  : true = dibuat di cloud lalu ditarik ke outlet (erp:sync-pull)
 *  up    : true = dibuat di outlet lalu muncul di cloud (sync push)
 *  Tipe field: string text int decimal date bool select ref file
 */
$t = fn ($l, $r = false) => ['t' => 'string', 'l' => $l, 'r' => $r];
$x = fn ($l) => ['t' => 'text', 'l' => $l];
$n = fn ($l, $r = false) => ['t' => 'int', 'l' => $l, 'r' => $r];
$m = fn ($l, $r = false) => ['t' => 'decimal', 'l' => $l, 'r' => $r];
$d = fn ($l, $r = false) => ['t' => 'date', 'l' => $l, 'r' => $r];
$b = fn ($l) => ['t' => 'bool', 'l' => $l];
$s = fn ($l, $o, $r = true) => ['t' => 'select', 'l' => $l, 'o' => $o, 'r' => $r];
$ref = fn ($l, $target, $label = 'name', $r = true) => ['t' => 'ref', 'l' => $l, 'ref' => $target, 'label' => $label, 'r' => $r];
$f = fn ($l) => ['t' => 'file', 'l' => $l];

$status = ['draft' => 'Draft', 'aktif' => 'Aktif', 'selesai' => 'Selesai', 'batal' => 'Batal'];

return [
    // ================= CLOUD: master data =================
    'items' => ['module' => 'MasterData', 'label' => 'Master Obat, Alkes & BHP', 'mode' => 'cloud', 'down' => true, 'list' => ['code', 'name', 'category', 'unit', 'price_sell'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama', true),
        'category' => $s('Kategori', ['obat' => 'Obat', 'alkes' => 'Alkes', 'bhp' => 'BHP']),
        'unit' => $t('Satuan'), 'generic_name' => $t('Nama generik'),
        'narcotic' => $s('Golongan', ['none' => 'Biasa', 'psikotropika' => 'Psikotropika', 'narkotika' => 'Narkotika']),
        'min_stock' => $n('Stok minimum'), 'price_buy' => $m('Harga beli'), 'price_sell' => $m('Harga jual', true),
    ]],
    'icd10_codes' => ['module' => 'MasterData', 'label' => 'Kode ICD-10', 'mode' => 'cloud', 'down' => true, 'list' => ['code', 'name'], 'fields' => ['code' => $t('Kode', true), 'name' => $t('Diagnosis', true)]],
    'packages' => ['module' => 'MasterData', 'label' => 'Paket Layanan & Bundling', 'mode' => 'cloud', 'down' => true, 'list' => ['code', 'name', 'price', 'sessions'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama paket', true), 'price' => $m('Harga paket', true), 'sessions' => $n('Jumlah sesi', true), 'valid_days' => $n('Berlaku (hari)'), 'description' => $x('Isi paket'),
    ]],
    'doctor_fee_rules' => ['module' => 'MasterData', 'label' => 'Aturan Fee Dokter', 'mode' => 'cloud', 'down' => true, 'list' => ['doctor_id', 'tariff_code', 'fee_type', 'value'], 'fields' => [
        'doctor_id' => $t('ID user dokter (atau *)', true), 'tariff_code' => $t('Kode tarif (atau *)', true),
        'fee_type' => $s('Jenis', ['percent' => 'Persen dari tarif', 'fixed' => 'Nominal tetap']), 'value' => $m('Nilai', true),
    ]],

    // ================= CLOUD: penjamin =================
    'insurers' => ['module' => 'Insurance', 'label' => 'Penjamin / Asuransi', 'mode' => 'cloud', 'down' => true, 'list' => ['name', 'type', 'contact'], 'fields' => [
        'name' => $t('Nama', true), 'type' => $s('Jenis', ['bpjs' => 'BPJS', 'asuransi' => 'Asuransi', 'perusahaan' => 'Perusahaan']), 'contact' => $t('Kontak'), 'pic' => $t('PIC'), 'term_days' => $n('Termin bayar (hari)'),
    ]],
    'coverage_rules' => ['module' => 'Insurance', 'label' => 'Aturan Cover & Benefit', 'mode' => 'cloud', 'down' => true, 'list' => ['insurer_id', 'scope', 'item_code', 'cover_percent', 'limit_amount'], 'fields' => [
        'insurer_id' => $ref('Penjamin', 'insurers'), 'scope' => $s('Lingkup', ['layanan' => 'Layanan', 'tindakan' => 'Tindakan', 'obat' => 'Obat', 'alkes' => 'Alkes', 'kamar' => 'Kamar']),
        'item_code' => $t('Kode item (atau *)', true), 'cover_percent' => $m('Cover (%)', true), 'limit_amount' => $m('Plafon'), 'notes' => $x('Catatan'),
    ]],
    'claims' => ['module' => 'Insurance', 'label' => 'Klaim Penjamin', 'mode' => 'cloud', 'list' => ['invoice_number', 'insurer_id', 'amount', 'status'], 'fields' => [
        'invoice_number' => $t('No. tagihan', true), 'insurer_id' => $ref('Penjamin', 'insurers'), 'amount' => $m('Nilai klaim', true),
        'status' => $s('Status', ['draft' => 'Draft', 'submitted' => 'Diajukan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'paid' => 'Dibayar']),
        'submitted_at' => $d('Tgl diajukan'), 'notes' => $x('Catatan'),
    ]],

    // ================= CLOUD: purchasing & gudang pusat =================
    'suppliers' => ['module' => 'Procurement', 'label' => 'Supplier', 'mode' => 'cloud', 'list' => ['name', 'phone', 'payment_terms'], 'fields' => [
        'name' => $t('Nama', true), 'contact' => $t('Kontak'), 'phone' => $t('Telepon'), 'address' => $x('Alamat'), 'payment_terms' => $t('Termin bayar'),
    ]],
    'purchase_orders' => ['module' => 'Procurement', 'label' => 'Purchase Order', 'mode' => 'cloud', 'list' => ['po_no', 'supplier_id', 'order_date', 'status', 'total'], 'fields' => [
        'po_no' => $t('No. PO', true), 'supplier_id' => $ref('Supplier', 'suppliers'), 'order_date' => $d('Tanggal', true),
        'status' => $s('Status', ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'ordered' => 'Dipesan', 'received' => 'Diterima', 'cancelled' => 'Batal']), 'total' => $m('Total'), 'notes' => $x('Catatan'),
    ]],
    'po_items' => ['module' => 'Procurement', 'label' => 'Item PO', 'mode' => 'cloud', 'list' => ['po_id', 'item_id', 'qty', 'unit_price'], 'fields' => [
        'po_id' => $ref('PO', 'purchase_orders', 'po_no'), 'item_id' => $ref('Barang', 'items'), 'qty' => $n('Jumlah', true), 'unit_price' => $m('Harga satuan', true),
    ]],
    'supply_plans' => ['module' => 'Procurement', 'label' => 'Perencanaan Rantai Pasok', 'mode' => 'cloud', 'list' => ['period', 'item_id', 'forecast_qty', 'safety_stock'], 'fields' => [
        'period' => $t('Periode (YYYY-MM)', true), 'item_id' => $ref('Barang', 'items'), 'forecast_qty' => $n('Perkiraan kebutuhan', true), 'safety_stock' => $n('Stok pengaman'), 'notes' => $x('Catatan'),
    ]],
    'distributions' => ['module' => 'CentralWarehouse', 'label' => 'Distribusi dari Gudang Pusat', 'mode' => 'cloud', 'down' => true, 'up' => true, 'readonly' => true, 'list' => ['dist_no', 'outlet_id', 'item_id', 'qty', 'status'], 'fields' => [
        'dist_no' => $t('No. distribusi', true), 'outlet_id' => $ref('Outlet tujuan', '@outlets'), 'item_id' => $ref('Barang', 'items'),
        'qty' => $n('Jumlah', true), 'batch_no' => $t('No. batch', true), 'expiry' => $d('Kedaluwarsa', true),
        'status' => $s('Status', ['sent' => 'Dikirim', 'received' => 'Diterima outlet', 'cancelled' => 'Batal']), 'notes' => $x('Catatan'),
    ]],

    // ================= CLOUD: keuangan =================
    'accounts' => ['module' => 'Finance', 'label' => 'Bagan Akun (COA)', 'mode' => 'cloud', 'readonly' => true, 'hidden' => true, 'list' => ['code', 'name', 'type'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama akun', true), 'type' => $s('Tipe', ['asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas', 'revenue' => 'Pendapatan', 'expense' => 'Beban']),
    ]],
    'journals' => ['module' => 'Finance', 'label' => 'Jurnal Umum', 'mode' => 'cloud', 'readonly' => true, 'hidden' => true, 'list' => ['journal_no', 'date', 'debit_account_id', 'credit_account_id', 'amount'], 'fields' => [
        'journal_no' => $t('No. jurnal', true), 'date' => $d('Tanggal', true), 'description' => $t('Keterangan'),
        'debit_account_id' => $ref('Akun debit', 'accounts'), 'credit_account_id' => $ref('Akun kredit', 'accounts'), 'amount' => $m('Nilai', true),
    ]],
    'bank_accounts' => ['module' => 'Finance', 'label' => 'Kas & Bank', 'mode' => 'cloud', 'list' => ['name', 'bank', 'account_no', 'opening_balance'], 'fields' => [
        'name' => $t('Nama', true), 'bank' => $t('Bank'), 'account_no' => $t('No. rekening'), 'opening_balance' => $m('Saldo awal'),
    ]],
    'expenses' => ['module' => 'Finance', 'label' => 'Biaya & Pengeluaran', 'mode' => 'cloud', 'list' => ['date', 'category', 'amount', 'account_id'], 'fields' => [
        'date' => $d('Tanggal', true), 'category' => $t('Kategori', true), 'amount' => $m('Nilai', true), 'account_id' => $ref('Akun', 'accounts', 'name', false), 'description' => $x('Keterangan'),
    ]],
    'budgets' => ['module' => 'Finance', 'label' => 'Anggaran', 'mode' => 'cloud', 'list' => ['period', 'account_id', 'amount'], 'fields' => [
        'period' => $t('Periode (YYYY-MM)', true), 'account_id' => $ref('Akun', 'accounts'), 'amount' => $m('Anggaran', true),
    ]],
    'fixed_assets' => ['module' => 'Finance', 'label' => 'Aset Tetap', 'mode' => 'cloud', 'list' => ['code', 'name', 'purchase_date', 'cost'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama', true), 'purchase_date' => $d('Tgl beli'), 'cost' => $m('Harga perolehan'), 'life_months' => $n('Umur (bulan)'),
    ]],
    'gateway_configs' => ['module' => 'PaymentGateway', 'label' => 'Konfigurasi Payment Gateway', 'mode' => 'cloud', 'list' => ['provider', 'environment', 'is_enabled'], 'fields' => [
        'provider' => $s('Penyedia', ['midtrans' => 'Midtrans', 'xendit' => 'Xendit', 'doku' => 'DOKU', 'lainnya' => 'Lainnya']), 'environment' => $s('Lingkungan', ['sandbox' => 'Sandbox', 'production' => 'Produksi']),
        'merchant_id' => $t('Merchant ID'), 'is_enabled' => $b('Aktif'),
    ]],

    // ================= CLOUD: SDM, marketing, GA, telemedicine =================
    'departments' => ['module' => 'HrPayroll', 'label' => 'Departemen', 'mode' => 'cloud', 'list' => ['name', 'head'], 'fields' => ['name' => $t('Nama', true), 'head' => $t('Kepala')]],
    'employees' => ['module' => 'HrPayroll', 'label' => 'Karyawan', 'mode' => 'cloud', 'list' => ['nip', 'name', 'department_id', 'position', 'base_salary'], 'fields' => [
        'nip' => $t('NIP', true), 'name' => $t('Nama', true), 'department_id' => $ref('Departemen', 'departments', 'name', false), 'position' => $t('Jabatan'),
        'join_date' => $d('Tgl masuk'), 'shift_id' => $ref('Shift', 'shifts', 'name', false), 'ptkp_status' => $s('Status PTKP', ['TK0' => 'TK/0', 'K0' => 'K/0', 'K1' => 'K/1', 'K2' => 'K/2', 'K3' => 'K/3'], false), 'base_salary' => $m('Gaji pokok', true), 'user_id' => $t('ID user login (opsional)'),
    ]],
    'doctor_schedules' => ['module' => 'HrPayroll', 'label' => 'Jadwal Praktik Dokter & Kuota', 'mode' => 'cloud', 'down' => true, 'list' => ['outlet_id', 'doctor_id', 'poli', 'weekday', 'start_time', 'quota_online', 'quota_walkin'], 'fields' => [
        'outlet_id' => $ref('Outlet', '@outlets'), 'doctor_id' => $ref('Dokter (akun)', '@users') + ['where' => ['role' => 'doctor']], 'doctor_name' => $t('Nama tampilan dokter (otomatis dari akun bila kosong)', false), 'poli' => $s('Poli', ['umum' => 'Poli Umum', 'gigi' => 'Poli Gigi', 'kia' => 'KIA', 'kecantikan' => 'Poli Kecantikan', 'igd' => 'IGD']), 'weekday' => $s('Hari', ['1' => 'Senin', '2' => 'Selasa', '3' => 'Rabu', '4' => 'Kamis', '5' => 'Jumat', '6' => 'Sabtu', '7' => 'Minggu']),
        'start_time' => $t('Mulai (HH:MM)', true), 'end_time' => $t('Selesai (HH:MM)', true), 'quota_online' => $n('Kuota booking online', true), 'quota_walkin' => $n('Kuota datang langsung'),
    ]],
    'shifts' => ['module' => 'HrPayroll', 'label' => 'Shift Kerja', 'mode' => 'cloud', 'list' => ['name', 'start_time', 'end_time'], 'fields' => ['name' => $t('Nama', true), 'start_time' => $t('Mulai (HH:MM)', true), 'end_time' => $t('Selesai (HH:MM)', true)]],
    'leaves' => ['module' => 'HrPayroll', 'label' => 'Cuti & Izin', 'mode' => 'cloud', 'list' => ['employee_id', 'type', 'start_date', 'end_date', 'status'], 'fields' => [
        'employee_id' => $ref('Karyawan', 'employees'), 'type' => $s('Jenis', ['cuti' => 'Cuti', 'sakit' => 'Sakit', 'izin' => 'Izin']), 'start_date' => $d('Mulai', true), 'end_date' => $d('Selesai', true),
        'status' => $s('Status', ['diajukan' => 'Diajukan', 'disetujui' => 'Disetujui', 'ditolak' => 'Ditolak']), 'notes' => $x('Catatan'),
    ]],
    'payroll_components' => ['module' => 'HrPayroll', 'label' => 'Komponen Gaji', 'mode' => 'cloud', 'list' => ['name', 'kind', 'calc', 'value'], 'fields' => [
        'name' => $t('Nama komponen', true), 'kind' => $s('Jenis', ['earning' => 'Pendapatan', 'deduction' => 'Potongan']),
        'calc' => $s('Cara hitung', ['fixed' => 'Nominal tetap', 'percent_base' => 'Persen dari gaji pokok', 'per_day' => 'Per hari hadir', 'overtime_hour' => 'Per jam lembur', 'late_minute' => 'Per menit terlambat', 'pph21' => 'PPh 21 (perkiraan)']), 'value' => $m('Nilai (abaikan untuk PPh 21)'),
    ]],
    'payslips' => ['module' => 'HrPayroll', 'label' => 'Slip Gaji', 'mode' => 'cloud', 'readonly' => true, 'list' => ['period', 'employee_id', 'gross', 'deductions', 'net'], 'fields' => [
        'period' => $t('Periode', true), 'employee_id' => $ref('Karyawan', 'employees'), 'gross' => $m('Bruto'), 'deductions' => $m('Potongan'), 'net' => $m('Netto'), 'detail' => $x('Rincian'),
    ]],
    'campaigns' => ['module' => 'Marketing', 'label' => 'Kampanye', 'mode' => 'cloud', 'list' => ['name', 'channel', 'start_date', 'budget', 'status'], 'fields' => [
        'name' => $t('Nama', true), 'channel' => $t('Kanal'), 'start_date' => $d('Mulai'), 'end_date' => $d('Selesai'), 'budget' => $m('Anggaran'), 'status' => $s('Status', $status),
    ]],
    'promos' => ['module' => 'Marketing', 'label' => 'Promo & Voucher', 'mode' => 'cloud', 'list' => ['code', 'name', 'discount_percent', 'valid_to'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama', true), 'discount_percent' => $m('Diskon (%)', true), 'valid_from' => $d('Berlaku dari'), 'valid_to' => $d('Sampai'),
    ]],
    'leads' => ['module' => 'Marketing', 'label' => 'Calon Pasien (CRM)', 'mode' => 'cloud', 'list' => ['name', 'phone', 'source', 'status'], 'fields' => [
        'name' => $t('Nama', true), 'phone' => $t('Telepon'), 'source' => $t('Sumber'), 'status' => $s('Status', ['baru' => 'Baru', 'dihubungi' => 'Dihubungi', 'menjadi_pasien' => 'Jadi pasien', 'tidak_berminat' => 'Tidak berminat']), 'notes' => $x('Catatan'),
    ]],
    'ga_assets' => ['module' => 'GeneralAffair', 'label' => 'Inventaris Umum', 'mode' => 'cloud', 'list' => ['code', 'name', 'location', 'condition'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama', true), 'location' => $t('Lokasi'), 'condition' => $s('Kondisi', ['baik' => 'Baik', 'rusak_ringan' => 'Rusak ringan', 'rusak_berat' => 'Rusak berat']),
    ]],
    'maintenance_requests' => ['module' => 'GeneralAffair', 'label' => 'Permintaan Perawatan', 'mode' => 'cloud', 'list' => ['title', 'location', 'priority', 'status'], 'fields' => [
        'title' => $t('Judul', true), 'location' => $t('Lokasi'), 'priority' => $s('Prioritas', ['rendah' => 'Rendah', 'sedang' => 'Sedang', 'tinggi' => 'Tinggi']), 'status' => $s('Status', ['baru' => 'Baru', 'proses' => 'Diproses', 'selesai' => 'Selesai']), 'description' => $x('Keterangan'),
    ]],
    'teleconsults' => ['module' => 'Telemedicine', 'label' => 'Telekonsultasi (Halo Dok)', 'mode' => 'cloud', 'list' => ['patient_name', 'doctor_name', 'scheduled_at', 'status'], 'fields' => [
        'patient_name' => $t('Pasien', true), 'doctor_name' => $t('Dokter', true), 'scheduled_at' => $d('Tanggal', true), 'link' => $t('Tautan konsultasi'),
        'status' => $s('Status', ['dijadwalkan' => 'Dijadwalkan', 'selesai' => 'Selesai', 'batal' => 'Batal']), 'notes' => $x('Catatan'),
    ]],

    // ================= LOKAL: inventori =================
    'stock_opnames' => ['module' => 'Inventory', 'label' => 'Stok Opname', 'mode' => 'local', 'up' => true, 'list' => ['date', 'item_id', 'system_qty', 'actual_qty'], 'fields' => [
        'date' => $d('Tanggal', true), 'item_id' => $ref('Barang', 'items'), 'batch_no' => $t('No. batch', true), 'system_qty' => $n('Stok sistem', true), 'actual_qty' => $n('Stok fisik', true), 'applied' => $b('Sudah diterapkan ke stok'), 'notes' => $x('Catatan'),
    ]],
    'stock_requests' => ['module' => 'Inventory', 'label' => 'Permintaan ke Gudang Pusat', 'mode' => 'both', 'up' => true, 'down' => true, 'list' => ['item_id', 'qty', 'status'], 'fields' => [
        'item_id' => $ref('Barang', 'items'), 'qty' => $n('Jumlah', true), 'status' => $s('Status', ['requested' => 'Diminta', 'fulfilled' => 'Dipenuhi', 'cancelled' => 'Batal']), 'notes' => $x('Catatan'),
    ]],

    // ================= LOKAL: rawat inap (hotel) =================
    // Spec Rujukan PT-7: master faskes tujuan dikelola outlet admin; kode faskes BPJS opsional [tambahan].
    'facilities' => ['module' => 'Registration', 'label' => 'Master Faskes Tujuan Rujukan', 'mode' => 'local', 'up' => true, 'list' => ['code', 'name', 'type', 'bpjs_code'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama faskes', true), 'type' => $s('Jenis', ['rs' => 'Rumah sakit', 'klinik' => 'Klinik utama / spesialis', 'puskesmas' => 'Puskesmas', 'lab' => 'Laboratorium']),
        'bpjs_code' => $t('Kode faskes BPJS'), 'address' => $x('Alamat'), 'phone' => $t('Telepon'),
    ]],
    'rooms' => ['module' => 'Inpatient', 'label' => 'Kamar', 'mode' => 'local', 'up' => true, 'list' => ['code', 'name', 'class', 'rate_per_night', 'status'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama kamar', true), 'class' => $s('Kelas', ['vip' => 'VIP', 'kelas1' => 'Kelas 1', 'kelas2' => 'Kelas 2', 'kelas3' => 'Kelas 3']),
        'rate_per_night' => $m('Tarif per malam', true), 'facilities' => $x('Fasilitas (AC, TV, kamar mandi dalam...)'),
        'status' => $s('Status', ['available' => 'Siap', 'occupied' => 'Terisi', 'cleaning' => 'Perlu dibersihkan', 'maintenance' => 'Perawatan']),
    ]],
    'housekeeping_tasks' => ['module' => 'Housekeeping', 'label' => 'Housekeeping & Fasilitas Kamar', 'mode' => 'local', 'list' => ['room_id', 'task', 'status', 'done_at'], 'fields' => [
        'room_id' => $ref('Kamar', 'rooms'), 'task' => $t('Tugas', true), 'status' => $s('Status', ['todo' => 'Belum', 'doing' => 'Dikerjakan', 'done' => 'Selesai']), 'assigned_to' => $t('Petugas'), 'done_at' => $d('Selesai pada'),
    ]],

    // ================= LOKAL: penunjang & poli =================
    'lab_tests' => ['module' => 'Laboratory', 'label' => 'Master Pemeriksaan Lab', 'mode' => 'local', 'list' => ['code', 'name', 'sample_type', 'unit', 'ref_range', 'price'], 'fields' => [
        'code' => $t('Kode', true), 'name' => $t('Nama', true), 'sample_type' => $t('Jenis sampel (mis. Darah EDTA)'), 'unit' => $t('Satuan'),
        'numeric' => $b('Hasil berupa angka'), 'ref_range' => $t('Nilai rujukan (teks tampil)'),
        'ref_low' => $m('Rujukan bawah'), 'ref_high' => $m('Rujukan atas'), 'crit_low' => $m('Batas kritis bawah'), 'crit_high' => $m('Batas kritis atas'),
        'options' => $t('Pilihan hasil non-angka (pisah koma)'), 'price' => $m('Tarif', true),
    ]],
    // Order dikerjakan lewat halaman Antrian Lab / Radiologi (Spec Laboratorium dan Radiologi), bukan form generik.
    'lab_orders' => ['module' => 'Laboratory', 'label' => 'Order & Hasil Lab', 'mode' => 'local', 'up' => true, 'readonly' => true, 'list' => ['patient_id', 'test_name', 'ordered_at', 'status', 'result_value'], 'fields' => [
        'visit_id' => $t('ID kunjungan'), 'patient_id' => $ref('Pasien', '@patients'), 'test_id' => $ref('Pemeriksaan', 'lab_tests'), 'test_name' => $t('Pemeriksaan'), 'ordered_at' => $d('Tgl order', true),
        'status' => $s('Status', \App\Core\Support\LabStatus::LAB), 'result_value' => $t('Hasil'), 'result_notes' => $x('Catatan analis'),
    ]],
    'rad_exams' => ['module' => 'Radiology', 'label' => 'Master Pemeriksaan Radiologi', 'mode' => 'local', 'list' => ['code', 'name', 'price'], 'fields' => ['code' => $t('Kode', true), 'name' => $t('Nama', true), 'price' => $m('Tarif', true)]],
    'rad_orders' => ['module' => 'Radiology', 'label' => 'Order & Hasil Radiologi', 'mode' => 'local', 'up' => true, 'readonly' => true, 'list' => ['patient_id', 'exam_name', 'ordered_at', 'status'], 'fields' => [
        'visit_id' => $t('ID kunjungan'), 'patient_id' => $ref('Pasien', '@patients'), 'exam_id' => $ref('Pemeriksaan', 'rad_exams'), 'exam_name' => $t('Pemeriksaan'), 'ordered_at' => $d('Tgl order', true),
        'status' => $s('Status', \App\Core\Support\LabStatus::RAD), 'findings' => $x('Temuan'), 'impression' => $x('Kesan'),
    ]],
    'tooth_records' => ['module' => 'Dental', 'label' => 'Catatan Gigi (Odontogram)', 'mode' => 'local', 'up' => true, 'list' => ['patient_id', 'tooth_no', 'condition', 'recorded_on'], 'fields' => [
        'patient_id' => $ref('Pasien', '@patients'), 'tooth_no' => $n('Nomor gigi (FDI 11-48)', true),
        'condition' => $s('Kondisi', ['sehat' => 'Sehat', 'karies' => 'Karies', 'tambalan' => 'Tambalan', 'mahkota' => 'Mahkota', 'akar' => 'Sisa akar', 'hilang' => 'Hilang']),
        'recorded_on' => $d('Tanggal', true), 'notes' => $x('Catatan tindakan'),
    ]],
    'aesthetic_sessions' => ['module' => 'Aesthetic', 'label' => 'Perawatan Kecantikan (Before-After)', 'mode' => 'local', 'up' => true, 'list' => ['patient_id', 'treatment', 'session_date'], 'fields' => [
        'patient_id' => $ref('Pasien', '@patients'), 'treatment' => $t('Perawatan', true), 'session_date' => $d('Tanggal', true),
        'before_photo' => $f('Foto before'), 'after_photo' => $f('Foto after'), 'notes' => $x('Catatan'),
    ]],
    'anc_visits' => ['module' => 'Kia', 'label' => 'Kunjungan ANC', 'mode' => 'local', 'up' => true, 'list' => ['patient_id', 'visit_date', 'gestational_weeks', 'next_visit'], 'fields' => [
        'patient_id' => $ref('Pasien', '@patients'), 'visit_date' => $d('Tanggal', true), 'hpht' => $d('HPHT'), 'gestational_weeks' => $n('Usia kehamilan (minggu)'), 'fundal_height' => $m('TFU (cm)'), 'next_visit' => $d('Kunjungan berikut'), 'notes' => $x('Catatan'),
    ]],
    'immunizations' => ['module' => 'Kia', 'label' => 'Imunisasi', 'mode' => 'local', 'up' => true, 'list' => ['patient_id', 'vaccine', 'dose_no', 'given_on'], 'fields' => [
        'patient_id' => $ref('Pasien', '@patients'), 'vaccine' => $t('Vaksin', true), 'dose_no' => $n('Dosis ke'), 'given_on' => $d('Tanggal', true), 'batch_no' => $t('No. batch'),
    ]],
    'growth_records' => ['module' => 'Kia', 'label' => 'Tumbuh Kembang Anak', 'mode' => 'local', 'up' => true, 'list' => ['patient_id', 'measured_on', 'weight_kg', 'height_cm'], 'fields' => [
        'patient_id' => $ref('Pasien', '@patients'), 'measured_on' => $d('Tanggal', true), 'weight_kg' => $m('BB (kg)', true), 'height_cm' => $m('TB/PB (cm)', true), 'head_circ_cm' => $m('Lingkar kepala (cm)'),
    ]],
    'triage_records' => ['module' => 'Emergency', 'label' => 'Triase IGD', 'mode' => 'local', 'up' => true, 'list' => ['patient_id', 'level', 'complaint', 'status'], 'fields' => [
        'patient_id' => $ref('Pasien', '@patients'), 'level' => $s('Level', ['merah' => 'Merah (resusitasi)', 'kuning' => 'Kuning (urgen)', 'hijau' => 'Hijau (tidak urgen)', 'hitam' => 'Hitam']),
        'complaint' => $t('Keluhan utama', true), 'arrival_at' => $d('Tanggal tiba', true), 'status' => $s('Status', ['menunggu' => 'Menunggu', 'ditangani' => 'Ditangani', 'dirujuk' => 'Dirujuk', 'pulang' => 'Pulang']),
    ]],
    'package_sales' => ['module' => 'PackageSales', 'label' => 'Penjualan & Pemakaian Paket', 'mode' => 'local', 'up' => true, 'list' => ['patient_id', 'package_id', 'sessions_total', 'sessions_used', 'status'], 'fields' => [
        'patient_id' => $ref('Pasien', '@patients'), 'package_id' => $ref('Paket', 'packages'), 'sold_at' => $d('Tgl jual', true), 'sessions_total' => $n('Total sesi', true), 'sessions_used' => $n('Sesi terpakai'),
        'expires_on' => $d('Kedaluwarsa'), 'status' => $s('Status', ['aktif' => 'Aktif', 'habis' => 'Habis', 'kedaluwarsa' => 'Kedaluwarsa']),
    ]],
    'doctor_fees' => ['module' => 'DoctorFees', 'label' => 'Fee Dokter (otomatis dari tindakan)', 'mode' => 'both', 'up' => true, 'readonly' => true, 'list' => ['doctor_name', 'invoice_number', 'item_description', 'amount', 'status'], 'fields' => [
        'doctor_id' => $t('ID dokter'), 'doctor_name' => $t('Dokter'), 'invoice_number' => $t('No. tagihan'), 'item_description' => $t('Tindakan'), 'amount' => $m('Fee'),
        'status' => $s('Status', ['unpaid' => 'Belum dibayar', 'paid' => 'Sudah dibayar']),
    ]],
    'stock_returns' => ['module' => 'Inventory', 'label' => 'Retur ke Gudang Pusat', 'mode' => 'both', 'up' => true, 'readonly' => true, 'list' => ['item_id', 'batch_no', 'qty', 'reason', 'status'], 'fields' => [
        'item_id' => $ref('Barang', 'items'), 'batch_no' => $t('Batch'), 'qty' => $n('Jumlah'), 'reason' => $t('Alasan'), 'status' => $s('Status', ['returned' => 'Dikirim ke pusat', 'received_by_central' => 'Diterima pusat']),
    ]],
    'attendance_logs' => ['module' => 'Attendance', 'label' => 'Absensi', 'mode' => 'both', 'up' => true, 'readonly' => true, 'list' => ['user_name', 'work_date', 'check_in', 'check_out', 'method'], 'fields' => [
        'user_id' => $t('ID user'), 'user_name' => $t('Nama'), 'work_date' => $d('Tanggal'), 'check_in' => $t('Masuk'), 'check_out' => $t('Pulang'), 'method' => $t('Metode'), 'latitude' => $m('Lat'), 'longitude' => $m('Lng'),
    ]],
];
