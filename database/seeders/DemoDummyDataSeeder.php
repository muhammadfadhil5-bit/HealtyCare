<?php

namespace Database\Seeders;

use App\Core\Billing\BillingService;
use App\Core\Inventory\StockService;
use App\Core\Queue\StageQueue;
use App\Models\Booking;
use App\Models\Consultation;
use App\Models\Entity;
use App\Models\Invoice;
use App\Models\Outlet;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data dummy operasional untuk outlet aktif: obat & stok, pasien, kunjungan 14 hari
 * (lengkap dengan pemeriksaan, tagihan, pembayaran), booking, dan absensi staf.
 *
 * Aman dijalankan ulang: pasien bertanda MRN "DMY-" dilewati bila sudah ada.
 * Jalankan: php artisan db:seed --class=DemoDummyDataSeeder
 */
class DemoDummyDataSeeder extends Seeder
{
    private const PREFIX = 'DMY-';

    public function run(): void
    {
        $outlet = Outlet::current();
        if (! $outlet) {
            $this->command?->warn('Data dummy dilewati: belum ada outlet aktif di server ini.');
            return;
        }
        if (Patient::where('mrn', 'like', self::PREFIX.'%')->exists()) {
            $this->command?->warn('Data dummy sudah ada (pasien DMY-*). Tidak ada yang ditambahkan.');
            return;
        }

        mt_srand(20261206); // hasil sama setiap kali dijalankan
        $this->call(DemoClinicDataSeeder::class);

        DB::transaction(function () use ($outlet) {
            $items = $this->seedItemsAndStock($outlet);
            $patients = $this->seedPatients($outlet);
            $this->seedVisits($outlet, $patients, $items);
            $this->seedBookings($outlet);
            $this->seedAttendance($outlet);
        });

        $this->command?->info('Data dummy siap: '.count(self::ITEMS).' obat, 40 pasien, kunjungan 14 hari terakhir, booking, dan absensi.');
    }

    private const ITEMS = [
        ['OBT-PCT500', 'Paracetamol 500 mg', 'obat', 'tablet', 'Paracetamol', 150, 400],
        ['OBT-AMX500', 'Amoxicillin 500 mg', 'obat', 'kapsul', 'Amoxicillin', 450, 1200],
        ['OBT-IBU400', 'Ibuprofen 400 mg', 'obat', 'tablet', 'Ibuprofen', 300, 800],
        ['OBT-CTM4', 'CTM 4 mg', 'obat', 'tablet', 'Chlorpheniramine', 60, 200],
        ['OBT-OMZ20', 'Omeprazole 20 mg', 'obat', 'kapsul', 'Omeprazole', 500, 1500],
        ['OBT-ANT', 'Antasida Doen', 'obat', 'tablet', 'Aluminium hidroksida', 100, 300],
        ['OBT-MTF500', 'Metformin 500 mg', 'obat', 'tablet', 'Metformin', 200, 600],
        ['OBT-AML5', 'Amlodipine 5 mg', 'obat', 'tablet', 'Amlodipine', 250, 700],
        ['OBT-SFE', 'Tablet Tambah Darah', 'obat', 'tablet', 'Ferrous sulfate', 120, 350],
        ['OBT-OBH', 'OBH Sirup 100 ml', 'obat', 'botol', 'Dextromethorphan', 9000, 15000],
        ['BHP-KASA', 'Kasa Steril', 'bhp', 'lembar', null, 1500, 3000],
        ['BHP-SPUIT3', 'Spuit 3 ml', 'bhp', 'pcs', null, 1800, 3500],
    ];

    private const DIAGNOSES = [
        'umum' => [['J06.9', 'Infeksi saluran napas atas akut'], ['K30', 'Dispepsia'], ['I10', 'Hipertensi esensial'], ['E11.9', 'Diabetes melitus tipe 2'], ['A09', 'Diare dan gastroenteritis'], ['R51', 'Sakit kepala']],
        'gigi' => [['K02.1', 'Karies dentin'], ['K04.0', 'Pulpitis'], ['K05.1', 'Gingivitis kronis'], ['K08.1', 'Kehilangan gigi']],
        'kia' => [['Z34.9', 'Pengawasan kehamilan normal'], ['Z23', 'Imunisasi'], ['D50.9', 'Anemia defisiensi besi'], ['Z00.1', 'Pemeriksaan kesehatan anak rutin']],
    ];

