<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Models\ScheduledMessage;
use App\Models\WhatsappEvent;
use App\Services\WhatsAppAutoResponder;
use App\Services\WhatsAppClient;
use App\Services\WhatsAppSettings;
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
    public function handle(Request $request): Response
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
                    $this->handleIncoming($message);
                }
            }
        }

        return response('OK', 200);
    }

    protected function handleStatus(array $status): void
    {
        $id = $status['id'] ?? null;

        if (! $id) {
            return;
        }

        $message = ScheduledMessage::query()->where('wa_message_id', $id)->first();

        if (! $message) {
            $this->handleOutgoingEventStatus($id, $status);

            return;
        }

        $at = isset($status['timestamp']) ? Carbon::createFromTimestamp((int) $status['timestamp'], config('app.timezone')) : now();

        match ($status['status'] ?? null) {
            'delivered' => $message->fill(['delivered_at' => $at, 'status' => $message->status === 'read' ? 'read' : 'delivered']),
            'read' => $message->fill(['read_at' => $at, 'delivered_at' => $message->delivered_at ?? $at, 'status' => 'read']),
            'failed' => $message->fill([
                'status' => 'failed',
                'error' => $this->statusError($status),
            ]),
            default => null,
        };

        $message->save();
    }

    /** Status untuk tes kirim & balasan admin (tidak lewat antrian). */
    protected function handleOutgoingEventStatus(string $id, array $status): void
    {
        $event = WhatsappEvent::query()->where('direction', 'out')->where('wa_message_id', $id)->first();
        $new = $status['status'] ?? null;

        // Webhook bisa datang tidak berurutan: status tidak pernah mundur (read → delivered).
        $rank = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];

        if (! $event || ! isset($rank[$new]) || $rank[$new] <= ($rank[$event->status] ?? 0)) {
            return;
        }

        $event->update([
            'status' => $new,
            'error' => $new === 'failed' ? $this->statusError($status) : null,
        ]);
    }

    protected function statusError(array $status): string
    {
        return Str::limit(collect($status['errors'] ?? [])
            ->map(fn ($e) => trim(implode(' ', [
                $e['code'] ?? '',
                $e['title'] ?? '',
                $e['error_data']['details'] ?? '',
                WhatsAppClient::hint($e['code'] ?? null),
            ])))
            ->implode('; '), 1000);
    }

    protected function handleIncoming(array $message): void
    {
        $from = $message['from'] ?? null;
        $body = $message['text']['body']
            ?? $message['button']['text']
            ?? $message['interactive']['list_reply']['title']
            ?? $message['interactive']['button_reply']['title']
            ?? null;

        // Meta bisa mengirim ulang webhook yang sama: jangan diproses dua kali.
        if (filled($message['id'] ?? null) && WhatsappEvent::query()->where('direction', 'in')->where('wa_message_id', $message['id'])->exists()) {
            return;
        }

        $lead = $from ? Lead::query()->where('whatsapp', $from)->latest()->first() : null;

        $incoming = WhatsappEvent::create([
            'lead_id' => $lead?->id,
            'direction' => 'in',
            'wa_message_id' => $message['id'] ?? null,
            'from' => $from,
            'type' => $message['type'] ?? null,
            'body' => $body,
            'payload' => $message,
        ]);

        $lead?->forceFill(['last_reply_at' => now()])->save();

        app(WhatsAppAutoResponder::class)->handle($incoming, $lead, $message);
    }

    protected function hasValidSignature(Request $request): bool
    {
        $secret = app(WhatsAppSettings::class)->get('app_secret');

        // Saat development tanpa app secret, signature tidak dicek.
        if (blank($secret)) {
            return true;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, (string) $request->header('X-Hub-Signature-256'));
    }
}
