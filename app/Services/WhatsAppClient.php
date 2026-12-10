<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien minimal WhatsApp Cloud API untuk mengirim template message.
 */
class WhatsAppClient
{
    public function isConfigured(): bool
    {
        return filled(config('crm.whatsapp.phone_number_id'))
            && filled(config('crm.whatsapp.access_token'));
    }

    /**
     * @param  array<int, string>  $bodyParameters  nilai untuk {{1}}, {{2}}, ...
     * @return string ID pesan dari WhatsApp (wamid....)
     */
    public function sendTemplate(string $to, string $templateName, string $language, array $bodyParameters = []): string
    {
        $cfg = config('crm.whatsapp');

        $template = [
            'name' => $templateName,
            'language' => ['code' => $language],
        ];

        if ($bodyParameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(
                    fn ($value) => ['type' => 'text', 'text' => (string) $value],
                    array_values($bodyParameters),
                ),
            ]];
        }

        $response = Http::withToken($cfg['access_token'])
            ->acceptJson()
            ->timeout(20)
            ->post("https://graph.facebook.com/{$cfg['api_version']}/{$cfg['phone_number_id']}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $to,
                'type' => 'template',
                'template' => $template,
            ]);

        if ($response->failed()) {
            $message = $response->json('error.error_data.details')
                ?? $response->json('error.message')
                ?? $response->body();

            throw new RuntimeException("WhatsApp API {$response->status()}: {$message}");
        }

        $id = $response->json('messages.0.id');

        if (! $id) {
            throw new RuntimeException('WhatsApp API tidak mengembalikan message id: '.$response->body());
        }

        return $id;
    }
}