    private const COMPLAINTS = [
        'umum' => ['Demam 2 hari, batuk pilek', 'Nyeri ulu hati setelah makan', 'Pusing dan tengkuk berat', 'Kontrol gula darah', 'BAB cair sejak semalam', 'Sakit kepala berulang'],
        'gigi' => ['Gigi geraham kanan berlubang', 'Gigi ngilu saat minum dingin', 'Gusi berdarah saat sikat gigi', 'Ingin cabut gigi goyang'],
        'kia' => ['Kontrol kehamilan bulan ke-6', 'Imunisasi anak', 'Lemas, wajah pucat', 'Timbang dan cek tumbuh kembang'],
    ];

    private function seedItemsAndStock(Outlet $outlet): array
    {
        $items = [];
        foreach (self::ITEMS as [$code, $name, $cat, $unit, $generic, $buy, $sell]) {
            $item = Entity::for('items')->newQuery()->firstOrCreate(['code' => $code], [
                'outlet_id' => null, 'name' => $name, 'category' => $cat, 'unit' => $unit, 'generic_name' => $generic,
                'narcotic' => false, 'min_stock' => 50, 'price_buy' => $buy, 'price_sell' => $sell, 'is_active' => true,
            ]);
            $qty = mt_rand(3, 30) * 10;
            StockService::receive($outlet->id, $item->id, $qty, 'B'.now()->format('ym').'-'.substr($code, 4), now()->addMonths(mt_rand(4, 24))->toDateString(), 'distribution_in', 'distribution', 'DMY-DIST-01', 'Stok awal data dummy');
            $items[$code] = $item;
        }
        // Satu obat sengaja di bawah stok minimum supaya peringatan stok terlihat.
        $excess = StockService::balance($outlet->id, $items['OBT-AMX500']->id) - 20;
        if ($excess > 0) {
            StockService::issue($outlet->id, $items['OBT-AMX500']->id, $excess, 'adjustment', 'dummy', null, 'Penyesuaian data dummy');
        }

        return $items;
    }

    private function seedPatients(Outlet $outlet): array
    {
        $names = [
            ['Ahmad Fauzi', 'L'], ['Siti Nurhaliza', 'P'], ['Bambang Sutrisno', 'L'], ['Ratna Sari', 'P'], ['Joko Widodo Putra', 'L'],
            ['Lestari Handayani', 'P'], ['Hendra Gunawan', 'L'], ['Wulan Puspitasari', 'P'], ['Rudi Hartono', 'L'], ['Fitri Ramadhani', 'P'],
            ['Agung Prasetyo', 'L'], ['Intan Permatasari', 'P'], ['Yusuf Maulana', 'L'], ['Nadia Kusuma', 'P'], ['Teguh Santoso', 'L'],
            ['Ayu Lestari', 'P'], ['Dimas Saputra', 'L'], ['Mega Wati', 'P'], ['Fajar Nugroho', 'L'], ['Rina Oktaviani', 'P'],
            ['Eko Purnomo', 'L'], ['Sri Wahyuni', 'P'], ['Arif Rahman', 'L'], ['Dian Novitasari', 'P'], ['Bayu Aji', 'L'],
            ['Kartika Dewi', 'P'], ['Imam Syafi\'i', 'L'], ['Novi Andriani', 'P'], ['Galih Pratama', 'L'], ['Putri Amelia', 'P'],
            ['Wahyu Hidayat', 'L'], ['Yuni Astuti', 'P'], ['Andi Setiawan', 'L'], ['Larasati Ningrum', 'P'], ['Rizky Firmansyah', 'L'],
            ['Anisa Rahmawati', 'P'], ['Danu Wirawan', 'L'], ['Citra Maharani', 'P'], ['Aditya Nugraha', 'L'], ['Salsabila Zahra', 'P'],
        ];
        $streets = ['Jl. Merdeka', 'Jl. Asia Afrika', 'Jl. Dago', 'Jl. Pasteur', 'Jl. Cihampelas', 'Jl. Soekarno-Hatta', 'Jl. Buah Batu', 'Jl. Setiabudi'];
        $patients = [];
        foreach ($names as $i => [$name, $sex]) {
            $birth = Carbon::create(mt_rand(1955, 2022), mt_rand(1, 12), mt_rand(1, 28));
            $nik = '3273'.str_pad((string) mt_rand(1, 99), 2, '0', STR_PAD_LEFT).$birth->format('d').$birth->format('m').$birth->format('y').str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
            $patients[] = Patient::create([
                'outlet_id' => $outlet->id, 'mrn' => self::PREFIX.str_pad((string) ($i + 1), 5, '0', STR_PAD_LEFT), 'name' => $name, 'sex' => $sex,
                'birth_date' => $birth->toDateString(), 'nik' => $nik, 'identity_type' => 'NIK', 'identity_number' => $nik,
                'phone' => '08'.mt_rand(11, 59).mt_rand(1000000, 9999999), 'address' => $streets[array_rand($streets)].' No. '.mt_rand(1, 250).', Bandung',
                'allergies' => mt_rand(1, 8) === 1 ? 'Amoxicillin' : null,
            ]);
        }

        return $patients;
    }

