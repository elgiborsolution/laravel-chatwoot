<?php

namespace ESolution\Chatwoot\Http\Controllers;

use ESolution\Chatwoot\Services\ChatwootBridgeService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;

class ChatwootBridgeController extends Controller
{
    /** Client headers allowed through to Chatwoot (never the app's Authorization/Cookie). */
    protected const FORWARD_HEADERS = ['accept', 'accept-language', 'api_access_token'];

    /** Upstream headers that must not be replayed to the client. */
    protected const DROP_RESPONSE_HEADERS = ['transfer-encoding', 'content-encoding', 'content-length', 'connection', 'set-cookie'];

    /**
     * @var ChatwootBridgeService
     */
    protected $bridgeService;

    public function __construct(ChatwootBridgeService $bridgeService)
    {
        $this->bridgeService = $bridgeService;
    }

    /**
     * Handle the bridged request.
     *
     * @param Request $request
     * @return \Illuminate\Http\Response
     */
    public function handle(Request $request, string $any)
    {
        $method = $request->method();
        $path = ltrim($any, '/');

        $this->authorizeRequest($method, $path);

        if ($query = $request->getQueryString()) {
            $path .= '?' . $query;
        }

        $response = $this->bridgeService->forward(
            $method,
            $path,
            in_array($method, ['GET', 'HEAD'], true) ? [] : $request->post(),
            collect($request->headers->all())->only(self::FORWARD_HEADERS)->all()
        );

        return response($response->body(), $response->status())
            ->withHeaders(collect($response->headers())->reject(
                fn ($v, $name) => in_array(strtolower($name), self::DROP_RESPONSE_HEADERS, true)
            )->all());
    }

    protected function authorizeRequest(string $method, string $path): void
    {
        $key = match (true) {
            in_array($method, ['GET', 'HEAD', 'OPTIONS'], true) => 'view',
            $method === 'POST' && preg_match('#/messages/?$#', $path) === 1 => 'send_message',
            default => 'edit',
        };

        if ($ability = config("chatwoot.permissions.$key")) {
            Gate::authorize($ability);
        }
    }
}
