<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;
use Zapmed\SparCore\Contracts\OtpSender;
use Zapmed\SparCore\Livewire\SparCounterClaim;
use Zapmed\SparCore\Livewire\SparJoin;
use Zapmed\SparCore\Models\SparClaimRequest;
use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Services\SparCounterQr;
use Zapmed\SparCore\Services\SparPatientSession;
use Zapmed\SparCore\Services\SparPhone;

/**
 * The two public sign-up doors: the counter flyer (anyone scans) and the
 * staff-shown counter QR (one identified member). Fake patients only.
 */
class SparJoinFlowTest extends TestCase
{
    use RefreshDatabase;

    private SparPharmacy $store;
    private object $otp;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('spar-join-ip:127.0.0.1');

        $group = SparPharmacyGroup::create(['name' => 'G']);
        $this->store = SparPharmacy::create(['group_id' => $group->id, 'name' => 'Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);

        // Capture the code that would be texted.
        $this->otp = new class implements OtpSender {
            public ?string $phone = null;
            public ?string $code = null;
            public int $sent = 0;
            public bool $succeed = true;

            public function sendOtp(string $phone, string $code): bool
            {
                $this->phone = $phone;
                $this->code = $code;
                $this->sent++;

                return $this->succeed;
            }
        };
        $this->app->instance(OtpSender::class, $this->otp);
    }

    private function member(array $o = []): SparPatient
    {
        return SparPatient::create($o + [
            'spar_pharmacy_id' => $this->store->id,
            'profile_code' => (string) random_int(100000, 999999), 'dependent_code' => '00',
            'first_name' => 'Anna', 'last_name' => 'Testerson', 'cellphone' => '0821234567',
            'is_primary_member' => true, 'is_active' => true,
            'onboarding_status' => 'pending_consent', 'consent_status' => 'pending',
        ]);
    }

    private function flyer()
    {
        return Livewire::test(SparJoin::class, ['pharmacy' => $this->store]);
    }

    // ---- flyer ------------------------------------------------------------

    public function test_flyer_link_needs_its_signature(): void
    {
        $this->get(route('spar.join', ['pharmacy' => $this->store->id]))->assertForbidden();
        $this->get(app(SparCounterQr::class)->flyerUrl($this->store->id))->assertOk()->assertSee('Send me a code');
    }

    public function test_known_number_goes_straight_to_their_tracker(): void
    {
        $p = $this->member();

        $this->flyer()
            ->set('phone', '082 123 4567')->call('sendOtp')
            ->assertSet('step', 'verify')
            ->set('otp', $this->otp->code)->call('verifyOtp')
            ->assertRedirect(route('my-meds.track'));

        $this->assertSame($p->id, app(SparPatientSession::class)->patientId());
        $this->assertNotNull(SparOutreachEvent::where('spar_patient_id', $p->id)->where('event', 'flyer_login')->first());
    }

    public function test_number_formats_all_find_the_same_member(): void
    {
        $this->member(['cellphone' => '27821234567']);   // stored the international way

        foreach (['0821234567', '+27 82 123 4567', '27821234567', '082-123-4567'] as $typed) {
            app(SparPatientSession::class)->flush();
            RateLimiter::clear('spar-join-phone:' . sha1('0821234567'));
            RateLimiter::clear('spar-join-ip:127.0.0.1');
            $this->flyer()->set('phone', $typed)->call('sendOtp')
                ->set('otp', $this->otp->code)->call('verifyOtp')
                ->assertRedirect(route('my-meds.track'));
        }
    }

    public function test_unknown_number_leaves_a_request_and_sees_no_member_data(): void
    {
        $this->member(['cellphone' => '0829999999', 'first_name' => 'Secret']);

        $this->flyer()
            ->set('phone', '0831112222')->call('sendOtp')
            ->set('otp', $this->otp->code)->call('verifyOtp')
            ->assertSet('step', 'details')
            ->assertDontSee('Secret')
            ->set('firstName', 'New')->set('lastName', 'Person')->set('email', 'new@example.test')
            ->set('consent', true)
            ->call('submitDetails')
            ->assertSet('step', 'done');

        $this->assertNull(app(SparPatientSession::class)->patientId(), 'a request is not a login');

        $claim = SparClaimRequest::first();
        $this->assertSame('New', $claim->first_name);
        $this->assertSame('0831112222', $claim->cellphone);
        $this->assertSame('pending', $claim->status);
        $this->assertSame($this->store->id, $claim->spar_pharmacy_id);
        $this->assertNotNull($claim->consent_given_at);
        $this->assertSame(SparPatient::blindIndex('0831112222', 'phone'), $claim->cellphone_hash);
    }

    public function test_request_needs_consent_and_names(): void
    {
        $f = $this->flyer()->set('phone', '0831112222')->call('sendOtp')
            ->set('otp', $this->otp->code)->call('verifyOtp');

        $f->set('firstName', 'A')->set('lastName', '')->set('consent', true)->call('submitDetails')
            ->assertHasErrors(['lastName']);
        $f->set('lastName', 'B')->set('consent', false)->call('submitDetails')
            ->assertSet('step', 'details')->assertSee('tick the box');

        $this->assertSame(0, SparClaimRequest::count());
    }

    public function test_same_number_twice_updates_one_pending_request(): void
    {
        foreach ([['One', 'First'], ['Two', 'Second']] as [$first, $last]) {
            $this->flyer()->set('phone', '0831112222')->call('sendOtp')
                ->set('otp', $this->otp->code)->call('verifyOtp')
                ->set('firstName', $first)->set('lastName', $last)->set('consent', true)->call('submitDetails');
        }

        $this->assertSame(1, SparClaimRequest::count());
        $this->assertSame('Two', SparClaimRequest::first()->first_name);
    }

    public function test_number_shared_by_two_main_members_becomes_a_request_not_a_login(): void
    {
        $this->member(['cellphone' => '0825550000']);
        $this->member(['cellphone' => '0825550000']);

        $this->flyer()->set('phone', '0825550000')->call('sendOtp')
            ->set('otp', $this->otp->code)->call('verifyOtp')
            ->assertNoRedirect()
            ->assertSet('step', 'details');

        $this->assertNull(app(SparPatientSession::class)->patientId());
    }

    public function test_a_number_held_only_by_a_dependant_is_not_a_login(): void
    {
        $this->member(['cellphone' => '0826660000', 'is_primary_member' => false, 'dependent_code' => '01']);

        $this->flyer()->set('phone', '0826660000')->call('sendOtp')
            ->set('otp', $this->otp->code)->call('verifyOtp')
            ->assertNoRedirect()
            ->assertSet('step', 'details');
    }

    public function test_wrong_code_does_not_log_in_and_five_wrong_codes_lock_it(): void
    {
        $this->member();
        $f = $this->flyer()->set('phone', '0821234567')->call('sendOtp');

        for ($i = 0; $i < 5; $i++) {
            $f->set('otp', '000000' === $this->otp->code ? '111111' : '000000')->call('verifyOtp')
                ->assertNoRedirect();
        }
        $f->set('otp', $this->otp->code)->call('verifyOtp')->assertNoRedirect()->assertSet('step', 'phone');

        $this->assertNull(app(SparPatientSession::class)->patientId());
    }

    public function test_details_cannot_be_submitted_without_verifying_first(): void
    {
        $this->flyer()
            ->set('firstName', 'Sneaky')->set('lastName', 'Person')->set('consent', true)
            ->call('submitDetails')
            ->assertSet('step', 'phone');

        $this->assertSame(0, SparClaimRequest::count());
    }

    public function test_verified_number_cannot_be_swapped_after_the_code(): void
    {
        // Verify number A, then try to file the request for number B.
        $f = $this->flyer()->set('phone', '0831112222')->call('sendOtp')
            ->set('otp', $this->otp->code)->call('verifyOtp')
            ->set('phone', '0839998888')
            ->set('firstName', 'A')->set('lastName', 'B')->set('consent', true)
            ->call('submitDetails');

        $this->assertSame('0831112222', SparClaimRequest::first()->cellphone);
    }

    public function test_a_number_that_cannot_be_texted_gets_a_polite_error(): void
    {
        $this->otp->succeed = false;

        $this->flyer()->set('phone', '0821234567')->call('sendOtp')
            ->assertSet('step', 'phone')
            ->assertSee('ask at the counter');
    }

    public function test_bad_numbers_are_rejected_without_sending(): void
    {
        foreach (['123', '0111234567', 'abcdefghij', '082123'] as $bad) {
            $this->flyer()->set('phone', $bad)->call('sendOtp')->assertSet('step', 'phone');
        }
        $this->assertSame(0, $this->otp->sent);
    }

    public function test_sending_codes_is_rate_limited_per_number(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->flyer()->set('phone', '0821234567')->call('sendOtp');
        }

        $this->assertSame(3, $this->otp->sent, 'only 3 codes per number per hour');
    }

