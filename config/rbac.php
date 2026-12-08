<?php

$all = ['dashboard.view', 'sync.monitor', 'sync.conflicts', 'outlets.manage', 'users.manage', 'satusehat.view', 'satusehat.retry', 'booking.view', 'registration.view', 'emr.view', 'billing.view', 'billing.void', 'tariffs.manage',
    'inpatient.view', 'lab.view', 'radiology.view', 'pharmacy.view', 'inventory.view', 'dental.view', 'aesthetic.view', 'kia.view', 'igd.view', 'pos.view', 'housekeeping.view',
    'masterdata.view', 'insurance.view', 'procurement.view', 'warehouse.view', 'finance.view', 'hr.view', 'marketing.view', 'ga.view', 'bi.view', 'audit.view', 'attendance.view', 'dashboard.owner.view', 'dashboard.owner.finance',
    // Spec Role Manajemen §5
    'tariffs.approve', 'users.create', 'users.activate', 'roles.manage', 'procurement.manage', 'warehouse.manage', 'ga.manage', 'masterdata.manage', 'operations.view', 'reports.outlet.view', 'rooms.cleaning.update',
    // Spec HR / SDM §11
    'hr.salary.view', 'hr.employees.manage', 'hr.payroll.run', 'hr.payroll.approve', 'hr.payroll.pay', 'hr.fee.schemes.manage', 'hr.licenses.manage', 'hr.rules.manage', 'hr.rules.approve', 'hr.team.approve', 'self.view',
    // Spec Purchasing §8
    'procurement.approve.finance', 'procurement.approve.owner', 'procurement.request', 'supplier.manage', 'supply.minmax.manage', 'supplier.return.request',
    // Spec Gudang Pusat §8
    'warehouse.opname', 'warehouse.opname.approve', 'warehouse.adjust.approve', 'warehouse.disposal.approve', 'warehouse.transfer.approve', 'inventory.opname.approve',
    // Spec Integrasi §12
    'icd.manage', 'rooms.manage', 'schedules.manage', 'packages.manage', 'packages.approve', 'assets.confirm', 'assets.propose', 'fees.verify', 'reconcile.view', 'tasks.view', 'items.manage', 'insurers.manage'];

