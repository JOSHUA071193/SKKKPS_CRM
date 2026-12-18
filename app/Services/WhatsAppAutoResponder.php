<?php

namespace App\Services;

use App\Models\EventInvitation;
use App\Models\Lead;
use App\Models\QuickReply;
use App\Models\WhatsappEvent;

/**
 * Menanggapi pesan masuk WhatsApp, berurutan:
 *  1. pilihan dari menu tombol (balasan cepat / "Chat dengan admin")
 *  2. HADIR  → konfirmasi undangan acara terdekat
 *  3. STOP   → berhenti menerima pesan
 *  4. MENU   → kirim menu pilihan lagi
 *  5. kata kunci balasan cepat (SYARAT, DAFTAR, ...)
 *  6. lainnya → masuk daftar "Belum dibalas" + menu pilihan (maks. sekali per 24 jam)
 *
 * Pesan yang tidak bisa dijawab otomatis selalu ditandai untuk ditangani staf.
 */
class WhatsAppAutoResponder
{
    public function __construct(
        protected WhatsAppConversation $conversation,
        protected NurtureScheduler $scheduler,
    ) {}

    /** @param  array<string, mixed>  $message  pesan mentah dari webhook */
    public function handle(WhatsappEvent $incoming, ?Lead $lead, array $message): void
    {
        $from = $incoming->from;

        if (blank($from)) {
            return;
        }

        $choice = $message['interactive']['list_reply']['id'] ?? $message['interactive']['button_reply']['id'] ?? null;
        $keyword = QuickReply::normalizeKeyword((string) $incoming->body);

        // 1. Pilihan menu
        if ($choice === WhatsAppConversation::ADMIN_ROW) {
            $this->flag($incoming, 'minta_admin');
            $this->conversation->autoReplyText($from, QuickReply::fillPlaceholders(config('crm.whatsapp.menu.admin_ack'), $lead), $lead);

            return;
        }

        if ($choice !== null && str_starts_with($choice, WhatsAppConversation::QUICK_REPLY_ROW)) {
            $reply = QuickReply::query()->where('is_active', true)->find(substr($choice, strlen(WhatsAppConversation::QUICK_REPLY_ROW)));
            $this->answeredOrFlag($incoming, $reply ? $this->conversation->autoReplyQuick($reply, $from, $lead) : null);

            return;
        }

        // 2. HADIR
        if ($lead && in_array($keyword, config('crm.whatsapp.confirm_keywords'), true) && $this->confirmAttendance($from)) {
            return;
        }

        // 3. STOP (berlaku untuk semua lead dengan nomor ini, mis. kakak-adik)
        if (in_array($keyword, config('crm.whatsapp.opt_out_keywords'), true)) {
            Lead::query()->where('whatsapp', $from)->get()->each(function (Lead $l) {
                $l->forceFill(['opted_out_at' => now()])->save();
                $this->scheduler->cancelPendingFor($l, 'Orang tua meminta berhenti (balasan STOP).');
            });

            return;
        }

        // 4. MENU
        if (in_array($keyword, config('crm.whatsapp.menu_keywords'), true)) {
            $this->answeredOrFlag($incoming, $this->conversation->sendMenu($from, $lead));

            return;
        }

        // 5. Kata kunci balasan cepat
        if ($reply = QuickReply::findByKeyword($incoming->body)) {
            $this->answeredOrFlag($incoming, $this->conversation->autoReplyQuick($reply, $from, $lead));

            return;
        }

        // 6. Pertanyaan bebas → staf. Tawarkan menu, kecuali orang tua sedang menunggu admin.
        $this->flag($incoming, 'pertanyaan');

        if (! $this->conversation->waitingForAdmin($from) && ! $this->conversation->menuSentRecently($from)) {
            $this->conversation->sendMenu($from, $lead);
        }
    }

    /** Tidak terjawab otomatis (nonaktif, belum lengkap, atau gagal kirim) → tandai untuk staf. */
    protected function answeredOrFlag(WhatsappEvent $incoming, ?WhatsappEvent $reply): void
    {
        if ($reply?->status !== 'sent') {
            $this->flag($incoming, 'pertanyaan');
        }
    }

    protected function flag(WhatsappEvent $incoming, string $attention): void
    {
        $incoming->update(['attention' => $attention, 'resolved_at' => null]);
    }

    /**
     * Balasan HADIR: undangan acara terdekat yang belum lewat → "Konfirmasi hadir",
     * lead naik ke "Tertarik", lalu kirim balasan konfirmasi.
     *
     * @return bool false bila tidak ada undangan aktif (pesan diteruskan ke staf)
     */
    protected function confirmAttendance(string $from): bool
    {
        $invitation = EventInvitation::query()
            ->with(['event', 'lead'])
            ->whereIn('lead_id', Lead::query()->where('whatsapp', $from)->select('id'))
            ->whereIn('status', ['diundang', 'konfirmasi'])
            ->whereHas('event', fn ($q) => $q->where('starts_at', '>=', now()->startOfDay()))
            ->get()
            ->sortBy(fn (EventInvitation $i) => $i->event->starts_at)
            ->first();

        if (! $invitation) {
            return false;
        }

        $alreadyConfirmed = $invitation->status === 'konfirmasi';
        $invitation->update(['status' => 'konfirmasi']);
        $invitation->lead->advanceStatus('tertarik', 'Membalas HADIR untuk '.$invitation->event->name);

        if (! $alreadyConfirmed) {
            $event = $invitation->event;
            $text = 'Terima kasih Bapak/Ibu '.$invitation->lead->parent_name.', konfirmasi kehadiran Anda di '
                .$event->name.' sudah kami catat.'
                ."\n🗓 ".$event->formattedSchedule()
                ."\n📍 ".($event->location ?: config('crm.school_name'))
                ."\n\nSampai jumpa! Kami akan mengirim pengingat menjelang acara.";

            $this->conversation->autoReplyText($from, $text, $invitation->lead);
        }

        return true;
    }
}
