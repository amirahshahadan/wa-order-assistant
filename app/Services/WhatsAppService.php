<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

class WhatsAppService
{
    /**
     * Send a plain text message through the WhatsApp Cloud API.
     *
     * @param  string  $to    Recipient phone number in international format, no "+" (e.g. 60123456789)
     * @param  string  $body  Message text
     * @return array          Meta's JSON response (contains messages.0.id)
     *
     * @throws \Illuminate\Http\Client\RequestException  if Meta returns an error
     */
    public function sendText(string $to, string $body): array
    {
        $config = config('services.whatsapp');

        $url = sprintf(
            'https://graph.facebook.com/%s/%s/messages',
            $config['api_version'],
            $config['phone_number_id']
        );

        $response = Http::withToken($config['token'])
            ->acceptJson()
            ->post($url, [
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $to,
                'type'              => 'text',
                'text'              => [
                    'preview_url' => false,
                    'body'        => $body,
                ],
            ])
            ->throw();

        return $response->json();
    }
}