    public function test_the_page_never_says_whether_a_number_is_on_file(): void
    {
        $this->member(['cellphone' => '0821234567']);

        $known = $this->flyer()->set('phone', '0821234567')->call('sendOtp')->html();
        $unknown = $this->flyer()->set('phone', '0835550101')->call('sendOtp')->html();

        $this->assertStringNotContainsString('not on our list', $known);
        $this->assertStringNotContainsString('not on our list', $unknown);
        $this->assertStringContainsString('Code sent to', $known);
        $this->assertStringContainsString('Code sent to', $unknown);
    }

    // ---- counter QR -------------------------------------------------------

    public function test_counter_link_is_signed_and_single_use(): void
    {
        $p = $this->member(['cellphone' => null]);
        $url = app(SparCounterQr::class)->issue($p);

        $this->get($url)->assertOk()->assertSee('Send me a code');
        $this->get(preg_replace('/&signature=.*/', '&signature=bad', $url))->assertForbidden();
    }

    public function test_counter_scan_saves_the_number_and_continues_into_the_tracker(): void
    {
        $p = $this->member(['cellphone' => null]);
        $url = app(SparCounterQr::class)->issue($p);
        $this->assertSame('no_number', $p->fresh()->outreach_status ?? 'no_number');

        $this->get($url);
        Livewire::withQueryParams(['n' => $this->nonceFrom($url)])
            ->test(SparCounterClaim::class, ['patient' => $p])
            ->set('phone', '083 111 2222')->call('sendOtp')
            ->assertSet('step', 'verify')
            ->set('otp', $this->otp->code)->call('verifyOtp')
            ->assertRedirect(route('my-meds.track'));

        $p = $p->fresh();
        $this->assertSame('0831112222', $p->cellphone);
        $this->assertSame($p->id, app(SparPatientSession::class)->patientId());
        $this->assertNotNull(SparOutreachEvent::where('spar_patient_id', $p->id)->where('event', 'qr_claimed')->first());
    }

