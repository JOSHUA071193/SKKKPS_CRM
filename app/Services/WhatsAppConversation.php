<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\QuickReply;
use App\Models\WhatsappEvent;
use Closure;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Pesan di luar antrian template: balasan admin, balasan cepat, menu tombol pilihan,
 * dan balasan otomatis. Setiap pesan dicatat di whatsapp_events supaya tampil di riwayat chat.
 *
 * WhatsApp hanya mengizinkan pesan ini dalam 24 jam sejak pesan terakhir dari orang tua;
 * di luar itu harus memakai template yang disetujui Meta.
 */
class WhatsAppConversation
{
    public const WINDOW_HOURS = 24;

    public const ADMIN_ROW = 'admin';

    public const QUICK_REPLY_ROW = 'qr:';

    public function __construct(
        protected WhatsAppClient $client,
        protected WhatsAppSettings $settings,
    ) {}

    /** Waktu pesan terakhir dari nomor ini (null = belum pernah mengirim pesan). */
    public function lastIncomingAt(string $number): ?Carbon
    {
        $at = WhatsappEvent::query()
            ->where('direction', 'in')
            ->where('from', $number)
            ->max('created_at');

        return $at ? Carbon::parse($at) : null;
    }

    /** Batas akhir jendela 24 jam (null = jendela tertutup). */
    public function windowClosesAt(string $number): ?Carbon
    {
        $closes = $this->lastIncomingAt($number)?->addHours(self::WINDOW_HOURS);

        return $closes?->isFuture() ? $closes : null;
    }

    /** Balasan dari staf: selalu dikirim, dan menandai pesan "Belum dibalas" dari nomor ini selesai. */
    public function sendText(string $to, string $body, ?Lead $lead = null): WhatsappEvent
    {
        $event = $this->record($to, 'text', $body, fn () => $this->client->sendText($to, $body), $lead);

        if ($event->status === 'sent') {
            $this->markResolved($to);
        }

        return $event;
    }

    /** Balasan otomatis (null = balasan otomatis nonaktif, tidak dikirim). */
    public function autoReplyText(string $to, string $body, ?Lead $lead = null): ?WhatsappEvent
    {
        if (! $this->settings->isAutoReply()) {
            return null;
        }

        return $this->record($to, 'text', $body, fn () => $this->client->sendText($to, $body), $lead);
    }

    /**
     * Kirim balasan cepat otomatis. Tidak dikirim bila masih ada bagian [ … ] yang belum dilengkapi.
     */
    public function autoReplyQuick(QuickReply $reply, string $to, ?Lead $lead = null): ?WhatsappEvent
    {
        if ($reply->isIncomplete()) {
            return null;
        }

        $event = $this->autoReplyText($to, $reply->render($lead), $lead);

        if ($event?->status === 'sent' && $lead && $reply->set_status) {
            $lead->advanceStatus($reply->set_status, 'Memilih "'.$reply->menuLabel().'" di menu WhatsApp');
        }

        return $event;
    }

    /** Menu tombol pilihan: balasan cepat yang lengkap + "Chat dengan admin". */
    public function sendMenu(string $to, ?Lead $lead = null): ?WhatsappEvent
    {
        if (! $this->settings->isAutoReply()) {
            return null;
        }

        $menu = config('crm.whatsapp.menu');
        $replies = QuickReply::forMenu();

        $rows = $replies->map(fn (QuickReply $reply) => [
            'id' => self::QUICK_REPLY_ROW.$reply->id,
            'title' => $reply->menuLabel(),
            'description' => $reply->menu_description,
        ])->all();
        $rows[] = ['id' => self::ADMIN_ROW, 'title' => $menu['admin_title'], 'description' => $menu['admin_description']];

        $body = QuickReply::fillPlaceholders($menu['body'], $lead);
        $summary = $body."\n\n[Pilihan: ".collect($rows)->pluck('title')->implode(' · ').']';

        return $this->record(
            $to,
            'menu',
            $summary,
            fn () => $this->client->sendList($to, $body, $menu['button'], $menu['section'], $rows, $menu['footer']),
            $lead,
        );
    }

    /** Menu sudah dikirim ke nomor ini dalam 24 jam terakhir. */
    public function menuSentRecently(string $number): bool
    {
        return WhatsappEvent::query()
            ->where('direction', 'out')
            ->where('to', $number)
            ->where('type', 'menu')
            ->whereIn('status', ['sent', 'delivered', 'read'])
            ->where('created_at', '>=', now()->subHours(self::WINDOW_HOURS))
            ->exists();
    }

    /** Orang tua sedang menunggu balasan staf (memilih "Chat dengan admin" dalam 24 jam terakhir). */
    public function waitingForAdmin(string $number): bool
    {
        return WhatsappEvent::query()
            ->where('direction', 'in')
            ->where('from', $number)
            ->where('attention', 'minta_admin')
            ->whereNull('resolved_at')
            ->where('created_at', '>=', now()->subHours(self::WINDOW_HOURS))
            ->exists();
    }

    /** Tandai semua pesan "Belum dibalas" dari nomor ini sudah ditangani. */
    public function markResolved(string $number): int
    {
        return WhatsappEvent::query()
            ->where('direction', 'in')
            ->where('from', $number)
            ->whereNotNull('attention')
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);
    }

    /**
     * Jalankan pengiriman lalu catat hasilnya (terkirim / gagal).
     *
     * @param  Closure(): string  $send  mengembalikan wamid
     */
    public function record(string $to, string $type, string $body, Closure $send, ?Lead $lead = null): WhatsappEvent
    {
        $id = $error = null;

        try {
            $id = $send();
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }

        $lead ??= Lead::query()->where('whatsapp', $to)->latest('id')->first();

        if ($lead && $error === null) {
            $lead->forceFill(['last_contacted_at' => now()])->save();
        }

        return WhatsappEvent::create([
            'lead_id' => $lead?->id,
            'direction' => 'out',
            'wa_message_id' => $id,
            'to' => $to,
            'type' => $type,
            'status' => $error === null ? 'sent' : 'failed',
            'body' => $body,
            'error' => $error,
        ]);
    }
}
