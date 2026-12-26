# elgibor-solution/laravel-chatwoot

Authenticated, permission-guarded HTTP bridge from a Laravel app to one Chatwoot account's REST API (same paths, bodies and responses).

## Install

```bash
composer require elgibor-solution/laravel-chatwoot
php artisan vendor:publish --tag=chatwoot-config       # optional, config/chatwoot.php
php artisan vendor:publish --tag=chatwoot-migrations   # only if CHATWOOT_CONFIG_SOURCE=database
php artisan migrate
```

- Migrations are **publish-only** (the provider does not call `loadMigrationsFrom`). They are only needed
  for `config_source = database` (`chatwoot_configs` table + the 2.0 encrypt-existing-values migration).
- Required env: `CHATWOOT_BASE_URL`, `CHATWOOT_API_TOKEN`, `CHATWOOT_ACCOUNT_ID` (without it every
  `accounts/{id}` path returns 403). Optional: `CHATWOOT_PREFIX` (default `chatwoot`),
  `CHATWOOT_CONFIG_SOURCE` (`env`|`database`), `CHATWOOT_TIMEOUT` (15), `CHATWOOT_CONNECT_TIMEOUT` (5).
- Provider `ESolution\Chatwoot\ChatwootServiceProvider` is auto-discovered.

## Public API

- `ESolution\Chatwoot\Services\ChatwootBridgeService::forward(string $method, string $path, array $payload = [], array $headers = []): Illuminate\Http\Client\Response`
  sends `{base_url}/{path}` with the configured `api_access_token` (a header of that name in `$headers` overrides it).
  Does no path or permission checks: those live in the controller. Never retries; logs method + path only on error.
- `ESolution\Chatwoot\Services\ChatwootConfig::get(string $key, $default = null)` / `::set(string $key, $value): void`
  read/write settings. With `config_source = database`, a `chatwoot_configs` row wins over `config('chatwoot.*')`;
  the cache (1 h, key `chatwoot_config_enc_{key}`) holds ciphertext only. `set()` clears the cache entry.
- `ESolution\Chatwoot\Models\ChatwootConfig` (table `chatwoot_configs`, `key` unique, `value` with `encrypted` cast).
- No facade, no artisan commands.

Routes (one catch-all, `Route::any('{prefix}/{any}')`, middleware `chatwoot.middleware`; OpenAPI spec: `docs/openapi.json`):

| Method | Path | Ability (config key) | Purpose |
|---|---|---|---|
| GET, HEAD, OPTIONS | `/{prefix}/{path}` | `Chatwoot.Resources.View` (`permissions.view`) | Read from Chatwoot |
| POST | `/{prefix}/api/v1/accounts/{account}/conversations/{id}/messages` | `Chatwoot.Messages.Send` (`permissions.send_message`) | Send a message |
| POST, PUT, PATCH, DELETE | `/{prefix}/{path}` (anything else) | `Chatwoot.Resources.Edit` (`permissions.edit`) | Other writes |

Request pipeline (`ChatwootBridgeController::handle`), in this order:
1. Path check: raw URI must contain no `%`; segments only `A-Za-z0-9_.-`; no `.`/`..`/empty segments → else 404.
2. Account check: `platform/*` always 403. Paths matching `allowed_paths` pass. Otherwise the path must start with
   `api/v1/accounts/{account_id}` and every `accounts/{x}` segment pair must use that id → else 403.
3. `Gate::authorize` with the ability above (skipped when the config value is null).
4. Forward: query string kept; GET/HEAD send no body, other methods send `$request->post()` as JSON; only
   `Accept`, `Accept-Language`, `api_access_token` client headers are forwarded. Response status/body are returned;
   `Set-Cookie`, `Transfer-Encoding`, `Content-Encoding`, `Content-Length`, `Connection` are dropped.

## Config (`config/chatwoot.php`)

