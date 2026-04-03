<?php

namespace ESolution\Chatwoot\Tests\Feature;

use ESolution\Chatwoot\Tests\TestCase;
use Illuminate\Support\Facades\Http;

class BridgeApiTest extends TestCase
{
    /** @test */
    public function test_it_bridges_requests_to_chatwoot()
    {
        Http::fake([
            'https://app.chatwoot.com/api/v1/profile' => Http::response(['name' => 'John Doe'], 200, ['X-Chatwoot-Header' => 'test']),
        ]);

        $response = $this->get('/chatwoot/api/v1/profile');

        $response->assertStatus(200);
        $response->assertJson(['name' => 'John Doe']);
        $response->assertHeader('X-Chatwoot-Header', 'test');

        Http::assertSent(function ($request) {
            return $request->url() === 'https://app.chatwoot.com/api/v1/profile' &&
                $request->header('api_access_token')[0] === 'test-token';
        });
    }

    /** @test */
    public function test_it_forwards_payload_and_method()
    {
        Http::fake([
            'https://app.chatwoot.com/api/v1/accounts/1/contacts' => Http::response(['id' => 123], 201),
        ]);

        $response = $this->postJson('/chatwoot/api/v1/accounts/1/contacts', [
            'name' => 'New Contact'
        ]);

        $response->assertStatus(201);
        $response->assertJson(['id' => 123]);

        Http::assertSent(function ($request) {
            return $request->method() === 'POST' &&
                $request->data()['name'] === 'New Contact';
        });
    }
}
