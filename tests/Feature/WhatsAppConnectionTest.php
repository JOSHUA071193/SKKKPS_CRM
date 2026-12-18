<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppConnection;
use App\Models\Lead;
use App\Models\ScheduledMessage;
use App\Models\Setting;
use App\Models\User;
use App\Models\WhatsappEvent;
use App\Services\MessageDispatcher;
use App\Services\WhatsAppSettings;
use Database\Seeders\MessageTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsAppConnectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'crm.whatsapp.dry_run' => true,
            'crm.whatsapp.phone_number_id' => '111',
            'crm.whatsapp.access_token' => 'env-token',
            'crm.whatsapp.app_secret' => null,
        ]);

        Http::preventStrayRequests();
        $this->seed(MessageTemplateSeeder::class);
        $this->actingAs(User::factory()->create());
    }

    protected function lead(array $attributes = []): Lead
    {
        return Lead::create($attributes + [
            'parent_name' => 'Ibu Sari', 'whatsapp' => '6281234567890', 'levels' => ['SMP'],
            'consent_whatsapp' => true, 'status' => 'baru',
        ]);
    }

    protected function fakeMeta(bool $tokenValid = true): void
    {
        Http::fake([
            '*/debug_token*' => Http::response(['data' => ['expires_at' => 0]]),
            '*/messages' => Http::response(['messages' => [['id' => 'wamid.1']]]),
            '*' => $tokenValid
                ? Http::response(['display_phone_number' => '+1 555', 'verified_name' => 'Test Number'])
                : Http::response(['error' => ['code' => 190, 'message' => 'Session has expired']], 401),
        ]);
    }

    public function test_page_requires_login(): void
    {
        auth()->logout();

        $this->get('/admin/whatsapp')->assertRedirect('/admin/login');
    }

    public function test_page_renders_without_exposing_token(): void
    {
        $this->get('/admin/whatsapp')->assertOk()->assertSee('Koneksi WhatsApp')->assertDontSee('env-token');
    }

    public function test_test_send_is_delivered_even_in_dry_run_and_is_logged(): void
    {
        $this->fakeMeta();

        Livewire::test(WhatsAppConnection::class)
            ->callAction('testSend', ['to' => '0812-3456-7890', 'message' => 'hello_world'])
            ->assertHasNoActionErrors();

        Http::assertSent(fn (Request $r) => $r['to'] === '6281234567890' && $r['template']['name'] === 'hello_world');
        $this->assertDatabaseHas('whatsapp_events', ['to' => '6281234567890', 'status' => 'sent', 'wa_message_id' => 'wamid.1']);
    }

    public function test_crm_template_test_fills_all_variables(): void
    {
        $this->fakeMeta();

        Livewire::test(WhatsAppConnection::class)
            ->callAction('testSend', ['to' => '081234567890', 'message' => 'template:event_invite'])
            ->assertHasNoActionErrors();

        Http::assertSent(fn (Request $r) => count($r['template']['components'][0]['parameters']) === 4);
        $this->assertStringNotContainsString('{{', WhatsappEvent::sole()->body);
    }

    public function test_test_send_rejects_invalid_and_opted_out_numbers(): void
    {
        $this->lead(['opted_out_at' => now()]);

        foreach (['123', '081234567890'] as $to) {
            Livewire::test(WhatsAppConnection::class)
                ->callAction('testSend', ['to' => $to, 'message' => 'hello_world'])
                ->assertHasActionErrors(['to']);
        }

        Http::assertNothingSent();
    }

    public function test_failed_send_is_logged_with_hint(): void
    {
        Http::fake(['*' => Http::response(['error' => ['code' => 131030, 'message' => 'Not in allowed list']], 400)]);

        Livewire::test(WhatsAppConnection::class)
            ->callAction('testSend', ['to' => '081234567890', 'message' => 'hello_world']);

        $event = WhatsappEvent::sole();
        $this->assertSame('failed', $event->status);
        $this->assertStringContainsString('Manage phone number list', $event->error);
    }

    public function test_credentials_are_encrypted_and_override_env(): void
    {
        $this->fakeMeta();

        Livewire::test(WhatsAppConnection::class)
            ->callAction('credentials', ['phone_number_id' => '222', 'access_token' => 'panel-token'])
            ->assertHasNoActionErrors();

        $this->assertStringNotContainsString('panel-token', Setting::find('whatsapp.access_token')->value);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/222') && $r->hasHeader('Authorization', 'Bearer panel-token'));

        Livewire::test(WhatsAppConnection::class)->callAction('credentials', ['use_env' => true]);
        $this->assertSame('env-token', app(WhatsAppSettings::class)->get('access_token'));
    }

    public function test_live_mode_is_refused_when_token_is_invalid(): void
    {
        $this->fakeMeta(tokenValid: false);

        Livewire::test(WhatsAppConnection::class)->callAction('toggleMode');

        $this->assertFalse(app(WhatsAppSettings::class)->isLive());
    }

    public function test_toggle_controls_whether_lead_messages_are_sent(): void
    {
        $this->fakeMeta();
        $message = fn () => ScheduledMessage::create([
            'lead_id' => $this->lead()->id, 'template_key' => 'thank_you', 'scheduled_at' => now(), 'status' => 'pending',
        ]);

        $this->assertSame('simulated', app(MessageDispatcher::class)->dispatchOne($message()));
        Http::assertNothingSent();

        Livewire::test(WhatsAppConnection::class)->callAction('toggleMode');
        $this->assertSame('sent', app(MessageDispatcher::class)->dispatchOne($message()));

        Livewire::test(WhatsAppConnection::class)->callAction('toggleMode');
        $this->assertSame('simulated', app(MessageDispatcher::class)->dispatchOne($message()));
    }

    public function test_webhook_updates_test_message_status_without_going_backwards(): void
    {
        $event = WhatsappEvent::create(['direction' => 'out', 'wa_message_id' => 'wamid.9', 'to' => '6281234567890', 'status' => 'sent']);

        foreach (['read', 'delivered'] as $status) {
            $this->postJson('/webhook/whatsapp', ['entry' => [['changes' => [['value' => [
                'statuses' => [['id' => 'wamid.9', 'status' => $status, 'timestamp' => (string) time()]],
            ]]]]]])->assertOk();
        }

        $this->assertSame('read', $event->refresh()->status);
    }

    public function test_webhook_uses_app_secret_from_panel(): void
    {
        app(WhatsAppSettings::class)->save(['app_secret' => 's3cret']);
        $body = json_encode(['entry' => []]);

        $this->postJson('/webhook/whatsapp', ['entry' => []])->assertUnauthorized();
        $this->call('POST', '/webhook/whatsapp', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 's3cret'),
        ], content: $body)->assertOk();
    }

    public function test_admin_can_reply_to_incoming_message(): void
    {
        $this->fakeMeta();
        $incoming = WhatsappEvent::create(['direction' => 'in', 'from' => '6281234567890', 'type' => 'text', 'body' => 'Halo']);

        Livewire::test(WhatsAppConnection::class)
            ->callTableAction('reply', $incoming, ['text' => 'Halo juga'])
            ->assertHasNoTableActionErrors();

        Http::assertSent(fn (Request $r) => $r['type'] === 'text' && $r['text']['body'] === 'Halo juga' && $r['to'] === '6281234567890');
    }
}
