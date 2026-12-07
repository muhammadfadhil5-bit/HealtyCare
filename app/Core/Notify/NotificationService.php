<?php

namespace App\Core\Notify;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pengiriman pesan ke pasien. Driver: "log" (default, tulis ke log) atau "webhook" (POST JSON {to,message} ke ERP_NOTIFY_WEBHOOK,
 * sehingga penyedia WhatsApp/SMS apa pun dapat dipasang lewat gateway sendiri). Kegagalan tidak pernah menggagalkan proses bisnis.
 */
class NotificationService
{
    public static function send(?string $to, string $message): bool
    {
        if (! $to) {
            return false;
        }
        try {
            if (config('erp.notify.driver') === 'webhook' && ($url = config('erp.notify.webhook_url'))) {
                return Http::timeout(8)->post($url, ['to' => $to, 'message' => $message])->successful();
            }
            Log::info('[notify] '.$to.': '.$message);

            return true;
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
