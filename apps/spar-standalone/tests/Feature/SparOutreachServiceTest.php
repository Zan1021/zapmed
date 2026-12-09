<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeSmsChannel;
use Tests\TestCase;
use Zapmed\SparCore\Models\SparOutreachEvent;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Services\SparOutreachService;

/**
 * The onboarding invite sender: every guard, the wording, the template choice
 * and the rule that a blocked or failed send never uses up a message.
 * Fake patients only.
 */
class SparOutreachServiceTest extends TestCase
{
    use RefreshDatabase;

    private SparPharmacy $store;

    protected function setUp(): void
    {
        parent::setUp();
        FakeSmsChannel::$sent = [];
        FakeSmsChannel::$succeed = true;
        config(['spar.channel_factories.sms' => FakeSmsChannel::class]);
        // Isolate from whatever the developer's .env has for WhatsApp.
        config(['spar.whatsapp.enabled' => false, 'spar.whatsapp.driver' => 'log', 'spar.whatsapp.allowlist' => []]);
        foreach (array_keys((array) config('spar.whatsapp.templates')) as $key) {
            config(['spar.whatsapp.templates.' . $key => null]);
        }

        $group = SparPharmacyGroup::create(['name' => 'G']);
        $this->store = SparPharmacy::create(['group_id' => $group->id, 'name' => 'SPAR Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);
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

    private function svc(): SparOutreachService
    {
        return app(SparOutreachService::class);
    }

    public function test_invite_goes_out_and_is_recorded(): void
    {
        $p = $this->member();

        $r = $this->svc()->sendInvite($p, 'sms', 7);

        $this->assertTrue($r['ok']);
        $this->assertCount(1, FakeSmsChannel::$sent);
        $sent = FakeSmsChannel::$sent[0];
        $this->assertStringContainsString('Hi Anna', $sent['body']);
        $this->assertStringContainsString('SPAR Wapadrand', $sent['body']);
        $this->assertStringContainsString('/track/' . $p->id, $sent['link']);
        $this->assertStringContainsString('signature=', $sent['link']);

        $p = $p->fresh();
        $this->assertSame(1, $p->outreach_attempts);
        $this->assertNotNull($p->outreach_last_at);
        $this->assertSame('invited', $p->outreach_status);

        $event = SparOutreachEvent::where('spar_patient_id', $p->id)->first();
        $this->assertSame('invite_sent', $event->event);
        $this->assertSame('sms', $event->channel);
        $this->assertSame('onboarding_consent', $event->template_key);
        $this->assertSame(7, $event->actor_id);
        $this->assertSame('accepted', $event->result);
    }

    public function test_template_follows_the_path_and_the_attempt_number(): void
    {
        $complete = $this->member();
        $needs = $this->member(['first_name' => null, 'last_name' => null]);

        $this->svc()->sendInvite($complete);
        $this->svc()->sendInvite($needs);

        $this->assertSame('onboarding_consent', FakeSmsChannel::$sent[0]['template']);
        $this->assertSame('onboarding_details', FakeSmsChannel::$sent[1]['template']);
        $this->assertStringContainsString('Hi there', FakeSmsChannel::$sent[1]['body']);
        $this->assertStringContainsString('confirm your details', FakeSmsChannel::$sent[1]['body']);

        $this->travel(4)->days();
        $this->svc()->sendInvite($complete->fresh());
        $this->assertSame('onboarding_reminder', FakeSmsChannel::$sent[2]['template']);
        $this->assertSame('reminder_sent', SparOutreachEvent::where('spar_patient_id', $complete->id)->orderByDesc('id')->value('event'));
    }

    public function test_no_message_contains_medicine_names(): void
    {
        $p = $this->member();
        $this->svc()->sendInvite($p);

        $this->assertDoesNotMatchRegularExpression('/mg|tab|amlod|lipitor/i', FakeSmsChannel::$sent[0]['body']);
    }

    public function test_every_guard_blocks_without_sending_or_counting(): void
    {
        $cases = [
            'dependant' => $this->member(['is_primary_member' => false, 'dependent_code' => '01']),
            'do_not_contact' => $this->member(['do_not_contact' => true]),
            'declined' => $this->member(['consent_status' => 'opted_out']),
            'already_done' => $this->member(['consent_status' => 'opted_in']),
            'no_number' => $this->member(['cellphone' => null]),
            'max_reached' => $this->member(['outreach_attempts' => 3]),
            'too_soon' => $this->member(['outreach_attempts' => 1, 'outreach_last_at' => now()->subDay()]),
        ];

        foreach ($cases as $reason => $patient) {
            $r = $this->svc()->sendInvite($patient);
            $this->assertFalse($r['ok'], $reason);
            $this->assertSame($reason, $r['reason']);
        }

        $this->assertCount(0, FakeSmsChannel::$sent);
    }

    public function test_cooldown_ends_after_three_days_and_cap_is_three_messages(): void
    {
        $p = $this->member();

        $this->assertTrue($this->svc()->sendInvite($p)['ok']);
        $this->assertSame('too_soon', $this->svc()->sendInvite($p->fresh())['reason']);

        $this->travelTo(now()->addDays(3)->addMinute());
        $this->assertTrue($this->svc()->sendInvite($p->fresh())['ok']);

        $this->travel(4)->days();
        $this->assertTrue($this->svc()->sendInvite($p->fresh())['ok']);

        $this->travel(4)->days();
        $this->assertSame('max_reached', $this->svc()->sendInvite($p->fresh())['reason']);
        $this->assertSame(3, $p->fresh()->outreach_attempts);
    }

    public function test_a_refused_send_does_not_use_up_a_message_and_shows_failed(): void
    {
        FakeSmsChannel::$succeed = false;
        $p = $this->member();

        $r = $this->svc()->sendInvite($p);

        $this->assertFalse($r['ok']);
        $this->assertSame('send_failed', $r['reason']);
        $p = $p->fresh();
        $this->assertSame(0, $p->outreach_attempts);
        $this->assertNull($p->outreach_last_at);
        $this->assertSame('failed', $p->outreach_status);

        FakeSmsChannel::$succeed = true;
        $this->assertTrue($this->svc()->sendInvite($p)['ok'], 'can retry straight away');
        $this->assertSame('invited', $p->fresh()->outreach_status);
    }

    public function test_whatsapp_is_unavailable_until_switched_on_with_templates(): void
    {
        $this->assertFalse($this->svc()->channels()['whatsapp']);
        $this->assertSame('channel_unavailable', $this->svc()->sendInvite($this->member(), 'whatsapp')['reason']);

        config(['spar.whatsapp.enabled' => true]);
        $this->assertFalse($this->svc()->channels()['whatsapp'], 'enabled but no approved template yet');

        config(['spar.whatsapp.templates.onboarding_consent' => 'onboarding_consent']);
        $this->assertTrue($this->svc()->channels()['whatsapp']);
    }

    public function test_whatsapp_uses_the_right_template_and_vars(): void
    {
        config([
            'spar.whatsapp.enabled' => true, 'spar.whatsapp.driver' => 'log',
            'spar.whatsapp.templates.onboarding_details' => 'onboarding_details',
        ]);
        $p = $this->member(['first_name' => 'Bella', 'last_name' => null]);

        $r = $this->svc()->sendInvite($p, 'whatsapp');

        $this->assertTrue($r['ok']);
        $event = SparOutreachEvent::where('spar_patient_id', $p->id)->first();
        $this->assertSame('whatsapp', $event->channel);
        $this->assertSame('onboarding_details', $event->template_key);
        $this->assertCount(0, FakeSmsChannel::$sent);
    }

    public function test_real_whatsapp_only_reaches_approved_numbers(): void
    {
        config([
            'spar.whatsapp.enabled' => true, 'spar.whatsapp.driver' => 'cloud_api',
            'spar.whatsapp.phone_number_id' => '1', 'spar.whatsapp.token' => 't',
            'spar.whatsapp.templates.onboarding_consent' => 'onboarding_consent',
            'spar.whatsapp.allowlist' => [],
        ]);
        \Illuminate\Support\Facades\Http::fake();
        $p = $this->member();

        $this->assertSame('not_allowed', $this->svc()->sendInvite($p, 'whatsapp')['reason']);
        \Illuminate\Support\Facades\Http::assertNothingSent();

        config(['spar.whatsapp.allowlist' => ['+27 82 123 4567']]);
        \Illuminate\Support\Facades\Http::fake(['graph.facebook.com/*' => \Illuminate\Support\Facades\Http::response(['messages' => [['id' => 'x']]], 200)]);
        $this->assertTrue($this->svc()->sendInvite($p->fresh(), 'whatsapp')['ok']);
    }

    public function test_fallback_to_sms_only_when_asked_for(): void
    {
        $p = $this->member();

        $this->assertSame('channel_unavailable', $this->svc()->sendInvite($p, 'whatsapp')['reason']);
        $this->assertCount(0, FakeSmsChannel::$sent);

        $r = $this->svc()->sendInvite($p->fresh(), 'whatsapp', null, true);
        $this->assertTrue($r['ok']);
        $this->assertSame('sms', $r['channel']);
        $this->assertCount(1, FakeSmsChannel::$sent);
    }
}
