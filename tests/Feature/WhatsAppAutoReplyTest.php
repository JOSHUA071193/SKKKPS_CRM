<?php

namespace Tests\Feature;

use App\Filament\Pages\WhatsAppInbox;
use App\Models\Lead;
use App\Models\QuickReply;
use App\Models\User;
use App\Models\WhatsappEvent;
use App\Services\WhatsAppSettings;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\QuickReplySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Menu tombol pilihan, kata kunci balasan cepat, dan daftar "Belum dibalas". */
class WhatsAppAutoReplyTest extends TestCase
{
    use RefreshDatabase;

    protected int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'crm.whatsapp.dry_run' => true, // balasan otomatis tetap jalan di mode simulasi
            'crm.whatsapp.auto_reply' => true,
            'crm.whatsapp.service_hours' => 'Senin–Jumat 08.00–16.00',
            'crm.whatsapp.phone_number_id' => '111',
            'crm.whatsapp.access_token' => 'env-token',
            'crm.whatsapp.app_secret' => null,
        ]);

        Http::preventStrayRequests();
        Http::fake(['*/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out'.(++$this->sequence)]]])]);
        $this->seed([MessageTemplateSeeder::class, QuickReplySeeder::class]);
    }

    protected function lead(): Lead
    {
        return Lead::create([
            'parent_name' => 'Ibu Sari', 'whatsapp' => '6281234567890', 'levels' => ['SMP'],
            'school_year' => '2027-2028', 'consent_whatsapp' => true, 'status' => 'baru',
        ]);
    }

    /** @param  array<string, mixed>  $message */
    protected function receive(array $message, string $from = '6281234567890'): WhatsappEvent
    {
        $id = 'wamid.in'.(++$this->sequence);

        $this->postJson('/webhook/whatsapp', ['entry' => [['changes' => [['value' => [
            'messages' => [$message + ['id' => $id, 'from' => $from]],
        ]]]]]])->assertOk();

        return WhatsappEvent::where('wa_message_id', $id)->sole();
    }

    protected function text(string $body, string $from = '6281234567890'): WhatsappEvent
    {
        return $this->receive(['type' => 'text', 'text' => ['body' => $body]], $from);
    }

    protected function choose(string $rowId, string $title = 'Pilihan'): WhatsappEvent
    {
        return $this->receive(['type' => 'interactive', 'interactive' => [
            'type' => 'list_reply', 'list_reply' => ['id' => $rowId, 'title' => $title],
        ]]);
    }

    /** @return array<int, Request> */
    protected function sent(string $type): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])->filter(fn (Request $r) => $r['type'] === $type)->values()->all();
    }

    public function test_free_text_gets_menu_once_a_day_and_waits_for_staff(): void
    {
        $this->lead();

        $first = $this->text('Selamat siang, mau tanya biaya SMP berapa ya?');
        $this->text('Halo?');

        $this->assertSame('pertanyaan', $first->fresh()->attention);
        $menus = $this->sent('interactive');
        $this->assertCount(1, $menus);

        $rows = $menus[0]['interactive']['action']['sections'][0]['rows'];
        // Balasan yang masih berisi [ … ] (Info penerimaan, Syarat) tidak tampil di menu.
        $this->assertSame(['Konsultasi PMB', 'School tour', 'Daftar online', 'Chat dengan admin'], array_column($rows, 'title'));
        $this->assertStringContainsString('Halo Bapak/Ibu Ibu Sari', $menus[0]['interactive']['body']['text']);
        $this->assertSame(2, WhatsappEvent::query()->needsReply()->count());
    }

    public function test_choosing_a_menu_item_sends_the_quick_reply_and_advances_status(): void
    {
        $lead = $this->lead();
        $reply = QuickReply::where('keyword', 'KONSULTASI')->sole();

        $choice = $this->choose('qr:'.$reply->id, 'Konsultasi PMB');

        $this->assertNull($choice->fresh()->attention);
        $texts = $this->sent('text');
        $this->assertCount(1, $texts);
        $this->assertStringContainsString('Senin–Jumat 08.00–16.00', $texts[0]['text']['body']);
        $this->assertSame('konsultasi', $lead->fresh()->status);
        $this->assertSame('Konsultasi PMB', $choice->body);
    }

    public function test_chat_with_admin_is_acknowledged_and_listed_for_staff(): void
    {
        $this->lead();

        $choice = $this->choose('admin', 'Chat dengan admin');
        $this->text('Apakah ada beasiswa untuk anak kedua?');

        $this->assertSame('minta_admin', $choice->fresh()->attention);
        $this->assertStringContainsString('jam layanan (Senin–Jumat 08.00–16.00)', $this->sent('text')[0]['text']['body']);
        // Sedang menunggu admin: tidak dikirimi menu lagi.
        $this->assertCount(0, $this->sent('interactive'));
        $this->assertSame(2, WhatsappEvent::query()->needsReply()->count());
    }

    public function test_keywords_answer_only_complete_quick_replies(): void
    {
        $this->lead();

        $incomplete = $this->text('syarat');
        $complete = $this->text('Daftar!');

        $this->assertSame('pertanyaan', $incomplete->fresh()->attention);
        $this->assertNull($complete->fresh()->attention);
        $texts = $this->sent('text');
        $this->assertCount(1, $texts);
        $this->assertStringContainsString(config('crm.pmb_url'), $texts[0]['text']['body']);
    }

    public function test_menu_keyword_and_unknown_numbers(): void
    {
        $this->text('Halo, saya lihat brosur KK Cup', '6289999999999');

        $menu = $this->sent('interactive')[0];
        $this->assertSame('6289999999999', $menu['to']);
        $this->assertStringStartsWith('Halo Bapak/Ibu, terima kasih', $menu['interactive']['body']['text']);

        $this->text('menu', '6289999999999');
        $this->assertCount(2, $this->sent('interactive'));
    }

    public function test_nothing_is_sent_when_auto_reply_is_off(): void
    {
        app(WhatsAppSettings::class)->save(['auto_reply' => false]);
        $this->lead();

        $message = $this->text('DAFTAR');

        Http::assertNothingSent();
        $this->assertSame('pertanyaan', $message->fresh()->attention);
    }

    public function test_staff_reply_from_inbox_resolves_and_blocks_unfilled_text(): void
    {
        $this->actingAs(User::factory()->create());
        $this->lead();
        $question = $this->text('Biaya uang pangkal berapa?');
        $this->assertSame('1', WhatsAppInbox::getNavigationBadge());

        Livewire::test(WhatsAppInbox::class)
            ->assertCanSeeTableRecords([$question])
            ->callTableAction('reply', $question, ['text' => 'Uang pangkal: [isi biaya]'])
            ->assertHasTableActionErrors(['text']);
        Http::assertNotSent(fn (Request $r) => $r['type'] === 'text');

        Livewire::test(WhatsAppInbox::class)
            ->callTableAction('reply', $question, ['text' => 'Uang pangkal SMP Rp10 juta, bisa dicicil.'])
            ->assertHasNoTableActionErrors()
            ->assertCanNotSeeTableRecords([$question]);

        Http::assertSent(fn (Request $r) => $r['type'] === 'text' && $r['text']['body'] === 'Uang pangkal SMP Rp10 juta, bisa dicicil.');
        $this->assertNull(WhatsAppInbox::getNavigationBadge());
    }

    public function test_school_year_is_written_with_a_slash(): void
    {
        $reply = new QuickReply(['body' => 'Tahun ajaran {tahun_ajaran}']);

        $this->assertSame('Tahun ajaran 2027/2028', $reply->render($this->lead()));
    }
}
