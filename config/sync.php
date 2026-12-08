<?php

/*
 * Spec Sinkronisasi WebSocket §5, §6, §8, PT-4..PT-9.
 * Aturan per tabel non-entitas. Entitas generik memakai kunci `priority` / `conflict` / `parents` di config/entities.php.
 * conflict: owner  = hanya pemilik (outlet) yang mengubah; versi lama diabaikan
 *           append = baris baru saja, tidak pernah diubah
 *           latest = dua arah, versi terbaru menang (jam cloud saat diterima, seri → versi lebih tinggi)
 *           cloud  = dikelola pusat; perubahan dari outlet ditolak (failed)
 * parents:  kolom → tabel induk. Data ditunda (deferred) bila induknya belum ada di cloud.
 * date:     kolom tanggal transaksi untuk cek periode tertutup (ack rejected + pengecualian Finance).
 */
return [
    'batch_records' => 100,
    'batch_bytes' => 512 * 1024,
    'stuck_after' => 5,
    'ack_timeout' => 30,
    'reconnect_backoff' => [5, 10, 20, 40, 60],
    'chunk_bytes' => 256 * 1024,
    'max_file_bytes' => 20 * 1024 * 1024,
    'blocked_mimes' => ['video/'],
    'warn_hours' => 6,
    'deferred_warn_hours' => 24,
    'pull_page' => 500,

    'tables' => [
        'payments' => ['priority' => 1, 'conflict' => 'owner', 'parents' => ['invoice_id' => 'invoices'], 'date' => 'paid_at'],
        'cash_deposits' => ['priority' => 1, 'conflict' => 'owner', 'date' => 'business_date'],
        'receivables' => ['priority' => 1, 'conflict' => 'owner', 'parents' => ['invoice_id' => 'invoices']],
        'invoices' => ['priority' => 1, 'conflict' => 'owner', 'parents' => ['visit_id' => 'visits']],
        'pos_sales' => ['priority' => 1, 'conflict' => 'owner', 'date' => 'created_at'],
        'patients' => ['priority' => 2, 'conflict' => 'latest'],
        'visits' => ['priority' => 2, 'conflict' => 'owner', 'parents' => ['patient_id' => 'patients']],
        'encounters' => ['priority' => 2, 'conflict' => 'owner'],
        'bookings' => ['priority' => 2, 'conflict' => 'latest'],
        'users' => ['priority' => 2, 'conflict' => 'special'],
        'stock_movements' => ['priority' => 3, 'conflict' => 'append'],
        'attendance_logs' => ['priority' => 4, 'conflict' => 'append'],
        'audit_logs' => ['priority' => 4, 'conflict' => 'append'],
        'password_reset_audits' => ['priority' => 4, 'conflict' => 'append'],
        'tariffs' => ['priority' => 3, 'conflict' => 'cloud'],
    ],
];