    private function seedVisits(Outlet $outlet, array $patients, array $items): void
    {
        $doctors = [
            'umum' => User::where('email', 'dokter.umum@demo.test')->first(),
            'gigi' => User::where('email', 'dokter.gigi@demo.test')->first(),
            'kia' => User::where('email', 'dokter.kia@demo.test')->first(),
        ];
        $cashier = User::where('email', 'kasir@demo.test')->first();
        $tariff = fn (string $code) => DB::table('tariffs')->where('code', $code)->first();
        $consultTariff = ['umum' => $tariff('KONS-UMUM'), 'gigi' => $tariff('KONS-GIGI'), 'kia' => $tariff('KONS-KIA')];
        $drugs = ['OBT-PCT500', 'OBT-AMX500', 'OBT-IBU400', 'OBT-CTM4', 'OBT-OMZ20', 'OBT-ANT', 'OBT-MTF500', 'OBT-AML5', 'OBT-SFE', 'OBT-OBH'];
        $payers = ['umum', 'umum', 'umum', 'bpjs', 'bpjs', 'asuransi'];
        $methods = ['tunai', 'tunai', 'qris', 'transfer', 'debit'];

        for ($daysAgo = 13; $daysAgo >= 0; $daysAgo--) {
            $date = today()->subDays($daysAgo);
            if ($date->isSunday()) continue;
            $count = $daysAgo === 0 ? 9 : mt_rand(3, 7);
            $queue = [];
            for ($n = 0; $n < $count; $n++) {
                $poli = ['umum', 'umum', 'umum', 'gigi', 'kia'][mt_rand(0, 4)];
                $queue[$poli] = ($queue[$poli] ?? (int) Visit::where('outlet_id', $outlet->id)->whereDate('visit_date', $date)->where('poli', $poli)->max('queue_no')) + 1;
                $at = $date->copy()->setTime(8, 0)->addMinutes($n * mt_rand(15, 35));
                // Hari ini: sebagian masih antre / sedang diperiksa supaya layar antrian terisi.
                $status = $daysAgo > 0 ? (mt_rand(1, 15) === 1 ? 'cancelled' : 'done') : ($n < 4 ? 'done' : ($n < 6 ? 'in_exam' : ($n < 7 ? 'registered' : 'triage_waiting')));
                $patient = $patients[array_rand($patients)];

                $visit = Visit::create([
                    'outlet_id' => $outlet->id, 'patient_id' => $patient->id, 'visit_date' => $date->toDateString(), 'poli' => $poli,
                    'queue_no' => $queue[$poli], 'doctor_id' => $doctors[$poli]?->id, 'payer_type' => $payers[array_rand($payers)],
                    'complaint' => self::COMPLAINTS[$poli][array_rand(self::COMPLAINTS[$poli])], 'status' => $status,
                    'cancel_reason' => $status === 'cancelled' ? 'Pasien tidak datang saat dipanggil' : null,
                    'registration_data' => ['dummy' => true, 'doctor_name' => $doctors[$poli]?->name],
                    'created_at' => $at, 'updated_at' => $at,
                ]);
                // Hari ini: pasien yang belum triase ada di Antrian Triase, yang sudah triase di Antrian Dokter.
                if ($status === 'triage_waiting') StageQueue::enqueue($visit, 'triage');
                if ($status === 'registered') {
                    $visit->update(['triage_data' => ['td' => '120/80', 'nadi' => '82', 'suhu' => '36.7', 'nurse_name' => 'Dewi Anggraini']]);
                    StageQueue::enqueue($visit, 'doctor');
                }
                if (! in_array($status, ['done', 'in_exam'], true)) continue;

                [$icd, $dx] = self::DIAGNOSES[$poli][array_rand(self::DIAGNOSES[$poli])];
                $rx = collect((array) array_rand(array_flip($drugs), mt_rand(1, 3)))->map(fn ($code) => [
                    'drug_name' => $items[$code]->name, 'dosage' => '3 x 1', 'qty' => 10, 'item_id' => $items[$code]->id,
                ])->values()->all();
                $consultation = Consultation::create([
                    'visit_id' => $visit->id, 'doctor_id' => $doctors[$poli]?->id,
                    'subjective' => $visit->complaint, 'objective' => 'Keadaan umum baik, kesadaran compos mentis.',
                    'assessment' => $dx, 'plan' => 'Terapi simptomatik, edukasi, kontrol bila keluhan menetap.',
                    'vitals' => ['td' => mt_rand(105, 150).'/'.mt_rand(65, 95), 'nadi' => (string) mt_rand(70, 100), 'suhu' => number_format(mt_rand(360, 385) / 10, 1), 'bb' => (string) mt_rand(45, 85)],
                    'diagnoses' => [['icd10' => $icd, 'name' => $dx]], 'procedures' => [], 'prescriptions' => $rx, 'orders' => [],
                    'status' => $status === 'done' ? 'final' : 'draft', 'finalized_at' => $status === 'done' ? $at->copy()->addMinutes(20) : null,
                    'created_at' => $at, 'updated_at' => $at,
                ]);
                if ($status !== 'done') continue;

                $invoice = BillingService::openForVisit($visit);
                $t = $consultTariff[$poli];
                BillingService::addItem($invoice, $t?->id, $t->name ?? 'Konsultasi', 1, (float) ($t->price ?? 50000), 'layanan', $t->code ?? null);
                foreach ($rx as $line) {
                    $item = collect($items)->firstWhere('id', $line['item_id']);
                    BillingService::addItem($invoice, null, $item->name, $line['qty'], (float) $item->price_sell, 'obat', $item->code);
                    if (StockService::balance($outlet->id, $item->id) >= $line['qty']) {
                        StockService::issue($outlet->id, $item->id, $line['qty'], 'dispense', 'consultation', $consultation->id, 'Resep '.$patient->name);
                    }
                }
                BillingService::recalc($invoice);
                $invoice->refresh();

                // Hari-hari lalu lunas; hari ini sebagian belum dibayar supaya antrian kasir terisi.
                $pay = $daysAgo > 0 ? (mt_rand(1, 10) > 1 ? 'full' : 'partial') : ($n % 2 === 0 ? 'full' : 'none');
                if ($cashier && $pay !== 'none' && $invoice->total > 0) {
                    $amount = $pay === 'full' ? (float) $invoice->total : round($invoice->total / 2, -3);
                    BillingService::addPayment($invoice, $methods[array_rand($methods)], $amount, null, $cashier->id);
                    $invoice->payments()->update(['paid_at' => $at->copy()->addMinutes(40)]);
                }
                Invoice::whereKey($invoice->id)->update(['created_at' => $at, 'updated_at' => $at]);
            }
        }
    }

