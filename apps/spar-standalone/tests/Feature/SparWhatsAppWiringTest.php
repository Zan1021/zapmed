<?php

namespace Tests\Feature;

use App\Models\PharmacyUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;
use Zapmed\SparCore\Contracts\MessagingChannel;
use Zapmed\SparCore\Livewire\Admin\SparBroadcast;
use Zapmed\SparCore\Models\SparOrder;
use Zapmed\SparCore\Models\SparPatient;
use Zapmed\SparCore\Models\SparPharmacy;
use Zapmed\SparCore\Models\SparPharmacyGroup;
use Zapmed\SparCore\Services\MessagingDispatcher;
use Zapmed\SparCore\Services\SparOrderService;
use Zapmed\SparCore\Services\SparWinBackService;

/**
 * Every message the system sends must name its WhatsApp template, so that when
 * WhatsApp is switched on nothing quietly falls back to SMS. The template pack
 * for Craig (docs/whatsapp-templates-complete.md) must list the same keys.
 */
class SparWhatsAppWiringTest extends TestCase
{
    use RefreshDatabase;

    private const KEYS = [
        'onboarding_consent', 'onboarding_details', 'onboarding_reminder', 'monthly_collection',
        'renewal_due', 'missed_renewal', 'order_ready_collect', 'order_on_the_way',
        'new_message_from_pharmacy', 'staff_reminder', 'win_back', 'broadcast_announcement', 'otp_code',
    ];

    public function test_config_knows_every_template_key(): void
    {
        $this->assertEqualsCanonicalizing(self::KEYS, array_keys(config('spar.whatsapp.templates')));
    }

    public function test_the_template_pack_documents_every_key_with_its_button_and_samples(): void
    {
        $doc = file_get_contents(base_path('docs/whatsapp-templates-complete.md'));

        foreach (self::KEYS as $key) {
            $this->assertMatchesRegularExpression('/^### 2\.\d+ `' . $key . '`/m', $doc, "template pack is missing {$key}");
        }
        $this->assertSame(13, preg_match_all('/^### 2\.\d+ `/m', $doc), 'the pack lists exactly the keys the system uses');
    }

