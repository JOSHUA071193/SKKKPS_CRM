<?php

namespace App\Services;

use App\Models\EventInvitation;
use App\Models\Lead;
use App\Models\ScheduledMessage;
use App\Models\SchoolEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menerjemahkan "Strategi Komunikasi Bertahap" menjadi antrian pesan:
 *  H+0  thank_you       → saat lead mendaftar
 *  H+2  school_intro    → 2 hari setelah daftar
 *  ...  event_invite    → saat admin klik "Kirim undangan" pada acara
 *  H-7, H-1 reminder    → sebelum acara
 *  H+1  post_event      → setelah acara (hanya untuk yang hadir)
 */
class NurtureScheduler
{
    /** Antrikan pesan awal untuk lead baru. */
    public function scheduleForNewLead(Lead $lead): void
    {
        if (! $lead->canReceiveMessages()) {
            return;
        }

        $cfg = config('crm.nurture');

        $this->queue($lead, 'thank_you', now());

        $this->queue(
            $lead,
            'school_intro',
            $this->atTime(now()->addDays($cfg['school_intro_after_days']), $cfg['school_intro_time']),
        );
    }

    /** Lead yang cocok untuk diundang ke acara ini. */
    public function eligibleLeadsQuery(SchoolEvent $event)
    {
        return Lead::query()
            ->messageable()
            ->when($event->type === 'open_house', fn ($q) => $q->where('interest_open_house', true))
            ->when($event->type === 'kk_fair', fn ($q) => $q->where('interest_kk_fair', true))
            ->when($event->level, fn ($q) => $q->withLevel($event->level))
            ->when($event->school_year, fn ($q) => $q->where('school_year', $event->school_year))
            ->whereDoesntHave('invitations', fn ($q) => $q->where('event_id', $event->id));
    }

    /**
     * Undang semua lead yang cocok + jadwalkan pengingat & tindak lanjut.
     * Aman dijalankan berulang: lead yang sudah diundang dilewati.
     *
     * @return int jumlah lead yang baru diundang
     */
    public function inviteEligibleLeads(SchoolEvent $event): int
    {
        $count = 0;

        $this->eligibleLeadsQuery($event)->chunkById(200, function ($leads) use ($event, &$count) {
            foreach ($leads as $lead) {
                DB::transaction(function () use ($lead, $event) {
                    EventInvitation::create([
                        'event_id' => $event->id,
                        'lead_id' => $lead->id,
                        'status' => 'diundang',
                        'invited_at' => now(),
                    ]);

                    // Jeda singkat: undangan acara sejenis di tanggal yang sama yang dikirim berdekatan
                    // masih sempat digabung jadi satu pesan (lihat MessageDispatcher::mergeableSiblings).
                    $this->queue($lead, 'event_invite', now()->addMinutes((int) config('crm.nurture.invite_merge_delay_minutes', 15)), $event);
                    $this->queueEventFollowUps($lead, $event);
                    // Status lead tidak diubah: undangan dicatat di event_invitations.
                });

                $count++;
            }
        });

        $event->update(['invitations_sent_at' => now()]);

        return $count;
    }

    /** Pengingat H-7 / H-1 dan tindak lanjut H+1 untuk satu lead. */
    public function queueEventFollowUps(Lead $lead, SchoolEvent $event): void
    {
        foreach ($this->eventFollowUpTimes($event) as $key => $at) {
            if ($at->isFuture()) {
                $this->queue($lead, $key, $at, $event);
            }
        }
    }

    /**
     * Jadwal acara berubah → geser pesan yang masih menunggu.
     */
    public function rescheduleEvent(SchoolEvent $event): void
    {
        foreach ($this->eventFollowUpTimes($event) as $key => $at) {
            ScheduledMessage::query()
                ->where('event_id', $event->id)
                ->where('template_key', $key)
                ->where('status', 'pending')
                ->update(['scheduled_at' => $at]);
        }
    }

    /** Batalkan semua pesan yang belum terkirim untuk lead ini. */
    public function cancelPendingFor(Lead $lead, string $reason): int
    {
        return $lead->scheduledMessages()
            ->where('status', 'pending')
            ->update(['status' => 'cancelled', 'error' => $reason]);
    }

    /** @return array<string, Carbon> */
    protected function eventFollowUpTimes(SchoolEvent $event): array
    {
        $cfg = config('crm.nurture');
        $times = [];

        foreach ($cfg['reminder_days_before'] as $days) {
            $times['reminder_h'.$days] = $this->atTime($event->starts_at->copy()->subDays($days), $cfg['reminder_time']);
        }

        $times['post_event'] = $this->atTime(
            $event->starts_at->copy()->addDays($cfg['post_event_after_days']),
            $cfg['post_event_time'],
        );

        return $times;
    }

    protected function queue(Lead $lead, string $templateKey, Carbon $at, ?SchoolEvent $event = null): ScheduledMessage
    {
        // Hindari duplikat pesan yang sama untuk lead + acara yang sama.
        return ScheduledMessage::firstOrCreate(
            [
                'lead_id' => $lead->id,
                'event_id' => $event?->id,
                'template_key' => $templateKey,
            ],
            [
                'scheduled_at' => $at,
                'status' => 'pending',
            ],
        );
    }

    protected function atTime(Carbon $date, string $time): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $date->copy()->setTime($h, $m);
    }
}
