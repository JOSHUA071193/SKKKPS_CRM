<?php

namespace App\Services;

use App\Models\MessageTemplate;
use App\Models\ScheduledMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mengirim pesan antrian yang sudah jatuh tempo.
 */
class MessageDispatcher
{
    public function __construct(
        protected WhatsAppClient $client,
        protected WhatsAppSettings $settings,
    ) {}

    /** @return array<string, int> ringkasan hasil per status */
    public function dispatchDue(?int $limit = null): array
    {
        $cfg = config('crm.whatsapp');
        $limit ??= $cfg['batch_size'];
        $summary = [];

        $withinSendWindow = now()->hour >= $cfg['send_hour_start'] && now()->hour < $cfg['send_hour_end'];

        $messages = ScheduledMessage::query()
            ->with(['lead', 'event'])
            ->where('status', 'pending')
            ->where('scheduled_at', '<=', now())
            // Di luar jam kirim, hanya ucapan terima kasih H+0 yang tetap dikirim.
            ->when(! $withinSendWindow, fn ($q) => $q->where('template_key', 'thank_you'))
            ->orderBy('scheduled_at')
            ->limit($limit)
            ->get();

        foreach ($messages as $message) {
            // Bisa saja sudah ikut digabung ke pesan lain di putaran ini.
            if ($message->fresh()?->status !== 'pending') {
                continue;
            }

            $status = $this->dispatchOne($message);
            $summary[$status] = ($summary[$status] ?? 0) + 1;
        }

        return $summary;
    }

    /** Pesan acara yang boleh digabung bila acaranya sejenis & di tanggal yang sama. */
    public const MERGEABLE_KEYS = ['event_invite', 'reminder_h7', 'reminder_h1'];

    /**
     * Pesan lain (masih menunggu) untuk lead yang sama, jenis pesan yang sama, dan acara sejenis
     * di TANGGAL yang sama, mis. Open House KB-TK & Open House SD-2 pada 16 Januari.
     * Digabung jadi satu pesan WhatsApp supaya orang tua tidak menerima pesan beruntun.
     *
     * @return Collection<int, ScheduledMessage>
     */
    public function mergeableSiblings(ScheduledMessage $message): Collection
    {
        $event = $message->event;

        if (! $event || ! in_array($message->template_key, self::MERGEABLE_KEYS, true)) {
            return collect();
        }

        return ScheduledMessage::query()
            ->with('event')
            ->whereKeyNot($message->getKey())
            ->where('lead_id', $message->lead_id)
            ->where('template_key', $message->template_key)
            ->where('status', 'pending')
            ->whereHas('event', fn ($q) => $q
                ->where('type', $event->type)
                ->whereDate('starts_at', $event->starts_at->toDateString())
                ->where('starts_at', '>=', now()))
            ->get();
    }

    /** Status yang boleh dikirim ulang manual dari admin panel. */
    public const RESENDABLE_STATUSES = ['failed', 'skipped', 'cancelled', 'simulated'];

    /**
     * Kirim ulang pesan yang gagal / dilewati / dibatalkan / simulasi:
     * status dikembalikan ke "Menunggu", hitungan percobaan direset, lalu langsung dikirim.
     */
    public function resend(ScheduledMessage $message): string
    {
        if ($message->status !== 'pending') {
            $message->forceFill([
                'status' => 'pending',
                'attempts' => 0,
                'error' => null,
                'wa_message_id' => null,
                'sent_at' => null,
                'delivered_at' => null,
                'read_at' => null,
                'scheduled_at' => now(),
            ])->save();
        }

        return $this->dispatchOne($message);
    }

