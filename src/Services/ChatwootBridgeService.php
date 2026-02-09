<?php

namespace ESolution\Chatwoot\Services;

use ESolution\Chatwoot\Services\ChatwootConfig;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatwootBridgeService
{
    /**
     * Forward a request to Chatwoot.
     *
     * @param string $method
     * @param string $path
     * @param array $payload
     * @param array $headers
     * @return Response
     */
    public function forward(string $method, string $path, array $payload = [], array $headers = []): Response
    {
        $baseUrl = rtrim(ChatwootConfig::get('base_url'), '/');
        $apiToken = ChatwootConfig::get('api_token');

        $url = $baseUrl . '/' . ltrim($path, '/');

        // Prepare headers, removing host. Default api_token can be overridden by $headers.
        $defaultHeaders = ['api_access_token' => $apiToken];
        $forwardHeaders = collect($defaultHeaders)
            ->merge($headers)
            ->except(['host', 'content-length', 'content-type'])
            ->toArray();

        try {
            return Http::withHeaders($forwardHeaders)
                ->send($method, $url, [
                    'json' => $payload,
                ]);
        } catch (\Exception $e) {
            Log::error('Chatwoot Bridge Error: ' . $e->getMessage(), [
                'method' => $method,
                'url' => $url,
                'payload' => $payload,
            ]);

            throw $e;
        }
    }
}