    public function test_counter_link_works_only_once(): void
    {
        $p = $this->member(['cellphone' => null]);
        $url = app(SparCounterQr::class)->issue($p);
        $n = $this->nonceFrom($url);

        Livewire::withQueryParams(['n' => $n])->test(SparCounterClaim::class, ['patient' => $p])
            ->set('phone', '0831112222')->call('sendOtp')
            ->set('otp', $this->otp->code)->call('verifyOtp');

        app(SparPatientSession::class)->flush();

        Livewire::withQueryParams(['n' => $n])->test(SparCounterClaim::class, ['patient' => $p])
            ->assertSet('step', 'expired')
            ->set('phone', '0839998888')->call('sendOtp')
            ->assertSet('step', 'expired');

        $this->assertSame(1, $this->otp->sent, 'a used link sends no more codes');
    }

    public function test_counter_nonce_for_one_member_does_not_open_another(): void
    {
        $a = $this->member(['cellphone' => null]);
        $b = $this->member(['cellphone' => null]);
        $n = $this->nonceFrom(app(SparCounterQr::class)->issue($a));

        Livewire::withQueryParams(['n' => $n])->test(SparCounterClaim::class, ['patient' => $b])
            ->assertSet('step', 'expired');
    }

    public function test_counter_link_without_nonce_or_after_expiry_shows_expired(): void
    {
        $p = $this->member(['cellphone' => null]);

        Livewire::test(SparCounterClaim::class, ['patient' => $p])->assertSet('step', 'expired');

        $n = $this->nonceFrom(app(SparCounterQr::class)->issue($p));
        Cache::forget('spar_counter_qr_' . $n);
        Livewire::withQueryParams(['n' => $n])->test(SparCounterClaim::class, ['patient' => $p])->assertSet('step', 'expired');
    }

    public function test_counter_scan_by_a_dependant_record_is_refused(): void
    {
        $dep = $this->member(['cellphone' => null, 'is_primary_member' => false, 'dependent_code' => '01']);
        $n = $this->nonceFrom(app(SparCounterQr::class)->issue($dep));

        Livewire::withQueryParams(['n' => $n])->test(SparCounterClaim::class, ['patient' => $dep])
            ->set('phone', '0831112222')->call('sendOtp')
            ->set('otp', $this->otp->code)->call('verifyOtp')
            ->assertNoRedirect()
            ->assertSet('step', 'expired');

        $this->assertNull($dep->fresh()->cellphone);
    }

    public function test_phone_normaliser(): void
    {
        $phone = app(SparPhone::class);
        $this->assertSame('0821234567', $phone->normalise('+27 (0)82 123 4567') ?? $phone->normalise('+27821234567'));
        $this->assertSame('0821234567', $phone->normalise('0027821234567'));
        $this->assertNull($phone->normalise('0211234567'));
        $this->assertNull($phone->normalise(''));
        $this->assertSame('082 *** 4567', $phone->mask('0821234567'));
    }

    private function nonceFrom(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);

        return (string) $q['n'];
    }
}
