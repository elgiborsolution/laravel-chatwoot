<?php

namespace ESolution\Chatwoot\Http\Controllers;

use ESolution\Chatwoot\Services\ChatwootBridgeService;
use ESolution\Chatwoot\Services\ChatwootConfig;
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
        $path = $any;

        $this->assertSafePath($request, $path);
        $this->assertAllowedAccount($path);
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
            $method === 'POST' && preg_match('#^api/v1/accounts/[^/]+/conversations/[^/]+/messages$#', $path) === 1 => 'send_message',
            default => 'edit',
        };

        if ($ability = config("chatwoot.permissions.$key")) {
            Gate::authorize($ability);
        }
    }

    /**
     * Laravel decodes {any}; reject anything that could change the upstream target after the
     * permission check (encoded ?, #, /, \, dot segments, empty segments).
     */
    protected function assertSafePath(Request $request, string $path): void
    {
        $raw = (string) parse_url($request->getRequestUri(), PHP_URL_PATH);

        $ok = ! str_contains($raw, '%')
            && preg_match('#^[A-Za-z0-9_.\-]+(/[A-Za-z0-9_.\-]+)*$#', $path) === 1
            && ! array_intersect(explode('/', $path), ['.', '..']);

        abort_unless($ok, 404);
    }

    /**
     * The server token may belong to several accounts and its owner's profile carries the token
     * itself: only paths under the configured account, or explicitly allow-listed paths, are bridged.
     */
    protected function assertAllowedAccount(string $path): void
    {
        $segments = explode('/', $path);
        abort_if($segments[0] === 'platform', 403);

        foreach ((array) config('chatwoot.allowed_paths', []) as $pattern) {
            // '*' matches exactly one segment
            if (preg_match('#^' . str_replace('\\*', '[^/]+', preg_quote(trim($pattern, '/'), '#')) . '$#', $path) === 1) {
                return;
            }
        }

        $account = (string) ChatwootConfig::get('account_id');
        abort_unless($account !== '' && array_slice($segments, 0, 4) === ['api', 'v1', 'accounts', $account], 403);

        foreach ($segments as $i => $segment) {
            if ($segment === 'accounts') {
                abort_unless(($segments[$i + 1] ?? null) === $account, 403);
            }
        }
    }
}
