<?php

namespace Tests\Feature;

use App\Models\PharmacyUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\FakeSmsChannel;
use Tests\TestCase;
use Zapmed\SparCore\Livewire\SparFollowUp;
use Zapmed\SparCore\Models\SparClaimRequest;
use Zapmed\SparCore\Models\SparDispenseRecord;
use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Models\SparPrescriptionJourney;
use Zapmed\SparCore\Services\SparCounterQr;

/**
 * The onboarding follow-up list: scope, tabs, search, capture, one-by-one and
 * bulk sending (admins only), counter QR, flyer requests, CSV and the flyer
 * page. Fake patients only.
 */
class SparFollowUpTest extends TestCase
{
    use RefreshDatabase;

    private SparPharmacyGroup $group;
    private SparPharmacy $store;
    private SparPharmacy $other;

    protected function setUp(): void
    {
        parent::setUp();
        FakeSmsChannel::$sent = [];
        FakeSmsChannel::$succeed = true;
        config(['spar.channel_factories.sms' => FakeSmsChannel::class]);
        config(['spar.whatsapp.enabled' => false]);

        $this->group = SparPharmacyGroup::create(['name' => 'G']);
        $this->store = SparPharmacy::create(['group_id' => $this->group->id, 'name' => 'Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);
        $this->other = SparPharmacy::create(['group_id' => $this->group->id, 'name' => 'Elsewhere', 'spar_store_id' => 'B', 'is_active' => true]);
    }

    private function user(string $role, ?SparPharmacy $store = null): PharmacyUser
    {
        return PharmacyUser::create([
            'name' => $role, 'email' => $role . uniqid() . '@t.test', 'password' => Hash::make('x'),
            'role' => $role, 'spar_pharmacy_id' => $store?->id, 'group_id' => $role === 'group_admin' ? $this->group->id : null, 'is_active' => true,
        ]);
    }

    private function member(SparPharmacy $store, string $profile, ?string $first, ?string $phone, array $meds = ['AMLOC 5MG TAB 30'], array $extra = []): SparPatient
    {
        $p = SparPatient::create($extra + [
            'spar_pharmacy_id' => $store->id,
            'profile_code' => $profile, 'dependent_code' => '00',
            'first_name' => $first, 'last_name' => $first ? 'Testerson' : null,
            'cellphone' => $phone, 'is_primary_member' => true, 'is_active' => true,
            'onboarding_status' => $phone ? 'pending_consent' : 'awaiting_contact', 'consent_status' => 'pending',
        ]);

        $journey = SparPrescriptionJourney::create([
            'spar_patient_id' => $p->id, 'spar_pharmacy_id' => $store->id,
            'script_number' => $profile . '-1', 'status' => 'active', 'total_dispenses' => 3,
            'dispenses_completed' => 1, 'start_date' => now()->subMonth(),
            'medications' => array_map(fn ($n) => ['name' => $n], $meds),
        ]);
        SparDispenseRecord::create([
            'journey_id' => $journey->id, 'spar_patient_id' => $p->id, 'dispense_number' => 1,
            'status' => 'collected', 'due_date' => now()->subMonth(), 'completed_at' => now()->subDays(20),
        ]);

        return $p;
    }

    private function people(): array
    {
        return [
            'noNumber' => $this->member($this->store, '100001', 'Anna', null, ['ALLOPURINOL 300MG']),
            'unlisted' => $this->member($this->store, '100002', null, null, ['SIMVASTATIN 20MG']),
            'ready' => $this->member($this->store, '100003', 'Bella', '0821234567', ['LIPITOR 20MG']),
            'ready2' => $this->member($this->store, '100004', 'Cara', '0829876543', ['EXFORGE 10MG']),
            'elsewhere' => $this->member($this->other, '200001', 'Dora', '0835550000', ['OTHER STORE MED']),
        ];
    }

    private function rows($component): array
    {
        return collect($component->viewData('patients')->items())->pluck('profile_code')->all();
    }

    // ---- scope, tabs, counts ------------------------------------------------

    public function test_store_staff_sees_only_their_store_and_the_tabs_add_up(): void
    {
        $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $c = Livewire::test(SparFollowUp::class);

        $counts = $c->viewData('counts');
        $this->assertSame(2, $counts['no_number']);
        $this->assertSame(2, $counts['not_contacted']);
        $this->assertSame(0, $counts['done']);
        $c->assertSet('tab', 'not_contacted');
        $this->assertEqualsCanonicalizing(['100003', '100004'], $this->rows($c));

        $c->call('setTab', 'no_number');
        $this->assertEqualsCanonicalizing(['100001', '100002'], $this->rows($c));
    }

    public function test_members_without_a_running_script_are_hidden_until_toggled(): void
    {
        $p = $this->member($this->store, '100005', 'Eve', '0821110000');
        SparPrescriptionJourney::where('spar_patient_id', $p->id)->update(['status' => 'completed']);
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $c = Livewire::test(SparFollowUp::class);
        $this->assertSame(0, $c->viewData('counts')['not_contacted']);

        $c->set('onlyRunning', false);
        $this->assertSame(1, $c->viewData('counts')['not_contacted']);
    }

    public function test_dependants_are_never_listed(): void
    {
        $this->member($this->store, '100006', 'Kid', '0821110001', ['MED'], ['is_primary_member' => false, 'dependent_code' => '01']);
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $this->assertSame(0, Livewire::test(SparFollowUp::class)->viewData('counts')['not_contacted']);
    }

    public function test_group_admin_can_narrow_to_one_store_but_not_to_a_foreign_one(): void
    {
        $this->people();
        $otherGroup = SparPharmacyGroup::create(['name' => 'Foreign']);
        $foreign = SparPharmacy::create(['group_id' => $otherGroup->id, 'name' => 'Foreign', 'spar_store_id' => 'F', 'is_active' => true]);
        $this->member($foreign, '300001', 'Zed', '0840000000');
        $this->actingAs($this->user('group_admin'));

        $c = Livewire::test(SparFollowUp::class)->set('storeId', $this->other->id);
        $this->assertSame(['200001'], $this->rows($c));

        $c->set('storeId', $foreign->id);
        $this->assertNotContains('300001', $this->rows($c), 'a store outside the group is ignored');
        $this->assertEqualsCanonicalizing(['100003', '100004', '200001'], $this->rows($c), 'falls back to the whole group');
    }

    // ---- search ---------------------------------------------------------------

    public function test_open_search_finds_by_name_code_number_and_medicine_across_tabs(): void
    {
        $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));
        $c = Livewire::test(SparFollowUp::class);

        $this->assertSame(['100001'], $this->rows($c->set('search', 'anna')));            // first name, any case
        $this->assertSame(['100001'], $this->rows($c->set('search', 'ALLOPURINOL')));     // medicine
        $this->assertSame(['100003'], $this->rows($c->set('search', '100003')));          // profile code
        $this->assertSame(['100003'], $this->rows($c->set('search', '082 123 4567')));    // phone, spaced
        $this->assertSame(['100003'], $this->rows($c->set('search', '+27821234567')));    // phone, international
        $this->assertEqualsCanonicalizing(['100001', '100003', '100004'], $this->rows($c->set('search', 'Testerson')), 'surname, across every tab but not the other store');
        $this->assertSame([], $this->rows($c->set('search', 'OTHER STORE MED')), 'other store stays hidden');
        $this->assertSame(['100001'], $this->rows($c->set('search', 'Anna Testerson')), 'full name');
        $this->assertSame(['100001'], $this->rows($c->set('search', 'testerson  ANNA')), 'any order, extra spaces');
        $this->assertSame([], $this->rows($c->set('search', 'Anna Smith')), 'every word must match');
    }

