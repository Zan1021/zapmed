<?php

namespace Tests\Feature;

use App\Models\PharmacyUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;
use Zapmed\SparCore\Livewire\PharmacistCapture;
use Zapmed\SparCore\Models\SparDispenseRecord;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Models\SparPrescriptionJourney;

/**
 * "Needs contact details" screen (PharmacistCapture): who we cannot message
 * yet, split into "have a name, need a number" and "not on the member list",
 * with their medicine and last collection, plus a CSV that holds no personal
 * details. Fake patients only.
 */
class SparNeedsContactTest extends TestCase
{
    use RefreshDatabase;

    private SparPharmacy $store;
    private SparPharmacy $other;

    protected function setUp(): void
    {
        parent::setUp();

        $group = SparPharmacyGroup::create(['name' => 'G']);
        $this->store = SparPharmacy::create(['group_id' => $group->id, 'name' => 'Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);
        $this->other = SparPharmacy::create(['group_id' => $group->id, 'name' => 'Elsewhere', 'spar_store_id' => 'B', 'is_active' => true]);
    }

    private function patient(SparPharmacy $pharmacy, string $profile, ?string $first, ?string $phone, array $meds, string $journeyStatus = 'active', bool $primary = true): SparPatient
    {
        $p = SparPatient::create([
            'spar_pharmacy_id' => $pharmacy->id,
            'profile_code' => $profile, 'dependent_code' => $primary ? '00' : '01',
            'first_name' => $first, 'last_name' => $first ? 'Testerson' : null,
            'cellphone' => $phone,
            'is_primary_member' => $primary, 'is_active' => true,
            'onboarding_status' => $phone ? 'pending_consent' : 'awaiting_contact',
            'consent_status' => 'pending',
        ]);

        $journey = SparPrescriptionJourney::create([
            'spar_patient_id' => $p->id, 'spar_pharmacy_id' => $pharmacy->id,
            'script_number' => $profile . '-1', 'status' => $journeyStatus, 'total_dispenses' => 3,
            'dispenses_completed' => 1, 'start_date' => now()->subMonth(),
            'medications' => array_map(fn ($n) => ['name' => $n], $meds),
        ]);

        SparDispenseRecord::create([
            'journey_id' => $journey->id, 'spar_patient_id' => $p->id, 'dispense_number' => 1,
            'status' => 'collected', 'due_date' => now()->subMonth(), 'completed_at' => now()->subDays(20),
        ]);

        return $p;
    }

    private function staff(SparPharmacy $pharmacy): PharmacyUser
    {
        return PharmacyUser::create([
            'name' => 'Nurse Joy', 'email' => 'joy' . uniqid() . '@t.test', 'password' => Hash::make('x'),
            'role' => 'pharmacy_staff', 'spar_pharmacy_id' => $pharmacy->id, 'is_active' => true,
        ]);
    }

    private function makePatients(): void
    {
        $this->patient($this->store, '100001', 'Anna', null, ['AMLOC 5MG TAB 30']);            // named, no number
        $this->patient($this->store, '100002', null, null, ['ALLOPURINOL 300MG']);             // not on member list
        $this->patient($this->store, '100003', 'Bella', '0821234567', ['LIPITOR 20MG']);       // has number: not listed
        $this->patient($this->other, '200001', null, null, ['OTHER STORE MED']);               // another store: hidden
    }

    public function test_lists_only_this_stores_patients_without_contact_details(): void
    {
        $this->makePatients();
        $this->actingAs($this->staff($this->store));

        $rows = Livewire::test(PharmacistCapture::class)->viewData('patients');

        $this->assertEqualsCanonicalizing(['100001', '100002'], collect($rows->items())->pluck('profile_code')->all());
    }

    public function test_tabs_split_named_from_not_on_member_list_and_show_counts(): void
    {
        $this->makePatients();
        $this->actingAs($this->staff($this->store));

        $c = Livewire::test(PharmacistCapture::class);
        $this->assertSame(['all' => 2, 'named' => 1, 'unlisted' => 1], $c->viewData('counts'));

        $named = $c->call('setTab', 'named')->viewData('patients');
        $this->assertSame(['100001'], collect($named->items())->pluck('profile_code')->all());

        $unlisted = $c->call('setTab', 'unlisted')->viewData('patients');
        $this->assertSame(['100002'], collect($unlisted->items())->pluck('profile_code')->all());

        // A made-up tab value falls back to everyone.
        $c->call('setTab', 'nonsense')->assertSet('tab', 'all');
    }

    public function test_screen_shows_medicine_and_last_collection(): void
    {
        $this->makePatients();
        $this->actingAs($this->staff($this->store));

        Livewire::test(PharmacistCapture::class)
            ->assertSee('AMLOC 5MG TAB 30')
            ->assertSee('ALLOPURINOL 300MG')
            ->assertSee('Not on member list')
            ->assertSee(now()->subDays(20)->format('j M Y'))
            ->assertDontSee('OTHER STORE MED')
            ->assertDontSee('LIPITOR 20MG');
    }

    public function test_running_scripts_come_before_finished_ones_and_long_lists_are_trimmed(): void
    {
        $p = $this->patient($this->store, '100010', 'Cara', null, ['OLD FINISHED MED'], 'expired');
        SparPrescriptionJourney::create([
            'spar_patient_id' => $p->id, 'spar_pharmacy_id' => $this->store->id,
            'script_number' => '100010-2', 'status' => 'active', 'total_dispenses' => 3, 'dispenses_completed' => 1,
            'start_date' => now(), 'medications' => [['name' => 'ONE'], ['name' => 'TWO'], ['name' => 'THREE']],
        ]);
        $this->actingAs($this->staff($this->store));

        $component = Livewire::test(PharmacistCapture::class);
        $names = $component->instance()->medicineNames($p->fresh('journeys'));

        $this->assertSame(['ONE', 'TWO', 'THREE'], $names);
        $component->assertSee('ONE, TWO')->assertSee('+1 more')->assertDontSee('OLD FINISHED MED');
    }

    public function test_csv_has_codes_and_medicine_but_no_names_or_numbers(): void
    {
        $this->makePatients();
        // Imported text starting with "=" must not run as a spreadsheet formula.
        $this->patient($this->store, '100004', null, null, ['=HYPERLINK("http://x")']);
        $this->actingAs($this->staff($this->store));

        $c = Livewire::test(PharmacistCapture::class)->call('exportCsv');
        $c->assertFileDownloaded();
        $csv = base64_decode($c->effects['download']['content']);

        $this->assertStringContainsString('"Profile code","Dependant code","On member list",Medicine,"Last collected"', $csv);
        $this->assertStringContainsString('100001', $csv);
        $this->assertStringContainsString('AMLOC 5MG TAB 30', $csv);
        $this->assertStringContainsString(now()->subDays(20)->format('Y-m-d'), $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Anna', $csv);
        $this->assertStringNotContainsString('Testerson', $csv);
        $this->assertStringNotContainsString('0821234567', $csv);
        $this->assertStringNotContainsString('200001', $csv);   // other store
        $this->assertStringNotContainsString('100003', $csv);   // has a number
    }

    public function test_capturing_a_number_takes_the_patient_off_the_list(): void
    {
        $p = $this->patient($this->store, '100001', 'Anna', null, ['AMLOC 5MG TAB 30']);
        $this->actingAs($this->staff($this->store));

        Livewire::test(PharmacistCapture::class)
            ->call('edit', $p->id)
            ->set('cellphone', '0821234567')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNotSame('awaiting_contact', $p->fresh()->onboarding_status);
        $this->assertSame(0, Livewire::test(PharmacistCapture::class)->viewData('counts')['all']);
    }

    public function test_menu_link_with_count_shows_for_store_staff(): void
    {
        $this->makePatients();
        $this->actingAs($this->staff($this->store));

        $this->get(route('spar.dashboard'))
            ->assertOk()
            ->assertSee(route('spar.followup'), false)
            ->assertSee('Onboarding follow-up');
    }

    public function test_dependants_are_never_listed_captured_or_invited(): void
    {
        $this->patient($this->store, '400001', 'Anna', null, ['AMLOC 5MG TAB 30']);                          // main member
        $kid = $this->patient($this->store, '400001', 'Little', null, ['KIDS MED'], 'active', false);          // her dependant
        $this->patient($this->store, '400001', null, null, ['OTHER KIDS MED'], 'active', false);               // second dependant, no name
        $this->actingAs($this->staff($this->store));

        $c = Livewire::test(PharmacistCapture::class);

        // Only the main member is on the list and in the counts.
        $this->assertSame(['all' => 1, 'named' => 1, 'unlisted' => 0], $c->viewData('counts'));
        $this->assertSame(['400001'], collect($c->viewData('patients')->items())->pluck('profile_code')->all());
        $c->assertDontSee('KIDS MED')->assertSee('+2 dependants');

        // Even a crafted request for the dependant is refused, and nothing is sent.
        Http::fake();
        try {
            $c->call('edit', $kid->id);
            $this->fail('A dependant must not be capturable.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertTrue(true);
        }
        Http::assertNothingSent();
    }

    public function test_csv_leaves_dependants_out(): void
    {
        $this->patient($this->store, '400002', 'Bea', null, ['MAIN MED']);
        $this->patient($this->store, '400002', 'Child', null, ['DEPENDANT MED'], 'active', false);
        $this->actingAs($this->staff($this->store));

        $c = Livewire::test(PharmacistCapture::class)->call('exportCsv');
        $csv = base64_decode($c->effects['download']['content']);

        $this->assertStringContainsString('MAIN MED', $csv);
        $this->assertStringNotContainsString('DEPENDANT MED', $csv);
    }
}