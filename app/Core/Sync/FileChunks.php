<?php

namespace App\Core\Sync;

use App\Models\Outlet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Spec Sinkronisasi §10: lampiran dikirim per bagian 256 KB (PT-7), maks 20 MB per file, tanpa video.
 * Cloud menyusun ulang, memeriksa checksum, dan hanya meminta bagian yang hilang.
 */
class FileChunks
{
    /** Potong file lokal menjadi pesan bagian. */
    public static function split(string $fileId, string $name, string $contents, ?string $mime = null): array
    {
        self::guard(strlen($contents), $mime);
        $size = (int) config('sync.chunk_bytes', 256 * 1024);
        $parts = str_split($contents, $size) ?: [''];
        $checksum = hash('sha256', $contents);
        $out = [];
        foreach ($parts as $i => $p) {
            $out[] = ['file_id' => $fileId, 'name' => $name, 'mime' => $mime, 'size' => strlen($contents), 'checksum' => $checksum, 'total' => count($parts),
                'chunk_no' => $i, 'chunk_checksum' => hash('sha256', $p), 'data' => base64_encode($p)];
        }

        return $out;
    }

    private static function guard(int $size, ?string $mime): void
    {
        if ($size > (int) config('sync.max_file_bytes')) {
            throw ValidationException::withMessages(['file' => 'Lampiran maksimal 20 MB.']);
        }
        foreach (config('sync.blocked_mimes', []) as $b) {
            if ($mime && str_starts_with($mime, $b)) {
                throw ValidationException::withMessages(['file' => 'Lampiran video tidak dikirim ke pusat.']);
            }
        }
    }

    public static function receive(Outlet $outlet, array $d): array
    {
        self::guard((int) $d['size'], $d['mime'] ?? null);
        $raw = base64_decode($d['data'], true);
        if ($raw === false || hash('sha256', $raw) !== $d['chunk_checksum']) {
            return self::status($d['file_id']) + ['error' => 'Checksum bagian '.$d['chunk_no'].' tidak cocok; kirim ulang bagian itu.'];
        }
        DB::table('sync_files')->insertOrIgnore(['file_id' => $d['file_id'], 'outlet_id' => $outlet->id, 'name' => $d['name'], 'mime' => $d['mime'] ?? null,
            'size' => $d['size'], 'checksum' => $d['checksum'], 'total' => $d['total'], 'status' => 'incomplete', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('file_chunks')->insertOrIgnore(['outlet_id' => $outlet->id, 'file_id' => $d['file_id'], 'chunk_no' => $d['chunk_no'], 'total' => $d['total'],
            'checksum' => $d['checksum'], 'chunk_checksum' => $d['chunk_checksum'], 'data' => $d['data'], 'created_at' => now()]);
        $status = self::status($d['file_id']);
        if (! $status['missing'] && ! $status['complete']) {
            $status = self::assemble($outlet, $d['file_id']);
        }

        return $status;
    }

    public static function status(string $fileId): array
    {
        $file = DB::table('sync_files')->where('file_id', $fileId)->first();
        if (! $file) {
            return ['file_id' => $fileId, 'complete' => false, 'missing' => null];
        }
        $have = DB::table('file_chunks')->where('file_id', $fileId)->pluck('chunk_no')->map(fn ($n) => (int) $n)->all();

        return ['file_id' => $fileId, 'complete' => $file->status === 'complete',
            'missing' => $file->status === 'complete' ? [] : array_values(array_diff(range(0, $file->total - 1), $have))];
    }

    public static function complete(string $fileId): bool
    {
        return DB::table('sync_files')->where('file_id', $fileId)->where('status', 'complete')->exists();
    }

    private static function assemble(Outlet $outlet, string $fileId): array
    {
        $file = DB::table('sync_files')->where('file_id', $fileId)->first();
        $contents = DB::table('file_chunks')->where('file_id', $fileId)->orderBy('chunk_no')->pluck('data')->map(fn ($b) => base64_decode($b))->implode('');
        if (hash('sha256', $contents) !== $file->checksum) {
            DB::table('file_chunks')->where('file_id', $fileId)->delete();   // semua bagian diminta ulang

            return self::status($fileId) + ['error' => 'Checksum file tidak cocok; semua bagian dikirim ulang.'];
        }
        $path = 'sync-files/'.$outlet->id.'/'.$fileId.'-'.preg_replace('/[^A-Za-z0-9._-]/', '_', $file->name);
        Storage::disk('local')->put($path, $contents);
        DB::table('sync_files')->where('file_id', $fileId)->update(['status' => 'complete', 'path' => $path, 'updated_at' => now()]);
        DB::table('file_chunks')->where('file_id', $fileId)->delete();
        SyncGateway::fileCompleted($outlet, $fileId);

        return self::status($fileId);
    }
}
