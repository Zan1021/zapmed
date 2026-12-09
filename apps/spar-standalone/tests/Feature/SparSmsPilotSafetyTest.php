<?php

namespace Tests\Feature;

use App\Models\PharmacyUser;
use App\Spar\SmsAllowList;
use App\Spar\StandaloneSmsChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;
use Zapmed\SparCore\Livewire\PharmacistCapture;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Models\SparPrescriptionJourney;
use Zapmed\SparCore\Services\MessagingDispatcher;

/**
 * Pilot safety: during the pilot ONLY allow-listed numbers may ever receive a
 * real SMS. Everyone else must be refused, however the message is triggered.
 * Fake patients and fake numbers only; the BulkSMS HTTP call is always faked.
 */
class SparSmsPilotSafetyTest extends TestCase
{
    use RefreshDatabase;

    private const PILOT = '0832810909';

    private SparPharmacy $store;

    protected function setUp(): void
    {
        parent::setUp();

        $group = SparPharmacyGroup::create(['name' => 'G']);
        $this->store = SparPharmacy::create(['group_id' => $group->id, 'name' => 'Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);

        config([
            'spar_sms.enabled' => true,
            'spar_sms.token_id' => 'tid',
            'spar_sms.token_secret' => 'tsecret',
            'spar_sms.from' => null,
            'spar_sms.allowlist' => [self::PILOT],
        ]);

        Http::fake(['*' => Http::response([['id' => 'x']], 201)]);
    }

    private function patient(string $profile, string $first, ?string $phone, bool $consented = true): SparPatient
    {
        $p = SparPatient::create([
            'spar_pharmacy_id' => $this->store->id,
            'profile_code' => $profile, 'dependent_code' => '00',
            'first_name' => $first, 'last_name' => 'Testerson', 'cellphone' => $phone,
            'is_primary_member' => true, 'is_active' => true,
            'onboarding_status' => $phone ? 'pending_consent' : 'awaiting_contact',
            'consent_status' => $consented ? 'opted_in' : 'pending',
            'consent_given_at' => $consented ? now() : null,
        ]);
        SparPrescriptionJourney::create([
            'spar_patient_id' => $p->id, 'spar_pharmacy_id' => $this->store->id,
            'script_number' => $profile . '-1', 'status' => 'active', 'total_dispenses' => 3,
            'dispenses_completed' => 1, 'start_date' => now()->subMonth(), 'medications' => [['name' => 'DEMO MED']],
        ]);

        return $p;
    }

    private function sms(): StandaloneSmsChannel
    {
        return app(StandaloneSmsChannel::class);
    }

    public function test_a_number_not_on_the_list_is_refused_and_nothing_is_sent(): void
    {
        $stranger = $this->patient('300001', 'Sipho', '0721112233');

        $this->assertFalse($this->sms()->canReach($stranger));
        $this->assertFalse($this->sms()->send($stranger, ['body' => 'Hi', 'link' => 'https://x.test/l']));
        Http::assertNothingSent();
    }

    public function test_an_empty_allowlist_texts_nobody_even_when_switched_on(): void
    {
        config(['spar_sms.allowlist' => []]);

        $everyone = collect(['0721112233', '0832810909', '0601234567'])
            ->map(fn ($n, $i) => $this->patient('3100' . $i, 'P' . $i, $n));

        foreach ($everyone as $p) {
            $this->assertFalse($this->sms()->send($p, ['body' => 'Hi']));
        }
        Http::assertNothingSent();
    }

    public function test_the_approved_number_is_sent_via_bulksms_with_basic_auth(): void
    {
        $me = $this->patient('300002', 'Zander', self::PILOT);

        $this->assertTrue($this->sms()->send($me, ['body' => 'Hello', 'link' => 'https://x.test/track']));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://api.bulksms.com/v1/messages'
                && $r->hasHeader('Authorization', 'Basic ' . base64_encode('tid:tsecret'))
                && $r['to'] === '+27832810909'
                && str_contains($r['body'], 'Hello')
                && str_contains($r['body'], 'https://x.test/track');
        });
    }

    public function test_number_formats_all_match_the_same_approved_number(): void
    {
        foreach (['0832810909', '083 281 0909', '+27832810909', '27832810909', '+27 (83) 281-0909'] as $format) {
            $this->assertTrue(SmsAllowList::allows($format), $format);
        }
        foreach (['0832810908', '', null, '+1832810909', '0821234567'] as $other) {
            $this->assertFalse(SmsAllowList::allows($other), (string) $other);
        }
    }

    public function test_when_switched_off_nothing_is_sent_even_to_the_approved_number(): void
    {
        config(['spar_sms.enabled' => false]);
        $me = $this->patient('300003', 'Zander', self::PILOT);

        $this->assertTrue($this->sms()->send($me, ['body' => 'Hi']));   // logged only
        Http::assertNothingSent();
    }

