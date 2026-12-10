<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\ScheduledMessage;
use App\Models\WhatsappEvent;
use App\Services\NurtureScheduler;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Webhook WhatsApp Cloud API.
 * Daftarkan URL https://<domain>/webhook/whatsapp di Meta App Dashboard.
 */
class WhatsAppWebhookController extends Controller
{
    /** Verifikasi saat mendaftarkan webhook (GET). */
    public function verify(Request $request): Response
    {
        // PHP mengubah "hub.mode" menjadi "hub_mode" pada query string.
        if ($request->query('hub_mode') === 'subscribe'
            && filled(config('crm.whatsapp.verify_token'))
            && hash_equals((string) config('crm.whatsapp.verify_token'), (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200);
        }

        return response('Forbidden', 403);
    }

    /** Notifikasi status pesan & pesan masuk (POST). */
    public function handle(Request $request, NurtureScheduler $scheduler): Response
    {
        if (! $this->hasValidSignature($request)) {
            return response('Invalid signature', 401);
        }

        foreach ($request->input('entry', []) as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $value = $change['value'] ?? [];

                foreach ($value['statuses'] ?? [] as $status) {
                    $this->handleStatus($status);
                }

                foreach ($value['messages'] ?? [] as $message) {
                    $this->handleIncoming($message, $scheduler);
                }
            }
        }

        return response('OK', 200);
    }

    protected function handleStatus(array $status): void
    {
        $message = ScheduledMessage::query()->where('wa_message_id', $status['id'] ?? '')->first();

        if (! $message) {
            return;
        }

        $at = isset($status['timestamp']) ? Carbon::createFromTimestamp((int) $status['timestamp'], config('app.timezone')) : now();

        match ($status['status'] ?? null) {
            'delivered' => $message->fill(['delivered_at' => $at, 'status' => $message->status === 'read' ? 'read' : 'delivered']),
            'read' => $message->fill(['read_at' => $at, 'delivered_at' => $message->delivered_at ?? $at, 'status' => 'read']),
            'failed' => $message->fill([
                'status' => 'failed',
                'error' => Str::limit(collect($status['errors'] ?? [])->map(fn ($e) => ($e['code'] ?? '').' '.($e['title'] ?? '').' '.($e['error_data']['details'] ?? ''))->implode('; '), 1000),
            ]),
            default => null,
        };

        $message->save();
    }

    protected function handleIncoming(array $message, NurtureScheduler $scheduler): void
    {
        $from = $message['from'] ?? null;
        $body = $message['text']['body'] ?? $message['button']['text'] ?? $message['interactive']['button_reply']['title'] ?? null;

        $lead = $from ? Lead::query()->where('whatsapp', $from)->latest()->first() : null;

        WhatsappEvent::create([
            'lead_id' => $lead?->id,
            'direction' => 'in',
            'wa_message_id' => $message['id'] ?? null,
            'from' => $from,
            'type' => $message['type'] ?? null,
            'body' => $body,
            'payload' => $message,
        ]);

        if (! $lead) {
            return;
        }

        $lead->forceFill(['last_reply_at' => now()])->save();

        $keyword = Str::upper(trim((string) $body));

        if (in_array($keyword, config('crm.whatsapp.opt_out_keywords'), true)) {
            // Berlaku untuk semua lead dengan nomor ini (mis. punya 2 anak).
            Lead::query()->where('whatsapp', $from)->get()->each(function (Lead $l) use ($scheduler) {
                $l->forceFill(['opted_out_at' => now()])->save();
                $scheduler->cancelPendingFor($l, 'Orang tua meminta berhenti (balasan STOP).');
            });
        }
    }

    protected function hasValidSignature(Request $request): bool
    {
        $secret = config('crm.whatsapp.app_secret');

        // Saat development tanpa app secret, signature tidak dicek.
        if (blank($secret)) {
            return true;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, (string) $request->header('X-Hub-Signature-256'));
    }
}
