<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TextBee
{
    public function send(string $phone, string $message): bool
    {
        $payload = ['recipients' => [$phone], 'message' => $message];
        if (filled($device = config('services.textbee.device_id'))) {
            $payload['deviceId'] = $device;
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['x-api-key' => config('services.textbee.api_key')])
                ->withoutRedirecting()
                ->connectTimeout(3)
                ->timeout(8)
                ->post('https://api.textbee.dev/api/v1/gateway/send-sms', $payload);
        } catch (ConnectionException) {
            Log::warning('TextBee password reset SMS connection failed.');

            return false;
        }

        if ($response->successful() && $response->json('data.success') === true && filled($response->json('data.smsBatchId'))) {
            return true;
        }

        Log::warning('TextBee did not accept a password reset SMS.', ['status' => $response->status()]);

        return false;
    }
}
