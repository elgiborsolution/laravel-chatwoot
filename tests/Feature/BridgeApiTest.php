<?php

namespace ESolution\Chatwoot\Tests\Feature;

use ESolution\Chatwoot\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;

class BridgeApiTest extends TestCase
{
    /** @var array<string> */
    protected array $granted = ['Chatwoot.Resources.View', 'Chatwoot.Messages.Send', 'Chatwoot.Resources.Edit'];

    protected function setUp(): void
    {
        parent::setUp();
        Gate::before(fn ($user, $ability) => in_array($ability, $this->granted, true) ? true : null);
    }

    #[Test]
    public function it_bridges_requests_to_chatwoot()
    {
        Http::fake([
            'https://app.chatwoot.com/api/v1/accounts/1/contacts*' => Http::response(['name' => 'John Doe'], 200, ['X-Chatwoot-Header' => 'test']),
        ]);

        $response = $this->actingAs($this->user(), 'api')->get('/chatwoot/api/v1/accounts/1/contacts?page=2');

        $response->assertStatus(200);
        $response->assertJson(['name' => 'John Doe']);
        $response->assertHeader('X-Chatwoot-Header', 'test');

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://app.chatwoot.com/api/v1/accounts/1/contacts?page=2'
                && $request->header('api_access_token')[0] === 'test-token';
        });
    }

    #[Test]
    public function it_forwards_payload_and_method()
    {
        Http::fake([
            'https://app.chatwoot.com/api/v1/accounts/1/contacts' => Http::response(['id' => 123], 201),
        ]);

        $response = $this->actingAs($this->user(), 'api')->postJson('/chatwoot/api/v1/accounts/1/contacts', [
            'name' => 'New Contact',
        ]);

        $response->assertStatus(201);
        $response->assertJson(['id' => 123]);

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request['name'] === 'New Contact');
    }

    #[Test]
    public function guests_are_rejected_before_anything_is_forwarded()
    {
        Http::fake();

        $this->getJson('/chatwoot/api/v1/profile')->assertStatus(401);
        $this->postJson('/chatwoot/api/v1/accounts/1/conversations/2/messages', ['content' => 'hi'])->assertStatus(401);

        Http::assertNothingSent();
    }

    #[Test]
    public function sending_a_message_requires_the_send_permission()
    {
        Http::fake();
        $this->granted = ['Chatwoot.Resources.View', 'Chatwoot.Resources.Edit'];

        $this->actingAs($this->user(), 'api')
            ->postJson('/chatwoot/api/v1/accounts/1/conversations/2/messages', ['content' => 'hi'])
            ->assertStatus(403);

        Http::assertNothingSent();
    }

    #[Test]
    public function writes_require_the_edit_permission_and_reads_the_view_permission()
    {
        Http::fake();
        $this->granted = ['Chatwoot.Messages.Send'];

        $this->actingAs($this->user(), 'api')->deleteJson('/chatwoot/api/v1/accounts/1/contacts/5')->assertStatus(403);
        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/accounts/1/contacts')->assertStatus(403);

        Http::assertNothingSent();
    }

    #[Test]
    public function a_null_permission_disables_that_check()
    {
        Http::fake(['*' => Http::response([], 200)]);
        $this->granted = [];
        config(['chatwoot.permissions.view' => null]);

        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/accounts/1/contacts')->assertStatus(200);
    }

    #[Test]
    public function client_authorization_and_cookie_headers_are_not_forwarded()
    {
        Http::fake(['*' => Http::response([], 200, ['Set-Cookie' => 'upstream=1'])]);

        $response = $this->actingAs($this->user(), 'api')
            ->withHeaders(['Authorization' => 'Bearer app-secret', 'Cookie' => 'laravel_session=abc'])
            ->getJson('/chatwoot/api/v1/accounts/1/contacts');

        $response->assertHeaderMissing('Set-Cookie');
        Http::assertSent(fn (Request $request) => ! $request->hasHeader('Authorization')
            && ! $request->hasHeader('Cookie')
            && $request->header('api_access_token')[0] === 'test-token');
    }

    #[Test]
    public function outbound_requests_have_timeouts()
    {
        $options = null;
        Http::fake(function ($request, array $opts) use (&$options) {
            $options = $opts;

            return Http::response([], 200);
        });

        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/accounts/1/contacts')->assertStatus(200);

        $this->assertSame(15, $options['timeout']);
        $this->assertSame(5, $options['connect_timeout']);
    }

    #[Test]
    public function errors_do_not_log_the_payload()
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: refused'));
        Log::spy();

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->user(), 'api')
                ->postJson('/chatwoot/api/v1/accounts/1/contacts', ['email' => 'secret@example.com']);
        } catch (ConnectionException) {
        }

        Log::shouldHaveReceived('error')->withArgs(function ($message, $context) {
            return ! str_contains(json_encode($context), 'secret@example.com') && ! array_key_exists('payload', $context);
        })->once();
    }

    public static function smuggledPaths(): array
    {
        return [
            'encoded ?' => ['/chatwoot/api/v1/accounts/1/contacts%3Fx=/conversations/2/messages'],
            'encoded #' => ['/chatwoot/api/v1/accounts/1/contacts%23/conversations/2/messages'],
            'encoded /' => ['/chatwoot/api/v1/accounts/1/contacts%2Fx/conversations/2/messages'],
            'encoded ..' => ['/chatwoot/api/v1/accounts/1/conversations/2/messages/%2E%2E/%2E%2E/%2E%2E/contacts/conversations/2/messages'],
            'double encoded' => ['/chatwoot/api/v1/accounts/1/contacts%253F/conversations/2/messages'],
            'backslash' => ['/chatwoot/api/v1/accounts/1/contacts%5C/conversations/2/messages'],
            'empty segment' => ['/chatwoot/api/v1/accounts/1//conversations/2/messages'],
            'extra segment in *' => ['/chatwoot/api/v1/accounts/1/contacts/9/conversations/2/messages'],
        ];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('smuggledPaths')]
    public function send_permission_cannot_reach_other_endpoints($uri)
    {
        Http::fake();
        $this->granted = ['Chatwoot.Messages.Send'];

        $status = $this->actingAs($this->user(), 'api')->postJson($uri, ['content' => 'hi'])->status();

        $this->assertContains($status, [403, 404]);
        Http::assertNothingSent();
    }

    #[Test]
    public function other_accounts_and_the_platform_api_are_rejected()
    {
        Http::fake();

        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/accounts/2/contacts')->assertStatus(403);
        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/accounts')->assertStatus(403);
        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/platform/api/v1/users/1')->assertStatus(403);

        config(['chatwoot.account_id' => null]);
        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/accounts/1/contacts')->assertStatus(403);

        Http::assertNothingSent();
    }

    #[Test]
    public function the_send_permission_reaches_the_messages_endpoint()
    {
        Http::fake(['*' => Http::response(['id' => 1], 200)]);
        $this->granted = ['Chatwoot.Messages.Send'];

        $this->actingAs($this->user(), 'api')
            ->postJson('/chatwoot/api/v1/accounts/1/conversations/2/messages', ['content' => 'hi'])
            ->assertStatus(200);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://app.chatwoot.com/api/v1/accounts/1/conversations/2/messages');
    }

    public function test_chatwoot_view_permission_cannot_read_server_token_owner_profile()
    {
        Http::fake(['*' => Http::response(['access_token' => 'server-owner-token'], 200)]);
        $this->granted = ['Chatwoot.Resources.View'];

        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/profile')
            ->assertStatus(403)
            ->assertDontSee('server-owner-token');
        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/public/api/v1/inboxes/x')->assertStatus(403);

        Http::assertNothingSent();
    }

    #[Test]
    public function non_account_paths_are_bridged_only_when_allow_listed()
    {
        Http::fake(['*' => Http::response([], 200)]);
        config(['chatwoot.allowed_paths' => ['public/api/v1/inboxes/*/contacts']]);

        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/public/api/v1/inboxes/abc/contacts')->assertStatus(200);
        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/public/api/v1/inboxes/a/b/contacts')->assertStatus(403);
        $this->actingAs($this->user(), 'api')->getJson('/chatwoot/api/v1/profile')->assertStatus(403);

        Http::assertSentCount(1);
    }
}