    private function seedBookings(Outlet $outlet): void
    {
        $schedules = Entity::for('doctor_schedules')->newQuery()->where('outlet_id', $outlet->id)->get();
        $rows = [
            ['Hana Pertiwi', 'P', 0, 'diterima', 'Batuk lebih dari seminggu'],
            ['Gilang Ramadhan', 'L', 0, 'diterima', 'Kontrol tekanan darah'],
            ['Maya Sari', 'P', 0, 'dipesan', 'Sakit gigi berlubang (belum turun ke cabang)'],
            ['Taufik Hidayat', 'L', 1, 'diterima', 'Demam dan nyeri sendi'],
            ['Laila Fitria', 'P', 1, 'diterima', 'Kontrol kehamilan'],
            ['Reza Pahlevi', 'L', 2, 'diterima', 'Gatal-gatal di kulit'],
            ['Vina Marlina', 'P', 2, 'batal', 'Nyeri perut'],
            ['Doni Kurniawan', 'L', 3, 'diterima', 'Cabut gigi'],
        ];
        foreach ($rows as $i => [$name, $sex, $inDays, $status, $complaint]) {
            $date = today()->addDays($inDays);
            $schedule = $schedules->firstWhere('weekday', (string) $date->dayOfWeekIso) ?? $schedules->first();
            $birth = Carbon::create(mt_rand(1970, 2005), mt_rand(1, 12), mt_rand(1, 28));
            $nik = '3273'.str_pad((string) (50 + $i), 2, '0', STR_PAD_LEFT).$birth->format('dmy').str_pad((string) (900 + $i), 4, '0', STR_PAD_LEFT);
            Booking::create([
                'outlet_id' => $outlet->id, 'booking_code' => 'BK-DMY-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'patient_name' => $name, 'sex' => $sex, 'birth_date' => $birth->toDateString(), 'phone' => '0857'.mt_rand(10000000, 99999999),
                'nik' => $nik, 'identity_type' => 'NIK', 'identity_number' => $nik, 'address' => 'Bandung',
                'visit_date' => $date->toDateString(), 'visit_time' => $schedule?->start_time ?? '08:00', 'service' => $schedule?->poli ?? 'umum',
                'poli' => $schedule?->poli ?? 'umum', 'doctor_name' => $schedule?->doctor_name, 'schedule_id' => $schedule?->id,
                'complaint' => $complaint, 'status' => $status,
                'status_history' => array_values(array_filter([['status' => 'dipesan', 'at' => now()->subDay()->toIso8601String(), 'source' => 'cloud'], $status !== 'dipesan' ? ['status' => 'diterima', 'at' => now()->subDay()->addMinute()->toIso8601String(), 'source' => 'outlet'] : null])),
            ]);
        }
    }

    private function seedAttendance(Outlet $outlet): void
    {
        $staff = User::where('outlet_id', $outlet->id)->where('is_active', true)->get();
        for ($daysAgo = 6; $daysAgo >= 1; $daysAgo--) {
            $date = today()->subDays($daysAgo);
            if ($date->isSunday()) continue;
            foreach ($staff as $user) {
                if (mt_rand(1, 10) === 1) continue; // sesekali tidak masuk
                $in = $date->copy()->setTime(7, 45)->addMinutes(mt_rand(0, 40));
                Entity::for('attendance_logs')->newQuery()->create([
                    'outlet_id' => $outlet->id, 'user_id' => (string) $user->id, 'user_name' => $user->name, 'work_date' => $date->toDateString(),
                    'check_in' => $in->format('H:i'), 'check_out' => $in->copy()->addHours(8)->addMinutes(mt_rand(0, 60))->format('H:i'),
                    'method' => 'gps', 'latitude' => -6.9147, 'longitude' => 107.6098, 'is_active' => true,
                ]);
            }
        }
    }
}
