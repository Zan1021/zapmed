<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;
use Zapmed\SparCore\Livewire\MyMedsTracker;
use Zapmed\SparCore\Livewire\SparJoin;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Services\SparPatientSession;

/**
 * SPAR's own public privacy policy (also Meta's "data deletion instructions"
 * page), linked from the consent screen and the sign-up page.
 */
class SparPrivacyPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_page_is_public_and_covers_deletion(): void
    {
        $this->get('/privacy')
            ->assertOk()
            ->assertSee('Privacy policy')
            ->assertSee('POPIA')
            ->assertSee('id="delete"', false)
            ->assertSee('Deleting your information')
            ->assertSee('privacy@zapmed.co.za')
            ->assertSee('never your medication')
            ->assertDontSee('PayFast')      // nothing copied from the ZapMed telehealth policy
            ->assertDontSee('doctor');
    }

    public function test_contact_email_comes_from_settings(): void
    {
        config(['spar.privacy.contact_email' => 'popia@spar.example']);

        $this->get('/privacy')->assertSee('popia@spar.example')->assertDontSee('privacy@zapmed.co.za');
    }

    public function test_consent_screen_and_sign_up_page_link_to_it(): void
    {
        config(['spar.link.require_otp_reverify' => false]);
        $group = SparPharmacyGroup::create(['name' => 'G']);
        $store = SparPharmacy::create(['group_id' => $group->id, 'name' => 'W', 'spar_store_id' => 'A', 'is_active' => true]);
        $p = SparPatient::create([
            'spar_pharmacy_id' => $store->id, 'profile_code' => '880001', 'dependent_code' => '00',
            'first_name' => 'A', 'last_name' => 'B', 'cellphone' => '0821234567',
            'is_primary_member' => true, 'is_active' => true, 'consent_status' => 'pending',
        ]);
        app(SparPatientSession::class)->establish($p);

        Livewire::test(MyMedsTracker::class)->assertSet('step', 'consent')->assertSee(route('spar.privacy'), false);
        Livewire::test(SparJoin::class, ['pharmacy' => $store])->assertSee(route('spar.privacy'), false);
    }
}