    public function test_without_a_bulksms_token_nothing_is_sent(): void
    {
        config(['spar_sms.token_id' => null, 'spar_sms.token_secret' => null]);
        $me = $this->patient('300004', 'Zander', self::PILOT);

        $this->assertFalse($this->sms()->send($me, ['body' => 'Hi']));
        Http::assertNothingSent();
    }

    public function test_a_bulksms_error_is_reported_as_not_sent(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());   // drop the default 201 fake from setUp
        Http::fake(['*' => Http::response(['detail' => 'bad'], 401)]);
        $me = $this->patient('300005', 'Zander', self::PILOT);

        $this->assertFalse($this->sms()->send($me, ['body' => 'Hi']));
    }

    public function test_dispatcher_with_every_channel_listed_still_only_texts_the_approved_number(): void
    {
        // Same channel order the real app uses, including a WhatsApp entry.
        config(['spar.channels' => ['inapp', 'whatsapp', 'email', 'sms']]);

        $dispatcher = app(MessagingDispatcher::class);
        $stranger = $this->patient('300006', 'Sipho', '0721112233');
        $me = $this->patient('300007', 'Zander', self::PILOT);

        $dispatcher->send($stranger, ['body' => 'Hi']);
        $dispatcher->send($me, ['body' => 'Hi']);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r['to'] === '+27832810909' && str_starts_with($r->url(), 'https://api.bulksms.com'));
    }

    public function test_a_channel_restriction_keeps_the_invite_on_sms_only(): void
    {
        config(['spar.channels' => ['inapp', 'whatsapp', 'email', 'sms']]);

        // A fake WhatsApp channel that would shout if it were ever used.
        $whatsApp = new class implements \Zapmed\SparCore\Contracts\MessagingChannel {
            public bool $used = false;
            public function key(): string { return 'whatsapp'; }
            public function canReach(SparPatient $patient): bool { return true; }
            public function send(SparPatient $patient, array $payload): bool { $this->used = true; return true; }
        };
        $dispatcher = new MessagingDispatcher(['whatsapp' => $whatsApp, 'sms' => $this->sms()]);
        $me = $this->patient('300008', 'Zander', self::PILOT);

        $dispatcher->send($me, ['body' => 'Hi', 'channels' => ['sms']]);

        $this->assertFalse($whatsApp->used);
        Http::assertSentCount(1);
    }

    public function test_capture_tells_staff_when_the_invite_was_blocked(): void
    {
        $stranger = $this->patient('300011', 'Sipho', null, false);
        $me = $this->patient('300012', 'Zander', null, false);
        $staff = PharmacyUser::create([
            'name' => 'Nurse Joy', 'email' => 'joy2@t.test', 'password' => Hash::make('x'),
            'role' => 'pharmacy_staff', 'spar_pharmacy_id' => $this->store->id, 'is_active' => true,
        ]);
        $this->actingAs($staff);

        // A number that is not approved: saved, but staff must NOT be told it was sent.
        Livewire::test(PharmacistCapture::class)
            ->call('edit', $stranger->id)->set('cellphone', '0721112233')->set('consentConfirmed', true)->call('save')
            ->assertSet('flash', fn ($flash) => str_contains($flash, 'NOT sent') && !str_contains($flash, 'tracker link sent to'));

        // The approved number: told it was sent.
        Livewire::test(PharmacistCapture::class)
            ->call('edit', $me->id)->set('cellphone', self::PILOT)->set('consentConfirmed', true)->call('save')
            ->assertSet('flash', fn ($flash) => str_contains($flash, 'tracker link sent to'));

        Http::assertSentCount(1);
    }
    public function test_capture_invites_send_one_sms_to_the_approved_patient_and_none_to_others(): void
    {
        config(['spar.channels' => ['inapp', 'whatsapp', 'email', 'sms']]);

        $me = $this->patient('300009', 'Zander', null, false);
        $other = $this->patient('300010', 'Sipho', null, false);
        $staff = PharmacyUser::create([
            'name' => 'Nurse Joy', 'email' => 'joy@t.test', 'password' => Hash::make('x'),
            'role' => 'pharmacy_staff', 'spar_pharmacy_id' => $this->store->id, 'is_active' => true,
        ]);
        $this->actingAs($staff);

        foreach ([[$me, self::PILOT], [$other, '0721112233']] as [$patient, $number]) {
            Livewire::test(PharmacistCapture::class)
                ->call('edit', $patient->id)
                ->set('cellphone', $number)
                ->set('consentConfirmed', true)
                ->call('save')
                ->assertHasNoErrors();
        }

        Http::assertSentCount(1);
        Http::assertSent(function (Request $r) {
            return $r['to'] === '+27832810909'
                && str_contains($r['body'], 'Hi Zander')
                && str_contains($r['body'], 'http');
        });
    }
}
