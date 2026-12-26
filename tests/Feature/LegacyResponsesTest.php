<?php

namespace ESolution\Chatwoot\Tests\Feature;

use ESolution\Chatwoot\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

/**
 * Golden responses of the bridge, recorded from 2.1.0 (before the envelope existed).
 * Envelope off: byte-identical (status + raw body). Envelope on: upstream responses still pass through
 * unchanged; only the package's own errors become the envelope.
 * Re-record only on purpose: RECORD_LEGACY=1 vendor/bin/phpunit --filter LegacyResponsesTest
 */
class LegacyResponsesTest extends TestCase
{
    public const FIXTURE = __DIR__.'/../Fixtures/legacy/responses.json';

    /** Cases answered by Chatwoot itself (passthrough in both modes). */
    private const UPSTREAM = ['upstream_get_200', 'upstream_post_201', 'upstream_422', 'upstream_text_200'];

    public function test_off_mode_answers_byte_identically_to_the_legacy_release(): void
    {
        $actual = $this->scenario();

        if (env('RECORD_LEGACY')) {
            $this->assertEmpty(env('CI'), 'RECORD_LEGACY must not be set in CI');
            @mkdir(dirname(self::FIXTURE), 0777, true);
            file_put_contents(self::FIXTURE, json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
            $this->markTestIncomplete('Recorded '.self::FIXTURE.'; review the diff, then rerun without RECORD_LEGACY.');
        }

        $expected = json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(array_keys($expected), array_keys($actual), 'same cases');
        foreach ($expected as $case => $response) {
            $this->assertSame($response, $actual[$case], "legacy response changed: {$case}");
        }
    }

    public function test_on_mode_envelopes_package_errors_and_passes_upstream_through(): void
    {
        config(['elgibor.responses.envelope' => true]);
        $legacy = json_decode((string) file_get_contents(self::FIXTURE), true, flags: JSON_THROW_ON_ERROR);

        foreach ($this->scenario() as $case => $response) {
            if (in_array($case, self::UPSTREAM, true)) {
                $this->assertSame($legacy[$case], $response, "upstream passthrough: {$case}");

                continue;
            }
            $this->assertSame($legacy[$case]['status'], $response['status'], "status unchanged: {$case}");
            $this->assertSame(self::envelopeOf($legacy[$case]), json_decode($response['body'], true), "envelope: {$case}");
        }
    }

    /** Mechanical rule (design 3.3) for an error: message = old message, else reason phrase; 404 -> "Not found."; 5xx hidden. */
    private static function envelopeOf(array $legacy): array
    {
        $status = $legacy['status'];
        $old = (string) (json_decode($legacy['body'], true)['message'] ?? '');
        $message = match (true) {
            $status === 404 && $old === '' => 'Not found.',
            $status >= 500 => 'Server error.',
            default => $old !== '' ? $old : Response::$statusTexts[$status],
        };

        return ['status' => $status, 'message' => $message, 'data' => null, 'errors' => null];
    }

    /** @return array<string, array{status: int, body: string}> */
    protected function scenario(): array
    {
        config(['app.debug' => false]);
        $granted = ['Chatwoot.Resources.View', 'Chatwoot.Messages.Send'];
        Gate::before(fn ($user, $ability) => in_array($ability, $granted, true) ? true : null);
        Http::fake([
            'https://app.chatwoot.com/api/v1/accounts/1/contacts?page=1' => Http::response(['payload' => [['id' => 7, 'name' => 'Ana']]], 200),
            'https://app.chatwoot.com/api/v1/accounts/1/conversations/2/messages' => Http::response(['id' => 99, 'content' => 'hi'], 201),
            'https://app.chatwoot.com/api/v1/accounts/1/conversations/404/messages' => Http::response(['message' => 'Resource could not be found', 'errors' => ['x']], 422),
            'https://app.chatwoot.com/api/v1/accounts/1/reports' => Http::response('plain text', 200, ['Content-Type' => 'text/plain']),
            'https://app.chatwoot.com/api/v1/accounts/1/down' => fn () => throw new ConnectionException('cURL error 7: refused'),
        ]);

        $out = [];
        $rec = function (string $case, $r) use (&$out) {
            $out[$case] = ['status' => $r->getStatusCode(), 'body' => (string) $r->getContent()];
        };

        $rec('unauthenticated_401', $this->getJson('/chatwoot/api/v1/accounts/1/contacts'));
        $this->actingAs($this->user(), 'api');
        $rec('upstream_get_200', $this->getJson('/chatwoot/api/v1/accounts/1/contacts?page=1'));
        $rec('upstream_post_201', $this->postJson('/chatwoot/api/v1/accounts/1/conversations/2/messages', ['content' => 'hi']));
        $rec('upstream_422', $this->postJson('/chatwoot/api/v1/accounts/1/conversations/404/messages', ['content' => 'hi']));
        $rec('upstream_text_200', $this->getJson('/chatwoot/api/v1/accounts/1/reports'));
        $rec('permission_403', $this->deleteJson('/chatwoot/api/v1/accounts/1/contacts/5'));
        $rec('other_account_403', $this->getJson('/chatwoot/api/v1/accounts/2/contacts'));
        $rec('platform_403', $this->getJson('/chatwoot/platform/api/v1/users/1'));
        $rec('malformed_path_404', $this->getJson('/chatwoot/api/v1/accounts/1/contacts/%2e%2e'));
        $rec('upstream_down_500', $this->getJson('/chatwoot/api/v1/accounts/1/down'));

        return $out;
    }
}
