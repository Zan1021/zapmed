<?php

namespace Tests\Feature;

use App\Models\PharmacyUser;
use App\Spar\StandaloneOtpSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;
use Zapmed\SparCore\Contracts\OtpSender;
use Zapmed\SparCore\Livewire\SparFollowUp;
use Zapmed\SparCore\Livewire\SparJoin;
use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Models\SparPrescriptionJourney;
use Zapmed\SparCore\Services\SparOutreachService;

/**
 * WhatsApp as the main channel (decision 9 Dec): login codes by WhatsApp with
 * SMS backup, delivery reports from Meta's webhook, STOP replies, and the
 * follow-up page defaulting to WhatsApp. No real provider is ever called.
 */
class SparWhatsAppFirstTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'test-app-secret';

    private SparPharmacy $store;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('spar-join-ip:127.0.0.1');

        $group = SparPharmacyGroup::create(['name' => 'G']);
        $this->store = SparPharmacy::create(['group_id' => $group->id, 'name' => 'SPAR Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);

        foreach (array_keys((array) config('spar.whatsapp.templates')) as $key) {
            config(['spar.whatsapp.templates.' . $key => null]);
        }
        config([
            'spar.whatsapp.header_image' => null,
            'spar.whatsapp.header_images' => [],
            'spar.whatsapp.app_secret' => self::SECRET,
            'spar.whatsapp.webhook_verify_token' => 'verify-me',
        ]);
    }

    private function liveWhatsApp(array $allow = ['0821234567']): void
    {
        config([
            'spar.whatsapp.enabled' => true,
            'spar.whatsapp.driver' => 'cloud_api',
            'spar.whatsapp.phone_number_id' => '123',
            'spar.whatsapp.token' => 'token',
            'spar.whatsapp.allowlist' => $allow,
            'spar.whatsapp.templates.otp_code' => 'otp_code',
            'spar.whatsapp.templates.onboarding_consent' => 'onboarding_consent',
            'spar.whatsapp.templates.onboarding_details' => 'onboarding_details',
        ]);
    }

    private function liveSms(): void
    {
        config([
            'spar_sms.enabled' => true,
            'spar_sms.allowlist' => ['0821234567'],
            'spar_sms.token_id' => 'id',
            'spar_sms.token_secret' => 'secret',
        ]);
    }

    private function member(array $o = []): SparPatient
    {
        $p = SparPatient::create($o + [
            'spar_pharmacy_id' => $this->store->id,
            'profile_code' => (string) random_int(100000, 999999), 'dependent_code' => '00',
            'first_name' => 'Anna', 'last_name' => 'Testerson', 'cellphone' => '0821234567',
            'is_primary_member' => true, 'is_active' => true,
            'onboarding_status' => 'pending_consent', 'consent_status' => 'pending',
        ]);
        SparPrescriptionJourney::create([
            'spar_patient_id' => $p->id, 'spar_pharmacy_id' => $this->store->id,
            'script_number' => $p->profile_code . '-1', 'status' => 'active', 'total_dispenses' => 3,
            'dispenses_completed' => 1, 'start_date' => now()->subMonth(), 'medications' => [['name' => 'MED']],
        ]);

        return $p;
    }

    private function otp(): StandaloneOtpSender
    {
        return app(StandaloneOtpSender::class);
    }

    // ---- login codes ----------------------------------------------------------------

    public function test_login_code_goes_by_whatsapp_when_it_is_ready(): void
    {
        $this->liveWhatsApp();
        $this->liveSms();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.OTP']]], 200), '*' => Http::response([], 201)]);

        $this->assertTrue($this->otp()->sendOtp('082 123 4567', '654321'));

        Http::assertSent(function (HttpRequest $r) {
            if (! str_contains($r->url(), 'graph.facebook.com')) {
                return false;
            }
            $c = collect($r['template']['components']);

            return $r['template']['name'] === 'otp_code'
                && $r['to'] === '27821234567'
                && $c->firstWhere('type', 'body')['parameters'][0]['text'] === '654321'
                && $c->firstWhere('type', 'button')['parameters'][0]['text'] === '654321'
                && $c->firstWhere('type', 'header') === null;
        });
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'bulksms'));
    }

    public function test_login_code_falls_back_to_sms_when_whatsapp_refuses(): void
    {
        $this->liveWhatsApp();
        $this->liveSms();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'nope']], 400), '*' => Http::response([['id' => '1']], 201)]);

        $this->assertTrue($this->otp()->sendOtp('0821234567', '111222'));

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'bulksms') && str_contains($r['body'], '111222'));
    }

    public function test_login_code_uses_sms_when_the_number_is_not_on_the_whatsapp_list(): void
    {
        $this->liveWhatsApp([]);
        $this->liveSms();
        Http::fake(['*' => Http::response([['id' => '1']], 201)]);

        $this->assertTrue($this->otp()->sendOtp('0821234567', '333444'));

        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com'));
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'bulksms'));
    }

    public function test_login_code_uses_sms_until_the_otp_template_is_approved(): void
    {
        $this->liveWhatsApp();
        config(['spar.whatsapp.templates.otp_code' => null]);
        Http::fake();

        // SMS switched off in tests: the code is only logged and the flow continues.
        $this->assertTrue($this->otp()->sendOtp('0821234567', '555666'));
        Http::assertNothingSent();
    }

    public function test_the_onboarding_picture_never_leaks_onto_other_templates(): void
    {
        $this->liveWhatsApp();
        config(['spar.whatsapp.header_images' => ['onboarding_consent' => 'https://example.test/header.jpg']]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.X']]], 200)]);

        $this->otp()->sendOtp('0821234567', '777888');
        app(SparOutreachService::class)->sendInvite($this->member(), 'whatsapp');

        $sent = collect(Http::recorded())->map(fn ($pair) => $pair[0]);
        $otp = $sent->first(fn ($r) => $r['template']['name'] === 'otp_code');
        $invite = $sent->first(fn ($r) => $r['template']['name'] === 'onboarding_consent');
        $this->assertNull(collect($otp['template']['components'])->firstWhere('type', 'header'));
        $this->assertNotNull(collect($invite['template']['components'])->firstWhere('type', 'header'));
    }

    public function test_the_flyer_page_sends_its_code_through_the_same_sender(): void
    {
        $this->liveWhatsApp();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.F']]], 200)]);
        $this->app->instance(OtpSender::class, app(StandaloneOtpSender::class));

        Livewire::test(SparJoin::class, ['pharmacy' => $this->store])
            ->set('phone', '0821234567')->call('sendOtp')
            ->assertSet('step', 'verify')
            ->assertSee('The code comes by WhatsApp');

        Http::assertSent(fn (HttpRequest $r) => ($r['template']['name'] ?? null) === 'otp_code');
    }

    public function test_send_the_code_again_works_and_respects_the_hourly_limit(): void
    {
        $sent = 0;
        $this->app->instance(OtpSender::class, new class($sent) implements OtpSender {
            public function __construct(public int &$count) {}
            public function sendOtp(string $phone, string $code): bool { $this->count++; return true; }
        });

        $c = Livewire::test(SparJoin::class, ['pharmacy' => $this->store])
            ->set('phone', '0821234567')->call('sendOtp')
            ->call('resendOtp')->assertSee('We sent a new code')
            ->call('resendOtp')
            ->call('resendOtp')->assertSee('Too many codes requested');

        $this->assertSame(3, $sent);
    }

    // ---- webhook: verification + signature -------------------------------------------

    public function test_webhook_verification_answers_only_with_the_right_token(): void
    {
        $this->get('/webhooks/spar-whatsapp?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=12345')
            ->assertOk()->assertSee('12345');
        $this->get('/webhooks/spar-whatsapp?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=12345')
            ->assertForbidden();

        config(['spar.whatsapp.webhook_verify_token' => null]);
        $this->get('/webhooks/spar-whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=12345')
            ->assertForbidden();
    }

    private function hook(array $value, ?string $secret = self::SECRET)
    {
        // Real reports always say which number they are for.
        $value += ['metadata' => ['phone_number_id' => (string) config('spar.whatsapp.phone_number_id')]];
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => $value]]]]]);
        $headers = ['CONTENT_TYPE' => 'application/json'];
        if ($secret !== null) {
            $headers['HTTP_X_HUB_SIGNATURE_256'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        return $this->call('POST', '/webhooks/spar-whatsapp', [], [], [], $headers, $body);
    }

    private function invitedByWhatsApp(): array
    {
        $this->liveWhatsApp();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.INVITE1']]], 200)]);
        $p = $this->member();
        $this->assertTrue(app(SparOutreachService::class)->sendInvite($p, 'whatsapp')['ok']);

        return [$p->fresh(), SparOutreachEvent::where('provider_message_id', 'wamid.INVITE1')->firstOrFail()];
    }

    public function test_unsigned_or_wrongly_signed_reports_are_refused(): void
    {
        [, $event] = $this->invitedByWhatsApp();

        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'delivered']]], null)->assertForbidden();
        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'delivered']]], 'wrong-secret')->assertForbidden();

        config(['spar.whatsapp.app_secret' => null]);
        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'delivered']]])->assertForbidden();

        $this->assertSame('sent', $event->fresh()->delivery_status);
    }

    public function test_the_webhook_needs_no_browser_token(): void
    {
        // Meta cannot send a form token; a signed call must still be accepted.
        $this->hook(['statuses' => []])->assertOk();
    }

    // ---- webhook: delivery reports -----------------------------------------------------

    public function test_invite_by_whatsapp_keeps_the_message_id_and_reports_move_forward_only(): void
    {
        [, $event] = $this->invitedByWhatsApp();
        $this->assertSame('sent', $event->delivery_status);

        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'delivered']]])->assertOk();
        $this->assertSame('delivered', $event->fresh()->delivery_status);

        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'read']]]);
        $this->assertSame('read', $event->fresh()->delivery_status);

        // Late, out-of-order reports change nothing.
        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'delivered']]]);
        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'failed']]]);
        $this->assertSame('read', $event->fresh()->delivery_status);
    }

    public function test_a_failed_whatsapp_invite_gives_the_message_back_and_shows_failed(): void
    {
        [$patient] = $this->invitedByWhatsApp();
        $this->assertSame(1, $patient->outreach_attempts);

        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'failed', 'errors' => [['code' => 131026]]]]])->assertOk();

        $patient = $patient->fresh();
        $this->assertSame(0, $patient->outreach_attempts);
        $this->assertNull($patient->outreach_last_at);
        $this->assertSame('failed', $patient->outreach_status);
        $this->assertSame('not delivered (WhatsApp error 131026)',
            SparOutreachEvent::where('spar_patient_id', $patient->id)->where('event', 'failed')->value('detail'));

        // Can be retried straight away (for example by text message).
        $this->assertNull(app(SparOutreachService::class)->blockedReason($patient));
    }

    public function test_unknown_message_ids_are_ignored(): void
    {
        $this->hook(['statuses' => [['id' => 'wamid.SOMETHING-ELSE', 'status' => 'failed']]])->assertOk();
        $this->assertSame(0, SparOutreachEvent::count());
    }

    // ---- webhook: replies ---------------------------------------------------------------

    public function test_a_stop_reply_marks_the_member_do_not_contact(): void
    {
        $p = $this->member();

        $this->hook(['messages' => [['from' => '27821234567', 'type' => 'text', 'text' => ['body' => ' stop ']]]])->assertOk();

        $p = $p->fresh();
        $this->assertTrue($p->do_not_contact);
        $this->assertSame('do_not_contact', $p->outreach_status);
        $this->assertNotNull($p->metadata['wa_last_inbound_at'] ?? null);
        $this->assertSame('do_not_contact', app(SparOutreachService::class)->blockedReason($p));
    }

    public function test_events_for_another_number_on_the_same_app_are_ignored(): void
    {
        config(['spar.whatsapp.phone_number_id' => 'SPAR-NUMBER-ID']);
        $p = $this->member();

        // A STOP sent to ZapMed's own number must not touch the SPAR member.
        $this->hook(['metadata' => ['phone_number_id' => 'ZAPMED-NUMBER-ID'],
            'messages' => [['from' => '27821234567', 'type' => 'text', 'text' => ['body' => 'STOP']]]])->assertOk();
        $this->assertFalse($p->fresh()->do_not_contact);

        // The same STOP to the SPAR number does.
        $this->hook(['metadata' => ['phone_number_id' => 'SPAR-NUMBER-ID'],
            'messages' => [['from' => '27821234567', 'type' => 'text', 'text' => ['body' => 'STOP']]]])->assertOk();
        $this->assertTrue($p->fresh()->do_not_contact);
    }

    public function test_an_ordinary_reply_only_opens_the_24_hour_window(): void
    {
        $p = $this->member();

        $this->hook(['messages' => [['from' => '27821234567', 'type' => 'text', 'text' => ['body' => 'Thanks, see you Friday']]]]);

        $p = $p->fresh();
        $this->assertFalse($p->do_not_contact);
        $this->assertNotNull($p->metadata['wa_last_inbound_at'] ?? null);
        $this->assertStringNotContainsString('Friday', json_encode($p->metadata), 'reply text is never stored');
    }

    // ---- follow-up page ------------------------------------------------------------------

    private function admin(): PharmacyUser
    {
        return PharmacyUser::create([
            'name' => 'Admin', 'email' => 'a' . uniqid() . '@t.test', 'password' => Hash::make('x'),
            'role' => 'super_admin', 'is_active' => true,
        ]);
    }

    public function test_follow_up_defaults_to_whatsapp_with_text_backup_once_whatsapp_is_ready(): void
    {
        $this->actingAs($this->admin());
        Livewire::test(SparFollowUp::class)->assertSet('channel', 'sms')->assertSet('fallbackToSms', false);

        // Test mode: offered, but not the default, and the page says so.
        config(['spar.whatsapp.enabled' => true, 'spar.whatsapp.driver' => 'log', 'spar.whatsapp.templates.onboarding_consent' => 'onboarding_consent']);
        Livewire::test(SparFollowUp::class)->assertSet('channel', 'sms')->assertSee('WhatsApp is in test mode');

        config(['spar.whatsapp.driver' => 'cloud_api']);
        Livewire::test(SparFollowUp::class)->assertSet('channel', 'whatsapp')->assertSet('fallbackToSms', true)->assertDontSee('WhatsApp is in test mode');
    }

    public function test_follow_up_shows_the_whatsapp_delivery_result(): void
    {
        [$patient] = $this->invitedByWhatsApp();
        $this->actingAs($this->admin());

        Livewire::test(SparFollowUp::class)->call('setTab', 'invited')->assertSee('WhatsApp: sent, waiting for delivery');

        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'delivered']]]);
        Livewire::test(SparFollowUp::class)->call('setTab', 'invited')->assertSee('WhatsApp: delivered');

        $this->hook(['statuses' => [['id' => 'wamid.INVITE1', 'status' => 'failed']]]);
        Livewire::test(SparFollowUp::class)->call('setTab', 'declined')->assertSee('WhatsApp: not delivered');
    }
}
