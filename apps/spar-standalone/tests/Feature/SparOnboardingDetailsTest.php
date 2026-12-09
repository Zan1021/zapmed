<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use Zapmed\SparCore\Livewire\MyMedsTracker;
use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Services\SparOnboardingPath;
use Zapmed\SparCore\Services\SparOutreachStatus;
use Zapmed\SparCore\Services\SparPatientSession;

/**
 * Onboarding follow-up, patient side: the two paths (complete / needs_details),
 * the details step after consent, and the status each step leaves behind.
 * Fake patients only.
 */
class SparOnboardingDetailsTest extends TestCase
{
    use RefreshDatabase;

    private SparPharmacy $store;

    protected function setUp(): void
    {
        parent::setUp();
        config(['spar.link.require_otp_reverify' => false]);
        $group = SparPharmacyGroup::create(['name' => 'G']);
        $this->store = SparPharmacy::create(['group_id' => $group->id, 'name' => 'Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);
    }

    private function member(array $overrides = []): SparPatient
    {
        return SparPatient::create($overrides + [
            'spar_pharmacy_id' => $this->store->id,
            'profile_code' => (string) random_int(100000, 999999), 'dependent_code' => '00',
            'first_name' => 'Anna', 'last_name' => 'Testerson', 'cellphone' => '0821234567',
            'is_primary_member' => true, 'is_active' => true,
            'onboarding_status' => 'pending_consent', 'consent_status' => 'pending',
        ]);
    }

    public function test_path_is_complete_when_required_fields_present(): void
    {
        $path = app(SparOnboardingPath::class);
        $p = $this->member();

        $this->assertSame('complete', $path->for($p));
        $this->assertSame([], $path->missing($p));
        $this->assertSame(['email'], $path->formFields($p), 'optional email is offered even on a complete member');
        $this->assertFalse($path->needsDetailsStep($p), 'complete members skip the details step');
    }

    public function test_path_is_needs_details_when_name_missing(): void
    {
        $path = app(SparOnboardingPath::class);
        $p = $this->member(['first_name' => null, 'last_name' => '']);

        $this->assertSame('needs_details', $path->for($p));
        $this->assertSame(['first_name', 'last_name'], $path->missing($p));
        $this->assertSame(['first_name', 'last_name', 'email'], $path->formFields($p));
        $this->assertTrue($path->needsDetailsStep($p));
    }

    public function test_no_number_alone_does_not_create_an_empty_form(): void
    {
        $p = $this->member(['cellphone' => null, 'email' => 'a@b.test']);

        $this->assertSame('needs_details', app(SparOnboardingPath::class)->for($p));
        $this->assertFalse(app(SparOnboardingPath::class)->needsDetailsStep($p), 'nothing the form can ask');
    }

    public function test_complete_member_goes_consent_then_dashboard(): void
    {
        $p = $this->member();
        app(SparPatientSession::class)->establish($p);

        Livewire::test(MyMedsTracker::class)
            ->assertSet('step', 'consent')
            ->assertDontSee('Confirm your details')
            ->set('consentAccepted', true)
            ->call('grantConsent')
            ->assertSet('step', 'dashboard');

        $this->assertSame('completed', $p->fresh()->outreach_status);
    }

    public function test_incomplete_member_goes_consent_then_details_then_dashboard(): void
    {
        $p = $this->member(['first_name' => null, 'last_name' => null]);
        app(SparPatientSession::class)->establish($p);

        Livewire::test(MyMedsTracker::class)
            ->assertSet('step', 'consent')
            ->assertSee('We are setting up your medication tracker')
            ->set('consentAccepted', true)
            ->call('grantConsent')
            ->assertSet('step', 'details')
            ->assertSee('First name')
            ->assertSee('Surname')
            ->set('detailFirstName', 'Bella')
            ->set('detailLastName', 'Lastname')
            ->set('detailEmail', 'bella@example.test')
            ->call('saveDetails')
            ->assertHasNoErrors()
            ->assertSet('step', 'dashboard');

        $p = $p->fresh();
        $this->assertSame('Bella', $p->first_name);
        $this->assertSame('Lastname', $p->last_name);
        $this->assertSame('bella@example.test', $p->email);
        $this->assertNotNull($p->details_completed_at);
        $this->assertSame('completed', $p->outreach_status);
        $this->assertSame('0821234567', $p->cellphone, 'the number is never changed by the form');
    }

    public function test_required_fields_must_be_filled_and_email_stays_optional(): void
    {
        $p = $this->member(['first_name' => null, 'last_name' => null]);
        app(SparPatientSession::class)->establish($p);

        Livewire::test(MyMedsTracker::class)
            ->set('consentAccepted', true)->call('grantConsent')
            ->set('detailFirstName', '')
            ->set('detailLastName', 'Only')
            ->call('saveDetails')
            ->assertHasErrors(['detailFirstName'])
            ->assertSet('step', 'details')
            ->set('detailFirstName', 'Name')
            ->set('detailEmail', 'not-an-email')
            ->call('saveDetails')
            ->assertHasErrors(['detailEmail'])
            ->set('detailEmail', '')
            ->call('saveDetails')
            ->assertHasNoErrors()
            ->assertSet('step', 'dashboard');

        $this->assertNull($p->fresh()->email);
    }

    public function test_details_cannot_be_saved_before_consent(): void
    {
        $p = $this->member(['first_name' => null, 'last_name' => null]);
        app(SparPatientSession::class)->establish($p);

        Livewire::test(MyMedsTracker::class)
            ->set('detailFirstName', 'Sneaky')
            ->set('detailLastName', 'Person')
            ->call('saveDetails')
            ->assertForbidden();

        $this->assertNull($p->fresh()->first_name);
    }

    public function test_declining_consent_stores_no_details(): void
    {
        $p = $this->member(['first_name' => null, 'last_name' => null]);
        app(SparPatientSession::class)->establish($p);

        Livewire::test(MyMedsTracker::class)
            ->set('detailFirstName', 'Nope')
            ->call('declineConsent');

        $p = $p->fresh();
        $this->assertNull($p->first_name);
        $this->assertSame('declined', $p->outreach_status);
    }

    public function test_first_open_is_recorded_once(): void
    {
        $p = $this->member();
        app(SparPatientSession::class)->establish($p);

        Livewire::test(MyMedsTracker::class);
        Livewire::test(MyMedsTracker::class);

        $this->assertNotNull($p->fresh()->outreach_opened_at);
        $this->assertSame(1, SparOutreachEvent::where('spar_patient_id', $p->id)->where('event', 'opened')->count());
    }

    public function test_status_derivation(): void
    {
        $status = app(SparOutreachStatus::class);

        $this->assertSame('no_number', $status->derive($this->member(['cellphone' => null])));
        $this->assertSame('not_contacted', $status->derive($this->member()));
        $this->assertSame('invited', $status->derive($this->member(['outreach_attempts' => 1])));
        $this->assertSame('opened', $status->derive($this->member(['outreach_attempts' => 1, 'outreach_opened_at' => now()])));
        $this->assertSame('do_not_contact', $status->derive($this->member(['do_not_contact' => true, 'outreach_attempts' => 1])));
        $this->assertSame('declined', $status->derive($this->member(['consent_status' => 'opted_out'])));
        $this->assertSame('completed', $status->derive($this->member(['consent_status' => 'opted_in'])));
        $this->assertSame('consented', $status->derive($this->member(['consent_status' => 'opted_in', 'first_name' => null])));
    }
}
