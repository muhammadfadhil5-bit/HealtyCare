<?php

namespace App\Core\Queue;

use App\Core\Sync\ConnectionStatus;

/**
 * K05 Cek Kepesertaan. Belum ada bridging BPJS/asuransi di sistem ini, jadi hasilnya selalu
 * "pending" (Menunggu verifikasi): saat offline karena koneksi, saat online karena layanan
 * verifikasi belum dikonfigurasi. Petugas lalu menandai hasilnya di Detail Kunjungan.
 * Ganti metode check() ketika integrasi BPJS (C20) tersedia.
 */
class PayerVerifier
{
    /** @return array{status: string, message: string} */
    public static function check(string $payer, ?string $policyNo = null): array
    {
        if ($payer === 'umum') {
            return ['status' => 'verified', 'message' => 'Penjamin Umum tidak perlu verifikasi.'];
        }
        $label = config("erp.payers.$payer", $payer);
        if (! self::online()) {
            return ['status' => 'pending', 'message' => "Server offline. Permintaan cek $label diantrikan; kunjungan dibuat dengan penjamin Umum dulu."];
        }

        return ['status' => 'pending', 'message' => "Layanan verifikasi $label belum terhubung. Kunjungan dibuat dengan penjamin Umum; tandai hasil verifikasi di Detail Kunjungan."];
    }

    private static function online(): bool
    {
        try {
            return (bool) (app(ConnectionStatus::class)->forSidebar()['online'] ?? false);
        } catch (\Throwable) {
            return false;
        }
    }
}