    public function test_every_template_key_used_in_code_is_a_known_key(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('../../packages/spar-core/src')));
        $used = [];

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                preg_match_all("/'template'\s*=>\s*'([a-z_]+)'/", file_get_contents($file->getPathname()), $m);
                $used = array_merge($used, $m[1]);
            }
        }

        $this->assertNotEmpty($used);
        foreach (array_unique($used) as $key) {
            $this->assertContains($key, self::KEYS, "send site uses unknown template key {$key}");
        }
    }

    public function test_every_templated_send_in_the_code_also_supplies_a_button_link(): void
    {
        // A template with a URL button fails at Meta unless the send passes a link.
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('../../packages/spar-core/src')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php' || str_contains($file->getPathname(), 'WhatsAppChannel')) {
                continue;
            }
            $code = file_get_contents($file->getPathname());
            if (preg_match("/'template'\s*=>\s*'[a-z_]+'/", $code)) {
                $this->assertMatchesRegularExpression("/'button_link'|'link'\s*=>\s*(\\\$|\S*[Ll]ink|\\\$this->)/", $code, basename($file->getPathname()) . ' sends a template with no link');
            }
        }
    }

    // ---- behaviour at the send sites -------------------------------------------

    private function messageSpy(): object
    {
        $spy = new class implements MessagingChannel {
            public array $sent = [];
            public function key(): string { return 'inapp'; }
            public function canReach(SparPatient $patient): bool { return true; }
            public function send(SparPatient $patient, array $payload): bool { $this->sent[] = $payload; return true; }
        };
        config(['spar.channels' => ['inapp']]);
        app()->bind(MessagingDispatcher::class, fn () => new MessagingDispatcher(['inapp' => $spy]));

        return $spy;
    }

    private function consented(?SparPharmacy $store = null): SparPatient
    {
        $group = SparPharmacyGroup::create(['name' => 'G']);
        $store ??= SparPharmacy::create(['group_id' => $group->id, 'name' => 'SPAR Wapadrand', 'spar_store_id' => 'A', 'is_active' => true]);

        return SparPatient::create([
            'spar_pharmacy_id' => $store->id, 'profile_code' => '777001', 'dependent_code' => '00',
            'first_name' => 'Anna', 'last_name' => 'Testerson', 'cellphone' => '0821234567',
            'is_primary_member' => true, 'is_active' => true, 'consent_status' => 'opted_in', 'onboarding_status' => 'active',
        ]);
    }

    public function test_win_back_names_its_template_and_never_leaks_a_long_text_into_one_line(): void
    {
        $spy = $this->messageSpy();
        $p = $this->consented();

        app(SparWinBackService::class)->sendWinBack($p, "Line one\n\nLine two   with   gaps");

        $payload = $spy->sent[0];
        $this->assertSame('win_back', $payload['template']);
        $this->assertSame(['Anna', 'SPAR Wapadrand', "Line one\n\nLine two   with   gaps"], $payload['vars']);
        $this->assertStringContainsString('/track/' . $p->id, $payload['button_link']);
        $this->assertNull($payload['link'], 'the SMS text carries no link');
    }

    public function test_order_ready_and_on_the_way_use_their_own_templates(): void
    {
        $spy = $this->messageSpy();
        $p = $this->consented();

        foreach (['collection' => 'order_ready_collect', 'delivery' => 'order_on_the_way'] as $type => $template) {
            $order = SparOrder::create([
                'spar_patient_id' => $p->id, 'spar_pharmacy_id' => $p->spar_pharmacy_id,
                'type' => $type, 'fulfilment_mode' => $type === 'delivery' ? SparOrder::MODE_DELIVER_PAY_NOW : SparOrder::MODE_COLLECT_PAY_STORE,
                'status' => 'preparing', 'payment_status' => 'pay_at_store',
            ]);

            app(SparOrderService::class)->markReady($order);

            $payload = end($spy->sent);
            $this->assertSame($template, $payload['template']);
            $this->assertSame('Anna', $payload['vars'][0]);
            $this->assertSame($order->reference, $payload['vars'][1]);
            $this->assertSame('SPAR Wapadrand', $payload['vars'][2]);
            $this->assertNull($payload['link']);
            $this->assertStringContainsString('signature=', $payload['button_link']);
        }
    }

    public function test_broadcast_sends_the_staff_text_as_the_template_variable(): void
    {
        $spy = $this->messageSpy();
        $p = $this->consented();
        $this->actingAs(PharmacyUser::create([
            'name' => 'Admin', 'email' => 'a@t.test', 'password' => Hash::make('x'),
            'role' => 'super_admin', 'is_active' => true,
        ]));

        Livewire::test(SparBroadcast::class)
            ->set('subject', 'Closed Friday')->set('body', 'We are closed on Friday.')->call('send');

        $payload = $spy->sent[0];
        $this->assertSame('broadcast_announcement', $payload['template']);
        $this->assertSame(['Anna', 'SPAR Wapadrand', 'We are closed on Friday.'], $payload['vars']);
    }

    public function test_the_whatsapp_channel_cleans_template_variables_and_uses_the_button_link(): void
    {
        config([
            'spar.whatsapp.enabled' => true, 'spar.whatsapp.driver' => 'cloud_api',
            'spar.whatsapp.phone_number_id' => '1', 'spar.whatsapp.token' => 't',
            'spar.whatsapp.templates.win_back' => 'win_back',
        ]);
        \Illuminate\Support\Facades\Http::fake(['graph.facebook.com/*' => \Illuminate\Support\Facades\Http::response(['messages' => [['id' => 'x']]], 200)]);
        $p = $this->consented();

        $sent = app(\Zapmed\SparCore\Services\Channels\WhatsAppChannel::class)->send($p, [
            'template' => 'win_back', 'vars' => ['Anna', 'SPAR Wapadrand', "Line one\n\n  Line   two"],
            'link' => null, 'button_link' => 'https://spar.example.test/track/9?signature=abc',
        ]);

        $this->assertTrue($sent);
        \Illuminate\Support\Facades\Http::assertSent(function ($request) {
            $components = $request['template']['components'];
            $body = collect($components)->firstWhere('type', 'body');
            $button = collect($components)->firstWhere('type', 'button');

            return $body['parameters'][2]['text'] === 'Line one Line two'
                && str_contains($button['parameters'][0]['text'], 'track/9?signature=abc');
        });
    }
}