    public function dispatchOne(ScheduledMessage $message): string
    {
        $lead = $message->lead;

        if (! $lead || ! $lead->canReceiveMessages()) {
            return $this->finish($message, 'cancelled', 'Lead tidak bersedia / berhenti menerima pesan.');
        }

        $template = MessageTemplate::forKey($message->template_key);

        if (! $template || ! $template->is_active) {
            return $this->finish($message, 'skipped', 'Template tidak ada atau nonaktif.');
        }

        if ($message->event_id && ! $message->event) {
            return $this->finish($message, 'skipped', 'Acara sudah dihapus.');
        }

        // Tindak lanjut pasca acara hanya untuk yang hadir.
        if ($message->template_key === 'post_event') {
            $attended = $lead->invitations()
                ->where('event_id', $message->event_id)
                ->where('status', 'hadir')
                ->exists();

            if (! $attended) {
                return $this->finish($message, 'skipped', 'Lead tidak tercatat hadir di acara.');
            }
        }

        // Jangan kirim pengingat untuk acara yang sudah lewat.
        if (str_starts_with($message->template_key, 'reminder') && $message->event?->starts_at->isPast()) {
            return $this->finish($message, 'skipped', 'Acara sudah lewat.');
        }

        // Terlambat terlalu lama (mis. server mati beberapa hari) → isi pesan sudah tidak sesuai.
        // Kirim ulang manual dari admin tetap bisa (jadwalnya direset ke sekarang).
        $maxLateHours = config('crm.nurture.max_late_hours')[$message->template_key] ?? null;

        if ($maxLateHours !== null && $message->scheduled_at->lt(now()->subHours($maxLateHours))) {
            return $this->finish(
                $message,
                'skipped',
                "Terlambat lebih dari {$maxLateHours} jam dari jadwal ({$message->scheduled_at->format('d/m/Y H:i')}); pengingat berikutnya tetap dikirim.",
            );
        }

        // Acara sejenis di tanggal yang sama → satu pesan berisi semua acara.
        $siblings = $this->mergeableSiblings($message);
        $parameters = $siblings->isEmpty()
            ? TemplateParameters::for($message)
            : TemplateParameters::forEvents($message, $siblings->pluck('event')->push($message->event));
        $message->parameters = $parameters;
        $message->attempts++;

        if (! $this->settings->isLive()) {
            Log::info('[WA dry-run] '.$template->wa_template_name.' → '.$lead->whatsapp, $parameters);

            $message->sent_at = now();
            $lead->forceFill(['last_contacted_at' => now()])->save();
            $this->markMerged($siblings, $message);

            return $this->finish($message, 'simulated', $this->mergeNote($siblings));
        }

        try {
            $message->wa_message_id = $this->client->sendTemplate(
                $lead->whatsapp,
                $template->wa_template_name,
                $template->language,
                $parameters,
            );
            $message->sent_at = now();
            $lead->forceFill(['last_contacted_at' => now()])->save();

            if ($lead->status === 'baru') {
                $lead->advanceStatus('dihubungi', 'Pesan WhatsApp pertama terkirim');
            }

            $this->markMerged($siblings, $message);

            return $this->finish($message, 'sent', $this->mergeNote($siblings));
        } catch (Throwable $e) {
            Log::warning('[WA] Gagal kirim pesan #'.$message->id.': '.$e->getMessage());

            // Coba ulang di putaran berikutnya, maksimal 3 kali.
            if ($message->attempts < 3) {
                $message->error = $e->getMessage();
                $message->scheduled_at = now()->addMinutes(15);
                $message->save();

                return 'retry';
            }

            return $this->finish($message, 'failed', $e->getMessage());
        }
    }

    /** Pesan yang isinya sudah ikut terkirim di pesan gabungan: tidak dikirim lagi. */
    protected function markMerged(Collection $siblings, ScheduledMessage $primary): void
    {
        foreach ($siblings as $sibling) {
            $sibling->forceFill([
                'status' => 'merged',
                'sent_at' => $primary->sent_at,
                'parameters' => $primary->parameters,
                'error' => 'Digabung ke pesan #'.$primary->id.' ('.$primary->event?->name.').',
            ])->save();
        }
    }

    /** Keterangan di pesan utama, mis. "Pesan gabungan, juga berisi: Open House SD-2." */
    protected function mergeNote(Collection $siblings): ?string
    {
        return $siblings->isEmpty() ? null : 'Pesan gabungan, juga berisi: '.$siblings->pluck('event.name')->implode(', ').'.';
    }

    protected function finish(ScheduledMessage $message, string $status, ?string $error = null): string
    {
        $message->status = $status;
        $message->error = $error;
        $message->save();

        return $status;
    }
}
