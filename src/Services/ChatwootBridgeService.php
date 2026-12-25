<?php

namespace ESolution\Chatwoot\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatwootBridgeService
{
    /**
     * Forward a request to Chatwoot.
     *
     * @param string $method
     * @param string $path    Path relative to the Chatwoot base URL (may include a query string)
     * @param array $payload  JSON body
     * @param array $headers  Extra headers; an `api_access_token` here overrides the configured one
     * @return Response
     */
    public function forward(string $method, string $path, array $payload = [], array $headers = []): Response
    {
        $baseUrl = rtrim((string) ChatwootConfig::get('base_url'), '/');
        $url = $baseUrl . '/' . ltrim($path, '/');

        $forwardHeaders = collect(['api_access_token' => ChatwootConfig::get('api_token')])
            ->merge($headers)
            ->except(['host', 'content-length', 'content-type'])
            ->toArray();

        $options = $payload === [] ? [] : ['json' => $payload];

        try {
            return Http::withHeaders($forwardHeaders)
                ->timeout((int) config('chatwoot.timeout', 15))
                ->connectTimeout((int) config('chatwoot.connect_timeout', 5))
                ->send($method, $url, $options);
        } catch (\Exception $e) {
            // Never log the payload or headers: they can carry tokens and customer data.
            Log::error('Chatwoot Bridge Error: ' . $e->getMessage(), [
                'method' => $method,
                'path' => strtok($path, '?'),
            ]);

            throw $e;
        }
    }
}
