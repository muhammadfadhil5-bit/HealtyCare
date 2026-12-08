<?php

return [
    // cloud = ERP manajemen (kantor pusat) | local = server di outlet (klinik/apotek)
    'mode' => env('ERP_MODE', 'cloud'),
    'cloud_url' => env('ERP_CLOUD_URL'),

    'classifications' => [
        'pratama' => ['label' => 'Klinik Pratama', 'kind' => 'clinic'],
        'utama'   => ['label' => 'Klinik Utama',   'kind' => 'clinic'],
        'apotek'  => ['label' => 'Apotek',         'kind' => 'pharmacy'],
    ],

    // Layanan yang bisa dipilih per outlet. 'requires' = harus ikut aktif.
    'services' => [
        'rawat_jalan'    => ['label' => 'Rawat Jalan',    'kind' => ['clinic'],             'requires' => [], 'modules' => ['Registration', 'Emr', 'Billing', 'PackageSales', 'DoctorFees']],
        'rawat_inap'     => ['label' => 'Rawat Inap',     'kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Inpatient', 'Housekeeping']],
        'laboratorium'   => ['label' => 'Laboratorium',   'kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Laboratory']],
        'radiologi'      => ['label' => 'Radiologi',      'kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Radiology']],
        'farmasi'        => ['label' => 'Farmasi Klinik', 'kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Pharmacy', 'Inventory']],
        'poli_gigi'      => ['label' => 'Poli Gigi',      'kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Dental']],
        'poli_kecantikan'=> ['label' => 'Poli Kecantikan','kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Aesthetic']],
        'kia'            => ['label' => 'KIA',            'kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Kia']],
        'igd'            => ['label' => 'IGD',            'kind' => ['clinic'],             'requires' => ['rawat_jalan'], 'modules' => ['Emergency']],
        'pos_apotek'     => ['label' => 'POS Apotek',     'kind' => ['pharmacy'],           'requires' => [], 'modules' => ['PosApotek', 'Billing', 'Inventory']],
        'booking_online' => ['label' => 'Booking Online', 'kind' => ['clinic', 'pharmacy'], 'requires' => [], 'modules' => ['BookingDesk']],
    ],

    'presets' => [
        'pratama_rj'       => ['label' => 'Pratama Rawat Jalan',        'classification' => 'pratama', 'services' => ['rawat_jalan', 'farmasi', 'booking_online']],
        'pratama_ri'       => ['label' => 'Pratama + Rawat Inap',       'classification' => 'pratama', 'services' => ['rawat_jalan', 'rawat_inap', 'farmasi', 'laboratorium', 'booking_online']],
        'utama'            => ['label' => 'Utama (lengkap)',            'classification' => 'utama',   'services' => ['rawat_jalan', 'rawat_inap', 'farmasi', 'laboratorium', 'radiologi', 'igd', 'booking_online']],
        'apotek'           => ['label' => 'Apotek',                     'classification' => 'apotek',  'services' => ['pos_apotek', 'booking_online']],
    ],

    // Spec Rujukan: poli/spesialis tujuan rujukan keluar; biaya administrasi rujukan memakai tarif kode ini.
    'referral_specialties' => ['penyakit_dalam' => 'Penyakit Dalam', 'anak' => 'Anak', 'obgyn' => 'Kebidanan & Kandungan', 'bedah' => 'Bedah', 'saraf' => 'Saraf',
        'jantung' => 'Jantung & Pembuluh Darah', 'paru' => 'Paru', 'mata' => 'Mata', 'tht' => 'THT', 'kulit' => 'Kulit & Kelamin', 'jiwa' => 'Kejiwaan',
        'orthopedi' => 'Orthopedi', 'urologi' => 'Urologi', 'gigi_spesialis' => 'Gigi Spesialis', 'rehab' => 'Rehabilitasi Medik', 'igd' => 'IGD'],
    'referral_fee_code' => 'ADM-RUJUK',
    'payers' => ['umum' => 'Umum / Tunai', 'bpjs' => 'BPJS Kesehatan', 'asuransi' => 'Asuransi Swasta', 'perusahaan' => 'Perusahaan'],

    'modules' => [
        // Modul yang aktif di server cloud (manajemen)
        'cloud' => ['Dashboard', 'Entities', 'Organization', 'Satusehat', 'OnlineBooking', 'Users', 'MasterData', 'Insurance', 'Procurement', 'CentralWarehouse', 'Finance', 'PaymentGateway', 'HrPayroll', 'Marketing', 'GeneralAffair', 'Telemedicine', 'ReportingBi', 'Audit'],
        // Modul dasar di server lokal; sisanya turun dari layanan outlet
        'local_base' => ['Dashboard', 'Entities', 'Users', 'Attendance', 'Audit'],
        // Untuk dev/tes: paksa daftar modul lokal (pisahkan koma), mis. ERP_LOCAL_MODULES=Registration,Emr,Billing
        'local_override' => env('ERP_LOCAL_MODULES') ? explode(',', env('ERP_LOCAL_MODULES')) : null,
    ],

    // Poli yang tersedia -> layanan outlet yang mensyaratkannya (null = selalu ada bila rawat jalan)
    'polis' => [
        'umum' => ['label' => 'Poli Umum', 'service' => null],
        'gigi' => ['label' => 'Poli Gigi', 'service' => 'poli_gigi'],
        'kia' => ['label' => 'KIA', 'service' => 'kia'],
        'kecantikan' => ['label' => 'Poli Kecantikan', 'service' => 'poli_kecantikan'],
        'igd' => ['label' => 'IGD', 'service' => 'igd'],
        'ranap' => ['label' => 'Rawat Inap', 'service' => 'rawat_inap', 'hidden' => true],
    ],

    // Spec Kasir dan Split Bill: metode bayar kasir rawat jalan. Biaya admin kartu kredit PT-1 (sementara 2%).
    'cashier_methods' => ['tunai' => 'Tunai', 'edc_debit' => 'EDC Debit', 'edc_kredit' => 'EDC Kredit', 'transfer' => 'Transfer', 'qris' => 'QRIS'],
    // Spec Rawat Inap PT-4: fee tindakan keperawatan bila belum ada aturan fee (asumsi, % dari tarif).
    'nurse_fee_percent' => (float) env('ERP_NURSE_FEE_PERCENT', 10),
    'credit_card_fee_percent' => 2,
    'payment_methods' => ['tunai' => 'Tunai', 'transfer' => 'Transfer', 'qris' => 'QRIS', 'kartu' => 'Kartu Debit/Kredit', 'bpjs' => 'BPJS (klaim)', 'asuransi' => 'Asuransi (klaim)', 'edc_debit' => 'EDC Debit', 'edc_kredit' => 'EDC Kredit', 'saldo' => 'Saldo pasien'],

    // Katalog menu. 'built' = sudah ada implementasinya; selain itu memakai halaman placeholder.
    // Akun testing di dropdown halaman login (hanya APP_ENV=local). Kata sandi testing: "password".
    // Spec Dashboard Owner (PT-5): outlet dianggap belum sinkron bila data terakhir lebih lama dari batas ini (jam).
    'owner_dashboard' => ['stale_hours' => (int) env('OWNER_DASHBOARD_STALE_HOURS', 24), 'satusehat_for_marketing' => true],

    // Akun demo di dropdown login (lingkungan local saja), mengikuti mode server: cloud = akun manajemen, local = akun outlet.
    'demo_accounts' => [
      'cloud' => [
        'owner@demo.test' => 'Owner',
        'finance@demo.test' => 'Finance',
        'marketing@demo.test' => 'Marketing',
        'hr@demo.test' => 'SDM',
        'it@demo.test' => 'IT',
        'purchasing@demo.test' => 'Purchasing',
        'warehouse@demo.test' => 'Gudang Pusat',
        'ga@demo.test' => 'General Affairs',
        'operations@demo.test' => 'Operasional',
      ],
      'local' => [
        'admin.outlet@demo.test' => 'Admin Outlet',
        'dokter.umum@demo.test' => 'Dokter Umum',
        'dokter.gigi@demo.test' => 'Dokter Gigi',
        'dokter.kia@demo.test' => 'Dokter KIA',
        'pendaftaran@demo.test' => 'Pendaftaran',
        'perawat@demo.test' => 'Perawat',
        'kasir@demo.test' => 'Kasir',
        'farmasi@demo.test' => 'Farmasi',
        'lab@demo.test' => 'Analis Lab',
        'radiologi@demo.test' => 'Radiografer',
        'lab2@demo.test' => 'Analis Lab 2',
        'rawatinap@demo.test' => 'Perawat Rawat Inap',
        'housekeeping@demo.test' => 'Housekeeping',
      ],
    ],

    'module_catalog' => [
        'Dashboard'    => ['label' => 'Dashboard',          'icon' => 'layout-dashboard', 'route' => 'dashboard',          'permission' => 'dashboard.view', 'built' => true],
        'Organization' => ['label' => 'Organisasi & Outlet', 'icon' => 'building-2',       'route' => 'outlets.index',      'permission' => 'outlets.manage', 'built' => true],
        'Satusehat'    => ['label' => 'SATUSEHAT',          'icon' => 'activity',         'route' => 'satusehat.home',    'permission' => 'satusehat.view', 'built' => true],
        'OnlineBooking'=> ['label' => 'Booking Online',     'icon' => 'calendar-check',   'route' => 'bookings.index',     'permission' => 'booking.view',   'built' => true],
        'Registration' => ['label' => 'Pendaftaran & Antrian','icon' => 'user-plus',       'route' => 'patients.index',     'permission' => 'registration.view', 'built' => true],
        'Emr'          => ['label' => 'Rekam Medis (RME)',  'icon' => 'stethoscope',      'route' => 'emr.index',          'permission' => 'emr.view', 'built' => true],
        'Billing'      => ['label' => 'Kasir & Billing',    'icon' => 'receipt',          'route' => 'billing.index',      'permission' => 'billing.view', 'built' => true],
        'Inpatient'    => ['label' => 'Rawat Inap',         'icon' => 'bed-double',       'route' => 'inpatient.index', 'permission' => 'inpatient.view', 'built' => true],
        'Laboratory'   => ['label' => 'Laboratorium',       'icon' => 'flask-conical',    'permission' => 'lab.view', 'built' => true, 'route' => 'lab.index'],
        'Radiology'    => ['label' => 'Radiologi',          'icon' => 'scan',             'permission' => 'radiology.view', 'built' => true, 'route' => 'radiology.index'],
        'Pharmacy'     => ['label' => 'Farmasi',            'icon' => 'pill',             'route' => 'pharmacy.index',     'permission' => 'pharmacy.view', 'built' => true],
        'Inventory'    => ['label' => 'Stok & Inventori',   'icon' => 'boxes',            'route' => 'stock.index',        'permission' => 'inventory.view', 'built' => true],
        'Dental'       => ['label' => 'Poli Gigi',          'icon' => 'smile',            'route' => 'dental.index',       'permission' => 'dental.view', 'built' => true],
        'Aesthetic'    => ['label' => 'Poli Kecantikan',    'icon' => 'sparkles',         'permission' => 'aesthetic.view', 'built' => true],
        'Kia'          => ['label' => 'KIA',                'icon' => 'baby',             'permission' => 'kia.view', 'built' => true],
        'Emergency'    => ['label' => 'IGD',                'icon' => 'siren',            'route' => 'igd.index', 'permission' => 'igd.view', 'built' => true],
        'PosApotek'    => ['label' => 'POS Apotek',         'icon' => 'shopping-cart',    'route' => 'pos.index',          'permission' => 'pos.view', 'built' => true],

        'Users'        => ['label' => 'Pengguna',            'icon' => 'users',            'route' => 'users.index',        'permission' => 'users.access', 'built' => true],
        'MasterData'   => ['label' => 'Master Data',         'icon' => 'database',         'permission' => 'masterdata.view', 'built' => true],
        'Insurance'    => ['label' => 'Penjamin & Klaim',    'icon' => 'shield-check',     'route' => 'insurance.home', 'permission' => 'insurance.view', 'built' => true],
        'Procurement'  => ['label' => 'Pembelian & Pemasok','icon' => 'truck',           'route' => 'procurement.index',  'permission' => 'procurement.view', 'built' => true],
        'CentralWarehouse' => ['label' => 'Gudang Pusat',    'icon' => 'warehouse',        'route' => 'warehouse.index',    'permission' => 'warehouse.view', 'built' => true],
        'Finance'      => ['label' => 'Keuangan & Akuntansi','icon' => 'landmark',         'route' => 'finance.index', 'permission' => 'finance.view', 'built' => true],
        'PaymentGateway' => ['label' => 'Pembayaran Online',   'icon' => 'credit-card',      'permission' => 'finance.view', 'built' => true],
        'HrPayroll'    => ['label' => 'SDM & Penggajian',       'icon' => 'briefcase',        'route' => 'payroll.home',      'permission' => 'hr.view', 'built' => true],
        'Marketing'    => ['label' => 'Pemasaran & CRM',     'icon' => 'megaphone',        'permission' => 'marketing.view', 'built' => true],
        'GeneralAffair'=> ['label' => 'Umum & Aset',      'icon' => 'wrench',           'permission' => 'ga.view', 'built' => true],
        'Telemedicine' => ['label' => 'Telemedisin',        'icon' => 'video',            'permission' => 'masterdata.view', 'built' => true],
        'ReportingBi'  => ['label' => 'Laporan & BI',        'icon' => 'bar-chart-3',      'route' => 'bi.index',           'permission' => 'bi.view', 'built' => true],
        'Audit'        => ['label' => 'Audit Trail',         'icon' => 'scroll-text',      'route' => 'audit.index',        'permission' => 'audit.view', 'built' => true],
        'Attendance'   => ['label' => 'Absensi',             'icon' => 'map-pin',          'route' => 'attendance.index',   'permission' => 'attendance.view', 'built' => true],
        'DoctorFees'   => ['label' => 'Fee Dokter',          'icon' => 'coins',            'route' => 'entity.index', 'params' => ['entity' => 'doctor_fees'], 'permission' => 'billing.view', 'built' => true],
        'PackageSales' => ['label' => 'Paket Layanan',       'icon' => 'package',          'route' => 'packages.index',     'permission' => 'registration.view', 'built' => true],
        'Housekeeping' => ['label' => 'Status Kamar',      'icon' => 'brush',            'route' => 'housekeeping.index', 'permission' => 'housekeeping.view', 'built' => true],
        'BookingDesk'  => ['label' => 'Booking Masuk',      'icon' => 'calendar-check',   'route' => 'bookingdesk.index', 'permission' => 'booking.view', 'built' => true],
    ],

    // Tabel yang dari outlet diterapkan ke cloud (BI & monitoring). Kosongkan bila kebijakan data klinis di cloud belum diputuskan.
    'version' => '3.0.0',
    // Spec Sinkronisasi §3: alamat Reverb cloud untuk daemon outlet (kosong = dari ERP_CLOUD_URL, http→ws).
    'reverb_url' => env('ERP_REVERB_URL'),
    'min_app_version' => env('ERP_MIN_APP_VERSION'),   // kosong = tidak membatasi
    'notify' => ['driver' => env('ERP_NOTIFY_DRIVER', 'log'), 'webhook_url' => env('ERP_NOTIFY_WEBHOOK')],

    // K03/K06: ruang tujuan panggilan Antrian Triase (tampil di layar antrian).
    'triage_rooms' => array_filter(array_map('trim', explode(',', env('ERP_TRIAGE_ROOMS', 'Ruang Triase 1,Ruang Triase 2')))),

    // K04: jam tutup outlet. Booking hari itu yang belum check-in otomatis Tidak hadir. [asumsi spec: jam terpisah dari jam operasional]
    'booking_closing_time' => env('ERP_BOOKING_CLOSING_TIME', '21:00'),

    'sync_up' => ['patients', 'visits', 'invoices', 'payments', 'bookings', 'pos_sales', 'cash_deposits', 'stock_movements', 'receivables'],

    // Spec Keuangan: batas approval Owner (Rp) dan toleransi tanggal pencocokan mutasi (PT-1, PT-6).
    // Spec Role Manajemen 8 / PT-1: batas PO yang perlu persetujuan Owner (disimpan di pengaturan, bukan kode).
    'procurement' => ['po_approval_limit' => (float) env('PO_APPROVAL_LIMIT', 10000000)],
    // Spec Role Manajemen 13: 2FA wajib untuk role manajemen.
    'management_2fa' => (bool) env('MANAGEMENT_2FA', true),

    'finance' => [
        'deposit_diff_limit' => 50000,
        'payable_limit' => 10000000,
        'fee_limit' => (float) env('FINANCE_FEE_LIMIT', 10000000),
        'match_days' => (int) env('FINANCE_MATCH_DAYS', 3),
    ],

    'attendance' => [
        // Metode absensi. Tambah finger/NFC/wajah dengan kelas baru yang mengimplementasi AttendanceMethod.
        'methods' => ['gps' => \App\Core\Attendance\GpsMethod::class],
    ],

    'satusehat' => [
        'env' => env('SATUSEHAT_ENV', 'sandbox'),
        'auth_url' => [
            'sandbox' => 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1',
            'production' => 'https://api-satusehat.kemkes.go.id/oauth2/v1',
        ],
        'base_url' => [
            'sandbox' => 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1',
            'production' => 'https://api-satusehat.kemkes.go.id/fhir-r4/v1',
        ],
        'max_attempts' => 6,
    ],
];