    // ---- capture --------------------------------------------------------------

    public function test_capture_saves_a_normalised_number_and_moves_the_member_on(): void
    {
        $m = $this->people()['noNumber'];
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        Livewire::test(SparFollowUp::class)
            ->call('edit', $m->id)
            ->assertSet('firstName', 'Anna')
            ->set('cellphone', '+27 83 111 2222')->set('email', 'anna@example.test')
            ->call('save')
            ->assertHasNoErrors();

        $m = $m->fresh();
        $this->assertSame('0831112222', $m->cellphone);
        $this->assertSame('anna@example.test', $m->email);
        $this->assertSame('not_contacted', $m->outreach_status);
        $this->assertSame('pending', $m->consent_status, 'staff capture never records consent');
    }

    public function test_capture_rejects_a_bad_number_and_other_stores_members(): void
    {
        $seed = $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        Livewire::test(SparFollowUp::class)->call('edit', $seed['noNumber']->id)
            ->set('cellphone', '12345')->call('save')->assertHasErrors(['cellphone']);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(SparFollowUp::class)->call('edit', $seed['elsewhere']->id);
    }

    // ---- one by one -------------------------------------------------------------

    public function test_staff_can_send_one_invite_and_sees_why_when_they_cannot(): void
    {
        $seed = $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));
        $c = Livewire::test(SparFollowUp::class);

        $c->call('sendOne', $seed['ready']->id)->assertSet('flashKind', 'ok');
        $this->assertSame('invited', $seed['ready']->fresh()->outreach_status);
        $this->assertCount(1, FakeSmsChannel::$sent);

        $c->call('sendOne', $seed['ready']->id)->assertSet('flashKind', 'warn')->assertSee('Messaged too recently');
        $c->call('sendOne', $seed['noNumber']->id)->assertSet('flashKind', 'warn')->assertSee('No cell number');
        $this->assertCount(1, FakeSmsChannel::$sent);
    }

    public function test_do_not_contact_stops_all_sending(): void
    {
        $seed = $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));
        $c = Livewire::test(SparFollowUp::class);

        $c->call('toggleDoNotContact', $seed['ready']->id);
        $this->assertSame('do_not_contact', $seed['ready']->fresh()->outreach_status);

        $c->call('sendOne', $seed['ready']->id);
        $this->assertCount(0, FakeSmsChannel::$sent);

        $c->call('toggleDoNotContact', $seed['ready']->id);
        $this->assertSame('not_contacted', $seed['ready']->fresh()->outreach_status);
    }

    public function test_notes_are_saved(): void
    {
        $m = $this->people()['ready'];
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        Livewire::test(SparFollowUp::class)->call('openNote', $m->id)
            ->set('noteText', 'Asked on Friday')->call('saveNote');

        $this->assertSame('Asked on Friday', $m->fresh()->outreach_note);
    }

    // ---- bulk (admins only) -------------------------------------------------------

    public function test_store_staff_cannot_bulk_send(): void
    {
        $seed = $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        Livewire::test(SparFollowUp::class)
            ->set('selected', [$seed['ready']->id])
            ->call('openBulk')
            ->assertForbidden();

        $this->assertCount(0, FakeSmsChannel::$sent);
    }

    public function test_admin_previews_then_sends_a_ticked_group(): void
    {
        $seed = $this->people();
        $dnc = $this->member($this->store, '100007', 'Stop', '0821110002', ['MED'], ['do_not_contact' => true]);
        $this->actingAs($this->user('super_admin'));

        $c = Livewire::test(SparFollowUp::class)
            ->set('selected', [$seed['ready']->id, $seed['ready2']->id, $dnc->id, $seed['noNumber']->id])
            ->call('openBulk')
            ->assertSet('bulkOpen', true);

        $preview = $c->get('bulkPreview');
        $this->assertSame(2, $preview['eligible']);
        $this->assertEquals(['do_not_contact' => 1, 'no_number' => 1], $preview['skipped']);
        $this->assertCount(0, FakeSmsChannel::$sent, 'preview sends nothing');

        $c->call('confirmBulk');

        $this->assertCount(2, FakeSmsChannel::$sent);
        $this->assertSame('invited', $seed['ready']->fresh()->outreach_status);
        $this->assertSame('invited', $seed['ready2']->fresh()->outreach_status);
        $this->assertSame(0, $dnc->fresh()->outreach_attempts);
    }

    public function test_bulk_is_capped_per_run(): void
    {
        config(['spar.onboarding.bulk_cap' => 3]);
        for ($i = 0; $i < 7; $i++) {
            $this->member($this->store, '4000' . $i, 'Bulk' . $i, '08210000' . str_pad((string) $i, 2, '0', STR_PAD_LEFT));
        }
        $this->actingAs($this->user('super_admin'));

        $c = Livewire::test(SparFollowUp::class)->set('selectAllInTab', true)->call('openBulk');
        $this->assertSame(7, $c->get('bulkPreview')['eligible']);
        $this->assertSame(3, $c->get('bulkPreview')['will_send']);

        $c->call('confirmBulk');
        $this->assertCount(3, FakeSmsChannel::$sent, 'never more than the cap in one run');
    }

    public function test_bulk_ignores_ids_the_admin_cannot_see(): void
    {
        $otherGroup = SparPharmacyGroup::create(['name' => 'Foreign']);
        $foreign = SparPharmacy::create(['group_id' => $otherGroup->id, 'name' => 'Foreign', 'spar_store_id' => 'F', 'is_active' => true]);
        $stranger = $this->member($foreign, '300001', 'Zed', '0840000000');
        $mine = $this->member($this->store, '100003', 'Bella', '0821234567');
        $this->actingAs($this->user('group_admin'));

        Livewire::test(SparFollowUp::class)
            ->set('selected', [$stranger->id, $mine->id])
            ->call('openBulk')->call('confirmBulk');

        $this->assertCount(1, FakeSmsChannel::$sent);
        $this->assertSame(0, $stranger->fresh()->outreach_attempts);
    }

    // ---- counter QR -----------------------------------------------------------------

    public function test_show_qr_issues_a_signed_single_use_link_and_logs_it(): void
    {
        $m = $this->people()['noNumber'];
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $c = Livewire::test(SparFollowUp::class)->call('showQr', $m->id);

        $this->assertStringContainsString('<svg', $c->get('qrSvg'));
        $this->assertStringContainsString('/claim/' . $m->id, $c->get('qrUrl'));
        $this->assertStringContainsString('signature=', $c->get('qrUrl'));
        $this->assertNotNull(SparOutreachEvent::where('spar_patient_id', $m->id)->where('event', 'qr_shown')->first());

        $c->call('closeQr')->assertSet('qrUrl', '');
    }

    public function test_cannot_show_a_qr_for_another_stores_member(): void
    {
        $seed = $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(SparFollowUp::class)->call('showQr', $seed['elsewhere']->id);
    }

    // ---- flyer requests ----------------------------------------------------------------

    private function claim(SparPharmacy $store, string $first = 'Walk', string $phone = '0831112222'): SparClaimRequest
    {
        return SparClaimRequest::create([
            'spar_pharmacy_id' => $store->id, 'first_name' => $first, 'last_name' => 'In',
            'cellphone' => $phone, 'email' => 'walk@example.test', 'consent_given_at' => now(),
        ]);
    }

    public function test_requests_tab_lists_this_stores_requests_only(): void
    {
        $this->people();
        $mine = $this->claim($this->store);
        $this->claim($this->other, 'Other');
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $c = Livewire::test(SparFollowUp::class)->call('setTab', 'requests');

        $this->assertSame(1, $c->viewData('counts')['requests']);
        $this->assertSame([$mine->id], collect($c->viewData('claims')->items())->pluck('id')->all());
    }

    public function test_matching_a_request_saves_the_number_on_the_member(): void
    {
        $seed = $this->people();
        $claim = $this->claim($this->store);
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        Livewire::test(SparFollowUp::class)
            ->call('startMatch', $claim->id)
            ->call('matchTo', $seed['noNumber']->id);

        $m = $seed['noNumber']->fresh();
        $this->assertSame('0831112222', $m->cellphone);
        $this->assertSame('walk@example.test', $m->email);
        $this->assertSame('not_contacted', $m->outreach_status);
        $this->assertSame('matched', $claim->fresh()->status);
        $this->assertSame($m->id, $claim->fresh()->matched_patient_id);
    }

    public function test_matching_keeps_a_different_number_the_member_already_has(): void
    {
        $seed = $this->people();
        $claim = $this->claim($this->store, 'Walk', '0831112222');
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        Livewire::test(SparFollowUp::class)->call('startMatch', $claim->id)->call('matchTo', $seed['ready']->id);

        $this->assertSame('0821234567', $seed['ready']->fresh()->cellphone, 'never overwritten silently');
    }

    public function test_dismissing_and_foreign_requests(): void
    {
        $this->people();
        $mine = $this->claim($this->store);
        $foreign = $this->claim($this->other, 'Other');
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        Livewire::test(SparFollowUp::class)->call('rejectClaim', $mine->id);
        $this->assertSame('rejected', $mine->fresh()->status);

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(SparFollowUp::class)->call('rejectClaim', $foreign->id);
    }

    // ---- CSV + flyer page -----------------------------------------------------------------

    public function test_csv_has_no_names_or_numbers(): void
    {
        $this->people();
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $response = Livewire::test(SparFollowUp::class)->call('exportCsv')->effects['download'] ?? null;
        $this->assertNotNull($response, 'a download was returned');

        $csv = base64_decode($response['content']);
        $this->assertStringContainsString('Profile code', $csv);
        $this->assertStringContainsString('100003', $csv);
        $this->assertStringNotContainsString('Bella', $csv);
        $this->assertStringNotContainsString('Testerson', $csv);
        $this->assertStringNotContainsString('0821234567', $csv);
    }

    public function test_flyer_page_prints_for_own_store_only(): void
    {
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $this->get(route('spar.flyer', ['pharmacy' => $this->store->id]))
            ->assertOk()->assertSee('Scan with your phone camera')->assertSee('Wapadrand')->assertSee('<svg', false);

        $this->get(route('spar.flyer', ['pharmacy' => $this->other->id]))->assertForbidden();
    }

    public function test_flyer_qr_points_at_the_signed_join_page(): void
    {
        $url = app(SparCounterQr::class)->flyerUrl($this->store->id);

        $this->assertStringContainsString('/join/' . $this->store->id, $url);
        $this->get($url)->assertOk();
    }

    public function test_follow_up_page_needs_a_login(): void
    {
        $this->get(route('spar.followup'))->assertRedirect();
    }

    public function test_row_ticks_reach_the_server_straight_away_so_the_send_button_switches_on(): void
    {
        $this->people();
        $this->actingAs($this->user('super_admin'));

        // Without .live the tick stays in the browser and "Preview and send" stays greyed out.
        Livewire::test(SparFollowUp::class)->assertSeeHtml('wire:model.live="selected"');
    }

    public function test_flyer_does_not_repeat_the_brand_when_the_store_name_already_has_it(): void
    {
        $this->store->update(['name' => 'SPAR Pharmacy - Wapadrand']);
        $this->actingAs($this->user('pharmacy_staff', $this->store));

        $html = $this->get(route('spar.flyer', ['pharmacy' => $this->store->id]))->getContent();
        $this->assertSame(1, substr_count($html, 'SPAR Pharmacy - Wapadrand</div>'));
        $this->assertStringNotContainsString('SPAR Pharmacy · SPAR Pharmacy', $html);
    }

    public function test_pages_render_for_staff_and_admin_with_the_menu_link(): void
    {
        $this->people();

        $this->actingAs($this->user('pharmacy_staff', $this->store))
            ->get(route('spar.followup'))
            ->assertOk()->assertSee('Onboarding follow-up')->assertSee('Print counter flyer');

        $this->actingAs($this->user('super_admin'))
            ->get(route('admin.spar.followup'))
            ->assertOk()->assertSee('Onboarding follow-up')->assertSee('All stores');
    }
}
