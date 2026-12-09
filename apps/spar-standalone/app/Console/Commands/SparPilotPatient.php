<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Zapmed\SparCore\Models\SparDispenseRecord;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPrescriptionJourney;

/**
 * Creates the pilot test patient (Zander Grobler) at SPAR Wapadrand, with a
 * clearly marked demo medicine and NO phone or email. He then shows up on the
 * "Contact details" screen, and the real onboarding flow is tested by capturing
 * his number there. Safe to re-run: it never duplicates and never touches
 * anyone else.
 *
 *   php artisan spar:pilot-patient
 */
class SparPilotPatient extends Command
{
    protected $signature = 'spar:pilot-patient {--bhf=1061046 : BHF code of the pharmacy}';

    protected $description = 'Create the pilot test patient (Zander Grobler) with a demo medicine, no contact details yet';

    public function handle(): int
    {
        $pharmacy = SparPharmacy::where('bhf_code', (string) $this->option('bhf'))->first();
        if (!$pharmacy) {
            $this->error('No pharmacy found for BHF ' . $this->option('bhf') . '. Nothing created.');

            return self::FAILURE;
        }

        $patient = SparPatient::firstOrNew([
            'spar_pharmacy_id' => $pharmacy->id,
            'profile_code' => 'DEMO-ZG',
            'dependent_code' => '0',
        ]);

        $isNew = !$patient->exists;
        if ($isNew) {
            $patient->fill([
                'first_name' => 'Zander',
                'last_name' => 'Grobler',
                'is_primary_member' => true,
                'is_active' => true,
                'onboarding_status' => 'awaiting_contact',
                'consent_status' => 'pending',
            ])->save();

            $journey = SparPrescriptionJourney::create([
                'spar_patient_id' => $patient->id,
                'spar_pharmacy_id' => $pharmacy->id,
                'script_number' => 'DEMO-ZG-1',
                'status' => 'active',
                'total_dispenses' => 6,
                'dispenses_completed' => 2,
                'start_date' => now()->subMonths(2),
                'next_dispense_date' => now()->addDays(10),
                'medications' => [[
                    'name' => 'DEMO AMLODIPINE 5MG TAB 30',
                    'nappi_code' => '0000000',
                    'quantity' => 1,
                    'value' => 0,
                    'schedule' => '3',
                    'repeats' => 5,
                    'repeats_left' => 3,
                ]],
            ]);

            SparDispenseRecord::create([
                'journey_id' => $journey->id,
                'spar_patient_id' => $patient->id,
                'dispense_number' => 2,
                'status' => 'collected',
                'due_date' => now()->subDays(20),
                'completed_at' => now()->subDays(20),
            ]);
        }

        $this->info($isNew ? 'Created Zander Grobler (DEMO-ZG) at ' . $pharmacy->name . '.' : 'Zander Grobler (DEMO-ZG) already exists. Nothing changed.');
        $this->line('He has no phone or email yet. Add his number on the Contact details screen.');

        return self::SUCCESS;
    }
}
