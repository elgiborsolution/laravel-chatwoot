<?php

namespace ESolution\Chatwoot\Http\Controllers;

use ESolution\Chatwoot\Services\ChatwootBridgeService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Http\JsonResponse;

class ChatwootBridgeController extends Controller
{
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
     * @return \Illuminate\Http\Response|JsonResponse
     */
    public function handle(Request $request)
    {
        // Get the path after the prefix
        $prefix = config('chatwoot.prefix', 'chatwoot');
        $path = $request->path();

        // Remove the prefix from the beginning of the path
        if (str_starts_with($path, $prefix)) {
            $path = substr($path, strlen($prefix));
        }

        $path = ltrim($path, '/');

        $response = $this->bridgeService->forward(
            $request->method(),
            $path,
            $request->all(),
            $request->headers->all()
        );

        return response($response->body(), $response->status())
            ->withHeaders($response->headers());
    }
}
