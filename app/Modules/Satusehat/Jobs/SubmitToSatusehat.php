<?php

namespace App\Modules\Satusehat\Jobs;

use App\Models\SatusehatCredential;
use App\Models\SatusehatSubmission as S;
use App\Modules\Satusehat\Services\EncounterBundleBuilder;
use App\Modules\Satusehat\Services\SatusehatClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SubmitToSatusehat implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1; // retry diatur manual lewat status + release()

    public function __construct(public string $submissionId) {}

    public function handle(): void
    {
        $s = S::with('outlet')->find($this->submissionId);
        if (! $s || $s->status === S::SENT) {
            return;
        }

        $cred = SatusehatCredential::where('organization_id', $s->outlet->organization_id)->first();
        if (! $cred) {
            $this->attention($s, 'Kredensial SATUSEHAT organisasi belum diisi.');
            return;
        }

        $s->update(['status' => S::PROCESSING, 'attempts' => $s->attempts + 1]);

        $payload = $s->payload;
        $client = new SatusehatClient($cred);
        try {
            foreach ([['patient', 'patient_nik', 'patient_ihs'], ['practitioner', 'practitioner_nik', 'practitioner_ihs']] as [$type, $nikKey, $ihsKey]) {
                if (empty($payload[$ihsKey]) && ! empty($payload[$nikKey])) {
                    $payload[$ihsKey] = $client->lookupIhs($type, $payload[$nikKey]);
                }
            }
        } catch (ConnectionException|\Illuminate\Http\Client\RequestException $e) {
            $this->retryLater($s, 'Pencarian IHS: '.$e->getMessage());
            return;
        }

        try {
            $bundle = EncounterBundleBuilder::build($payload, $cred->organization_ihs_id);
        } catch (\InvalidArgumentException $e) {
            $this->attention($s, 'Data belum lengkap: '.$e->getMessage());   // butuh perbaikan manusia
            return;
        }

        try {
            $res = $client->postBundle($bundle);
        } catch (ConnectionException|\Illuminate\Http\Client\RequestException $e) {
            $this->retryLater($s, 'Koneksi: '.$e->getMessage());
            return;
        }

        if ($res->successful()) {
            $s->update(['status' => S::SENT, 'response' => $res->json(), 'sent_at' => now(), 'last_error' => null]);
        } elseif ($res->serverError() || $res->status() === 429) {
            $this->retryLater($s, "HTTP {$res->status()}");
        } else {
            // 4xx: Bundle ditolak. Perlu dilihat manusia (Org ID, Location, IHS nakes, mapping terminologi, ...)
            $s->update(['response' => $res->json()]);
            $this->attention($s, "Ditolak SATUSEHAT (HTTP {$res->status()})");
        }
    }

    private function retryLater(S $s, string $why): void
    {
        if ($s->attempts >= config('erp.satusehat.max_attempts')) {
            $this->attention($s, "Gagal setelah {$s->attempts} percobaan: {$why}");
            return;
        }
        $delay = min(3600, 30 * (2 ** $s->attempts));
        $s->update(['status' => S::FAILED, 'last_error' => $why, 'next_retry_at' => now()->addSeconds($delay)]);
        static::dispatch($s->id)->delay($delay);
    }

    private function attention(S $s, string $why): void
    {
        $s->update(['status' => S::NEEDS_ATTENTION, 'last_error' => $why]);
    }
}
