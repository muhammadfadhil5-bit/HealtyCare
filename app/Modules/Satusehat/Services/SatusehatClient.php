<?php

namespace App\Modules\Satusehat\Services;

use App\Models\SatusehatCredential;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Klien SATUSEHAT: OAuth2 client_credentials per organisasi. Hanya dipakai di cloud. */
class SatusehatClient
{
    public function __construct(private SatusehatCredential $cred) {}

    private function env(): string
    {
        return $this->cred->environment ?: config('erp.satusehat.env');
    }

    public function token(bool $fresh = false): string
    {
        $key = 'satusehat.token.'.$this->cred->id;
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinutes(50), function () {
            $res = Http::asForm()->post(config('erp.satusehat.auth_url.'.$this->env()).'/accesstoken?grant_type=client_credentials', [
                'client_id' => $this->cred->client_id,
                'client_secret' => $this->cred->client_secret,
            ]);
            $res->throw();

            return $res->json('access_token');
        });
    }

    /** Kirim FHIR Bundle (type transaction). */
    public function postBundle(array $bundle): Response
    {
        $send = fn (string $t) => Http::withToken($t)->acceptJson()->timeout(30)
            ->post(config('erp.satusehat.base_url.'.$this->env()), $bundle);

        $res = $send($this->token());
        if ($res->status() === 401) {   // token kedaluwarsa
            $res = $send($this->token(fresh: true));
        }

        return $res;
    }

    /** Cari nomor IHS lewat NIK di Master Patient Index / Practitioner. Hasil di-cache (hash NIK, bukan NIK mentah). */
    public function lookupIhs(string $type, string $nik): ?string
    {
        $hash = hash('sha256', $nik);
        $cached = \Illuminate\Support\Facades\DB::table('satusehat_identities')->where('subject_type', $type)->where('nik_hash', $hash)->first();
        if ($cached?->ihs_number) {
            return $cached->ihs_number;
        }
        $resource = $type === 'patient' ? 'Patient' : 'Practitioner';
        $send = fn (string $t) => Http::withToken($t)->acceptJson()->timeout(20)->get(config('erp.satusehat.base_url.'.$this->env())."/$resource", ['identifier' => 'https://fhir.kemkes.go.id/id/nik|'.$nik]);
        $res = $send($this->token());
        if ($res->status() === 401) {
            $res = $send($this->token(fresh: true));
        }
        $res->throw();
        $ihs = $res->json('entry.0.resource.id');
        if ($ihs) {
            \Illuminate\Support\Facades\DB::table('satusehat_identities')->updateOrInsert(['subject_type' => $type, 'nik_hash' => $hash], ['id' => (string) \Illuminate\Support\Str::uuid(), 'ihs_number' => $ihs, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $ihs;
    }
}