return [
    // Nama peran yang tampil di layar.
    'labels' => [
        'owner' => 'Pemilik', 'outlet_admin' => 'Admin outlet', 'finance' => 'Keuangan', 'hr' => 'SDM', 'marketing' => 'Pemasaran',
        'purchasing' => 'Purchasing', 'warehouse' => 'Gudang Pusat', 'ga' => 'General Affairs', 'it' => 'IT', 'operations' => 'Operasional', 'housekeeping' => 'Petugas Housekeeping',
        'registration' => 'Pendaftaran', 'doctor' => 'Dokter', 'nurse' => 'Perawat', 'cashier' => 'Kasir', 'pharmacist' => 'Farmasi',
        'lab_analyst' => 'Analis lab', 'radiographer' => 'Radiografer',
        'ward_nurse' => 'Perawat rawat inap',
    ],

    // Peran staf yang bisa dibuat Admin outlet.
    'outlet_staff_roles' => ['doctor', 'registration', 'nurse', 'ward_nurse', 'cashier', 'pharmacist', 'lab_analyst', 'radiographer', 'housekeeping'],

    // Spec Role Manajemen §6: role manajemen baru hanya melihat menunya sendiri (urutan = urutan menu). Item pertama selalu Dashboard [Role].
    'menus' => [
        'purchasing' => ['Dashboard', 'Procurement'],
        'warehouse' => ['Dashboard', 'CentralWarehouse'],
        'ga' => ['Dashboard', 'GeneralAffair'],
        'operations' => ['Dashboard', 'Organization', 'Tariffs', 'ReportingBi'],
        'hr' => ['Dashboard', 'HrPayroll', 'Users', 'Audit'],   // Spec HR §6: sub-menu SDM berupa kartu di halaman SDM
        'housekeeping' => ['Housekeeping'],
    ],

    'roles' => [
        'owner'      => ['*'],
        'outlet_admin' => ['dashboard.view', 'inpatient.view', 'housekeeping.view', 'registration.view', 'booking.view', 'billing.view', 'billing.void', 'inventory.view', 'pos.view', 'attendance.view', 'audit.view', 'users.manage', 'outlets.operational', 'hr.team.approve', 'inventory.opname.approve', 'rooms.manage', 'schedules.manage', 'sync.monitor'],
        'finance'    => ['dashboard.view', 'dashboard.owner.view', 'dashboard.owner.finance', 'billing.view', 'billing.void', 'tariffs.approve', 'finance.view', 'finance.manage', 'insurance.view', 'procurement.view', 'bi.view', 'attendance.view', 'hr.salary.view', 'hr.payroll.approve', 'hr.payroll.pay', 'hr.rules.approve', 'procurement.approve.finance', 'warehouse.view', 'warehouse.opname.approve', 'warehouse.adjust.approve', 'packages.approve', 'assets.confirm', 'fees.verify', 'reconcile.view', 'insurers.manage'],
        // Spec Dashboard Owner: Marketing melihat omzet, kunjungan, penjamin, layanan, obat; tanpa laba, kas, piutang, fee.
        'marketing'  => ['dashboard.view', 'dashboard.owner.view', 'marketing.view', 'booking.view', 'attendance.view', 'packages.manage'],
        'hr'         => ['dashboard.view', 'hr.view', 'attendance.view', 'users.create', 'audit.view', 'hr.salary.view', 'hr.employees.manage', 'hr.payroll.run', 'hr.fee.schemes.manage', 'hr.licenses.manage', 'hr.rules.manage'],
        'purchasing' => ['dashboard.view', 'procurement.view', 'procurement.manage', 'warehouse.view', 'supplier.manage', 'items.manage'],
        'warehouse'  => ['dashboard.view', 'warehouse.view', 'warehouse.manage', 'procurement.request', 'supply.minmax.manage', 'supplier.return.request', 'warehouse.opname', 'warehouse.transfer.approve'],
        'ga'         => ['dashboard.view', 'ga.view', 'ga.manage', 'procurement.request', 'assets.propose'],
        'it'         => ['*'],   // IT = admin sistem: akses semua modul, KECUALI data gaji (Spec HR K1, lihat User::SALARY_PERMISSIONS).
        'operations' => ['dashboard.view', 'outlets.manage', 'tariffs.manage', 'operations.view', 'reports.outlet.view'],
        'registration' => ['dashboard.view', 'registration.view', 'booking.view', 'igd.view', 'inpatient.view', 'attendance.view'],
        'doctor'     => ['dashboard.view', 'emr.view', 'dental.view', 'aesthetic.view', 'kia.view', 'igd.view', 'inpatient.view', 'attendance.view', 'audit.view'],
        'nurse'      => ['dashboard.view', 'triage.view', 'emr.view', 'inpatient.view', 'housekeeping.view', 'kia.view', 'igd.view', 'attendance.view'],
        'cashier'    => ['dashboard.view', 'billing.view', 'pos.view', 'pharmacy.view', 'attendance.view'],
        // Spec Laboratorium dan Radiologi: analis mengerjakan Antrian Lab, radiografer Antrian Radiologi.
        'lab_analyst'  => ['dashboard.view', 'lab.view', 'attendance.view'],
        'radiographer' => ['dashboard.view', 'radiology.view', 'attendance.view'],
        'housekeeping' => ['dashboard.view', 'housekeeping.view', 'rooms.cleaning.update', 'attendance.view'],
        'ward_nurse'   => ['dashboard.view', 'inpatient.view', 'housekeeping.view', 'attendance.view'],
        'pharmacist' => ['dashboard.view', 'pharmacy.view', 'inventory.view', 'pos.view', 'attendance.view'],
    ],
];
