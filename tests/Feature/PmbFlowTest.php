<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\EditLead;
use App\Filament\Resources\Leads\RelationManagers\ConversationRelationManager;
use App\Models\EventInvitation;
use App\Models\Lead;
use App\Models\QuickReply;
use App\Models\ScheduledMessage;
use App\Models\SchoolEvent;
use App\Models\User;
use App\Models\WhatsappEvent;
use App\Services\MessageDispatcher;
use App\Services\NurtureScheduler;
use App\Services\WhatsAppSettings;
use App\Support\SchoolYear;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\QuickReplySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Alur PMB sesuai strategi: persetujuan, status funnel, HADIR, percakapan & balasan cepat. */
class PmbFlowTest extends TestCase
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
        $this->seed([MessageTemplateSeeder::class, QuickReplySeeder::class]);
    }

    protected function formData(array $overrides = []): array
    {
        return $overrides + [
            'parent_name' => 'Ibu Sari',
            'whatsapp' => '0812-3456-7890',
            'levels' => ['SMP'],
            'school_year' => array_key_first(SchoolYear::options()),
            'privacy_accepted' => '1',
        ];
    }

    protected function lead(array $attributes = []): Lead
    {
        return Lead::create($attributes + [
            'parent_name' => 'Ibu Sari', 'whatsapp' => '6281234567890', 'levels' => ['SMP'],
            'school_year' => '2027-2028', 'consent_whatsapp' => true, 'status' => 'baru',
        ]);
    }

    protected function incoming(string $text, string $id = 'wamid.in1'): void
    {
        $this->postJson('/webhook/whatsapp', ['entry' => [['changes' => [['value' => [
            'messages' => [['id' => $id, 'from' => '6281234567890', 'type' => 'text', 'text' => ['body' => $text]]],
        ]]]]]])->assertOk();
    }

    public function test_one_consent_checkbox_covers_privacy_and_whatsapp(): void
    {
        $this->post('/', $this->formData(['privacy_accepted' => null]))->assertSessionHasErrors('privacy_accepted');
        $this->assertDatabaseCount('leads', 0);

        $this->post('/', $this->formData())->assertRedirect(route('lead.thanks'));

        $lead = Lead::sole();
        $this->assertTrue($lead->consent_whatsapp);
        $this->assertNotNull($lead->consent_at);
        $this->assertNotNull($lead->privacy_accepted_at);
    }

    public function test_event_interest_makes_lead_interested_otherwise_segment_d(): void
    {
        $this->post('/', $this->formData(['interest_open_house' => '1']));
        $this->post('/', $this->formData(['whatsapp' => '0813-1111-2222', 'parent_name' => 'Pak Budi']));

        $interested = Lead::where('whatsapp', '6281234567890')->sole();
        $this->assertSame('tertarik', $interested->status);
        $this->assertSame('B', $interested->segment());
        $this->assertDatabaseHas('lead_status_changes', [
            'lead_id' => $interested->id, 'from' => null, 'to' => 'tertarik', 'reason' => 'Mencentang minat Open House / KK Fair',
        ]);

        $cold = Lead::where('whatsapp', '6281311112222')->sole();
        $this->assertSame('baru', $cold->status);
        $this->assertSame('D', $cold->segment());
        $this->assertSame([$cold->id], Lead::query()->inSegment('D')->pluck('id')->all());
    }

    public function test_status_history_records_who_changed_it(): void
    {
        $lead = $this->lead();
        $admin = User::factory()->create(['name' => 'Tim PMB']);

        $lead->advanceStatus('dihubungi', 'Pesan WhatsApp pertama terkirim');
        $this->actingAs($admin);
        $lead->update(['status' => 'diterima']);
        $lead->advanceStatus('konsultasi'); // tidak boleh mundur

        $this->assertSame('diterima', $lead->fresh()->status);
        $this->assertSame(
            [[null, 'baru', null], ['baru', 'dihubungi', null], ['dihubungi', 'diterima', $admin->id]],
            $lead->statusChanges()->reorder('id')->get()->map(fn ($c) => [$c->from, $c->to, $c->user_id])->all(),
        );
    }

    public function test_hadir_reply_confirms_nearest_invitation_and_replies(): void
    {
        $lead = $this->lead(['status' => 'dihubungi']);
        $past = SchoolEvent::create(['name' => 'Open House lama', 'type' => 'open_house', 'starts_at' => now()->subWeek()]);
        $next = SchoolEvent::create(['name' => 'Open House SMP', 'type' => 'open_house', 'starts_at' => now()->addDays(5), 'location' => 'Aula']);
        EventInvitation::create(['event_id' => $past->id, 'lead_id' => $lead->id, 'status' => 'diundang', 'invited_at' => now()]);
        $invitation = EventInvitation::create(['event_id' => $next->id, 'lead_id' => $lead->id, 'status' => 'diundang', 'invited_at' => now()]);

        $this->incoming('Hadir 🙏');
        $this->incoming('Hadir 🙏'); // Meta mengirim ulang webhook yang sama

        $this->assertSame('konfirmasi', $invitation->fresh()->status);
        $this->assertSame('tertarik', $lead->fresh()->status);
        $this->assertSame(1, WhatsappEvent::where('direction', 'in')->count());

        // Balasan otomatis nonaktif (bawaan): konfirmasi tetap tercatat, tanpa pesan balasan.
        $this->assertSame(0, WhatsappEvent::where('direction', 'out')->count());
        $this->assertSame(0, WhatsappEvent::query()->needsReply()->count());
        Http::assertNothingSent();
    }

    public function test_hadir_auto_reply_is_sent_when_auto_reply_is_on_even_in_simulation(): void
    {
        app(WhatsAppSettings::class)->save(['auto_reply' => true]);
        Http::fake(['*/messages' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
        $lead = $this->lead();
        $event = SchoolEvent::create(['name' => 'KK Fair 2027', 'type' => 'kk_fair', 'starts_at' => now()->addDays(3)]);
        EventInvitation::create(['event_id' => $event->id, 'lead_id' => $lead->id, 'status' => 'diundang', 'invited_at' => now()]);

        $this->incoming('HADIR');

        Http::assertSent(fn (Request $r) => $r['type'] === 'text' && str_contains($r['text']['body'], 'KK Fair 2027'));
        $this->assertDatabaseHas('whatsapp_events', ['direction' => 'out', 'status' => 'sent', 'wa_message_id' => 'wamid.out']);
    }

    public function test_per_level_events_invite_by_level_and_school_year(): void
    {
        $twoLevels = $this->lead(['levels' => ['KB-TK', 'SD-1'], 'interest_open_house' => true]);
        $nextYear = $this->lead(['whatsapp' => '6281200000002', 'levels' => ['SD-1'], 'school_year' => '2028-2029', 'interest_open_house' => true]);
        $otherLevel = $this->lead(['whatsapp' => '6281200000003', 'levels' => ['SMA'], 'interest_open_house' => true]);

        $day = now()->addDays(20);
        $kbTk = SchoolEvent::create(['name' => 'Open House KB-TK', 'type' => 'open_house', 'level' => 'KB-TK',
            'school_year' => '2027-2028', 'starts_at' => $day->copy()->setTime(9, 0), 'location' => 'Gedung TK']);
        $sd1 = SchoolEvent::create(['name' => 'Open House SD-1', 'type' => 'open_house', 'level' => 'SD-1',
            'school_year' => '2027-2028', 'starts_at' => $day->copy()->setTime(13, 0), 'location' => 'Gedung SD']);

        $scheduler = app(NurtureScheduler::class);
        $this->assertSame(1, $scheduler->inviteEligibleLeads($kbTk));
        $this->assertSame(1, $scheduler->inviteEligibleLeads($sd1));

        // Orang tua dua jenjang: satu undangan per acara jenjangnya.
        $this->assertEqualsCanonicalizing([$kbTk->id, $sd1->id], $twoLevels->invitations()->pluck('event_id')->all());
        $this->assertSame(0, $nextYear->invitations()->count());
        $this->assertSame(0, $otherLevel->invitations()->count());
    }

    public function test_same_day_events_are_merged_into_one_message_and_hadir_confirms_both(): void
    {
        $this->travelTo(now()->setTime(10, 0)); // dalam jam kirim
        $lead = $this->lead(['levels' => ['KB-TK', 'SD-2'], 'interest_open_house' => true]);
        $day = now()->addDays(20);
        $kbTk = SchoolEvent::create(['name' => 'Open House KB-TK', 'type' => 'open_house', 'level' => 'KB-TK',
            'school_year' => '2027-2028', 'starts_at' => $day->copy()->setTime(9, 0), 'location' => 'Gedung TK']);
        $sd2 = SchoolEvent::create(['name' => 'Open House SD-2', 'type' => 'open_house', 'level' => 'SD-2',
            'school_year' => '2027-2028', 'starts_at' => $day->copy()->setTime(13, 0), 'location' => 'Gedung SD']);
        $otherDay = SchoolEvent::create(['name' => 'Open House SD-2 Hari Lain', 'type' => 'open_house', 'level' => 'SD-2',
            'school_year' => '2027-2028', 'starts_at' => $day->copy()->addDays(3)->setTime(9, 0)]);

        $scheduler = app(NurtureScheduler::class);
        $scheduler->inviteEligibleLeads($kbTk);
        $scheduler->inviteEligibleLeads($sd2);
        $scheduler->inviteEligibleLeads($otherDay);

        // Undangan menunggu jeda penggabungan, lalu dikirim.
        $this->assertSame([], app(MessageDispatcher::class)->dispatchDue());
        $this->travel(16)->minutes();
        $summary = app(MessageDispatcher::class)->dispatchDue();

        $invites = $lead->scheduledMessages()->where('template_key', 'event_invite')->get()->keyBy('event_id');
        $sameDay = $invites->filter(fn ($m) => in_array($m->event_id, [$kbTk->id, $sd2->id], true));
        $this->assertEqualsCanonicalizing(['merged', 'simulated'], $sameDay->pluck('status')->all()); // 16 Jan: satu pesan
        $this->assertSame('simulated', $invites[$otherDay->id]->status); // tanggal lain: pesan sendiri
        $this->assertSame(['simulated' => 2], $summary);

        $primary = $sameDay->firstWhere('status', 'simulated');
        $this->assertSame([
            'Ibu Sari',
            'Open House KB-TK & Open House SD-2',
            $day->copy()->locale('id')->translatedFormat('l, j F Y').' · KB-TK pukul 09.00 WIB, SD-2 pukul 13.00 WIB',
            'KB-TK: Gedung TK · SD-2: Gedung SD',
        ], $primary->parameters);

        // Pengingat H-1 kedua acara juga tergabung.
        $this->travelTo($day->copy()->subDay()->setTime(9, 5));
        app(MessageDispatcher::class)->dispatchDue();
        $h1 = $lead->scheduledMessages()->where('template_key', 'reminder_h1')->whereIn('event_id', [$kbTk->id, $sd2->id])->pluck('status')->sort()->values()->all();
        $this->assertSame(['merged', 'simulated'], $h1);

        // Satu balasan HADIR mengonfirmasi kedua acara di tanggal itu, bukan acara di hari lain.
        $this->incoming('HADIR');
        $statuses = $lead->invitations()->pluck('status', 'event_id');
        $this->assertSame('konfirmasi', $statuses[$kbTk->id]);
        $this->assertSame('konfirmasi', $statuses[$sd2->id]);
        $this->assertSame('diundang', $statuses[$otherDay->id]);
    }

    public function test_h7_reminder_is_skipped_when_more_than_a_day_late(): void
    {
        $lead = $this->lead(['interest_open_house' => true]);
        $event = SchoolEvent::create(['name' => 'Open House', 'type' => 'open_house', 'starts_at' => now()->addDays(4)]);
        $late = ScheduledMessage::create(['lead_id' => $lead->id, 'event_id' => $event->id, 'template_key' => 'reminder_h7', 'scheduled_at' => now()->subDays(2), 'status' => 'pending']);
        $onTime = ScheduledMessage::create(['lead_id' => $lead->id, 'event_id' => $event->id, 'template_key' => 'reminder_h1', 'scheduled_at' => now()->subDays(2), 'status' => 'pending']);

        $dispatcher = app(MessageDispatcher::class);

        $this->assertSame('skipped', $dispatcher->dispatchOne($late));
        $this->assertSame('simulated', $dispatcher->dispatchOne($onTime));
    }

    public function test_quick_reply_is_rendered_sent_and_advances_status(): void
    {
        Http::fake(['*/messages' => Http::response(['messages' => [['id' => 'wamid.qr']]])]);
        $this->actingAs(User::factory()->create());
        $lead = $this->lead(['status' => 'hadir_acara']);
        WhatsappEvent::create(['lead_id' => $lead->id, 'direction' => 'in', 'from' => $lead->whatsapp, 'type' => 'text', 'body' => 'Mau konsultasi']);
        $quickReply = QuickReply::where('title', 'Ajak konsultasi PMB')->sole();

        $text = $quickReply->render($lead);
        $this->assertStringContainsString('Ibu Sari', $text);
        $this->assertStringContainsString('SMP', $text);
        $this->assertStringNotContainsString('{', $text);

        Livewire::test(ConversationRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => EditLead::class])
            ->assertSee('Mau konsultasi')
            ->callTableAction('reply', data: ['quick_reply_id' => $quickReply->id, 'text' => $text])
            ->assertHasNoTableActionErrors();

        Http::assertSent(fn (Request $r) => $r['to'] === '6281234567890' && $r['text']['body'] === $text);
        $this->assertSame('konsultasi', $lead->fresh()->status);
        $this->assertDatabaseHas('lead_status_changes', ['lead_id' => $lead->id, 'to' => 'konsultasi', 'reason' => 'Balasan cepat: Ajak konsultasi PMB']);
    }

    public function test_reply_is_disabled_outside_the_24_hour_window(): void
    {
        $this->actingAs(User::factory()->create());
        $lead = $this->lead();
        $old = WhatsappEvent::create(['direction' => 'in', 'from' => $lead->whatsapp, 'type' => 'text', 'body' => 'Halo']);
        $old->forceFill(['created_at' => now()->subDays(2)])->save();

        Livewire::test(ConversationRelationManager::class, ['ownerRecord' => $lead, 'pageClass' => EditLead::class])
            ->assertTableActionDisabled('reply');
    }

    public function test_messages_received_before_the_lead_existed_are_linked(): void
    {
        WhatsappEvent::create(['direction' => 'in', 'from' => '6281234567890', 'type' => 'text', 'body' => 'Info PMB?']);

        $lead = $this->lead();

        $this->assertSame(1, $lead->whatsappEvents()->count());
    }

    public function test_thank_you_button_uses_connected_number(): void
    {
        $this->post('/', $this->formData());
        $this->get('/terima-kasih')->assertSee('wa.me/'.config('crm.school_whatsapp'), false);

        app(WhatsAppSettings::class)->rememberDisplayNumber('+62 811-1692-232');

        $this->get('/terima-kasih')->assertSee('wa.me/628111692232', false);
    }
}