| Key | Meaning |
|---|---|
| `base_url` | Chatwoot instance URL (`CHATWOOT_BASE_URL`, default `https://app.chatwoot.com`). |
| `api_token` | Server-side Chatwoot API token sent as `api_access_token`. |
| `account_id` | The only Chatwoot account reachable through the bridge. |
| `allowed_paths` | Extra bridgeable paths outside the account (`*` = one segment). Default `[]`. Never add `api/v1/profile`. |
| `prefix` | Route prefix (default `chatwoot`). |
| `config_source` | `env` (default) or `database` (`chatwoot_configs` rows override). |
| `middleware` | Route middleware, default `['api', 'auth:api']`. |
| `permissions` | Map `view` / `send_message` / `edit` → ability; `null` skips that check. |
| `timeout`, `connect_timeout` | Outbound HTTP timeouts in seconds (15 / 5). |

## Permissions

`Chatwoot.Resources.View`, `Chatwoot.Messages.Send`, `Chatwoot.Resources.Edit` (from `config('chatwoot.permissions')`).
Create with laravel-authentication: `php artisan authentication:sync-permissions Chatwoot.Resources.View Chatwoot.Messages.Send Chatwoot.Resources.Edit`.
Apps without it must define Gates with these names.

## Events

None. The package fires no events and has no Chatwoot webhook/callback endpoint.

## Testing in apps

No fake yet; use `Http::fake` for your Chatwoot host, e.g.

```php
Http::fake(['https://app.chatwoot.com/api/v1/accounts/1/*' => Http::response(['id' => 1], 200)]);
Gate::before(fn ($user, $ability) => str_starts_with($ability, 'Chatwoot.') ? true : null);
config(['chatwoot.account_id' => '1', 'chatwoot.api_token' => 'test-token']);
$this->actingAs($user, 'api')->getJson('/chatwoot/api/v1/accounts/1/contacts')->assertOk();
Http::assertSent(fn ($r) => $r->header('api_access_token')[0] === 'test-token');
```

For `config_source = database`, set `app.key` and run the package migrations (see `tests/TestCase.php`).

## Invariants (do not break)

- The bridge acts with the server token: the route must stay authenticated and permission-checked by default
  (`['api', 'auth:api']` + abilities). Only config may relax it.
- Path validation (step 1) and account check (step 2) run **before** authorization and forwarding; the path that is
  checked is exactly the path that is forwarded.
- `api/v1/profile` (returns the token owner's access token) and `platform/*` must never be reachable by default.
- Never forward the client's `Authorization`/`Cookie`; never replay upstream `Set-Cookie`.
- Never log payloads, headers or query strings (tokens / customer data). Outbound calls have timeouts and are not retried.
- `chatwoot_configs.value` is encrypted at rest (`encrypted` cast); the cache stores ciphertext only. Write via
  `ChatwootConfig::set()` or the model, never raw SQL plaintext.
- Permissions are 3-segment `Module.Resource.Action`.
- Released migrations are immutable: schema/data changes go in a new migration that is safe to re-run.

## Working on this repo

- `composer install`, then `composer test` (PHPUnit + Orchestra Testbench),
  `composer validate --strict`, `composer audit`.
- `composer openapi` regenerates `docs/openapi.json` (dedoc/scramble via Testbench, `tools/openapi.php`); `composer openapi:check` fails if it is stale (CI, PHP 8.4/Laravel 13 cell). Rerun after changing routes, controllers, validation rules or models.
- Tests: `tests/Feature/BridgeApiTest.php` (bridge, auth, path/account rules), `tests/Unit/` (config + encrypt migration).
- CI (`.github/workflows/ci.yml`): PHP 8.3 / Laravel 12 (testbench ^10) and PHP 8.4 / Laravel 13 (testbench ^11);
  runs validate, audit, test (plus `composer openapi:check` on PHP 8.4 / Laravel 13).
- Versioning: SemVer, tags without prefix (`2.0.0`). Every change gets a CHANGELOG.md entry (Keep a Changelog);
  breaking changes → next major plus an "Upgrading" note in README.
