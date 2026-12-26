# laravel-chatwoot

Laravel API bridge to chatwoot engine with matching paths and responses.

## Installation

```bash
composer require elgibor-solution/laravel-chatwoot
```

The service provider is auto-discovered. Set at least `CHATWOOT_BASE_URL`, `CHATWOOT_API_TOKEN` and
`CHATWOOT_ACCOUNT_ID` (see below), then create the permissions (see [Routes and permissions](#routes-and-permissions)).

Publish tags:

| Tag | Publishes |
|-----|-----------|
| `chatwoot-config` | `config/chatwoot.php` |
| `chatwoot-migrations` | `database/migrations/*` (only needed for `CHATWOOT_CONFIG_SOURCE=database`) |

Migrations are **not** auto-loaded: publish them before `php artisan migrate`.

## Configuration

Publish the configuration file:

```bash
php artisan vendor:publish --tag="chatwoot-config"
```

### Environment Variables

Add these to your `.env`:

- `CHATWOOT_BASE_URL`: Your Chatwoot instance URL.
- `CHATWOOT_API_TOKEN`: Your API access token.
- `CHATWOOT_PREFIX`: API prefix (default: `chatwoot`).
- `CHATWOOT_ACCOUNT_ID`: the only Chatwoot account reachable through the bridge (required for any `accounts/{id}` path).
- `CHATWOOT_TIMEOUT` / `CHATWOOT_CONNECT_TIMEOUT`: outbound HTTP timeouts in seconds (default `15` / `5`).

Other keys in `config/chatwoot.php`:

| Key | Default | Meaning |
|-----|---------|---------|
| `allowed_paths` | `[]` | Paths outside `api/v1/accounts/{account_id}/...` that may be bridged (`*` = one segment). |
| `middleware` | `['api', 'auth:api']` | Middleware on the bridge route. |
| `permissions.view` | `Chatwoot.Resources.View` | Ability for GET/HEAD/OPTIONS requests. |
| `permissions.send_message` | `Chatwoot.Messages.Send` | Ability for `POST .../messages`. |
| `permissions.edit` | `Chatwoot.Resources.Edit` | Ability for every other write (POST/PUT/PATCH/DELETE). |

Set a permission to `null` to skip that check.

### Database Configuration

If you need to load config from the database, set `CHATWOOT_CONFIG_SOURCE=database`.
Publish and run the migrations first:

```bash
php artisan vendor:publish --tag="chatwoot-migrations"
php artisan migrate
```

Rows in `chatwoot_configs` (`key` = a config key such as `base_url`, `api_token`, `account_id`) override
`config('chatwoot.*')`. Write them with `ChatwootConfig::set()` (see [PHP API](#php-api)); values are cached for
one hour and `set()` clears the cached entry.

## Routes and permissions

| Method | Route | Middleware | Permission |
|--------|-------|------------|------------|
| GET, HEAD, OPTIONS | `/{prefix}/{any}` | `chatwoot.middleware` | `Chatwoot.Resources.View` |
| POST | `/{prefix}/api/v1/accounts/{account_id}/conversations/{id}/messages` | `chatwoot.middleware` | `Chatwoot.Messages.Send` |
| POST, PUT, PATCH, DELETE | `/{prefix}/{any}` (anything else) | `chatwoot.middleware` | `Chatwoot.Resources.Edit` |

Paths must be plain segments (`A-Z a-z 0-9 _ . -`); percent-encoding, dot segments and empty segments
get 404. Only paths under `api/v1/accounts/{CHATWOOT_ACCOUNT_ID}/` are bridged by default; everything else
(other accounts, `api/v1/profile`, `public/*`, the Platform API) gets 403 unless listed in `allowed_paths`
(`platform/*` is always denied).
Requests to `/{prefix}/{path}` are forwarded to `{CHATWOOT_BASE_URL}/{path}` with the query string,
the JSON body, and the configured `api_access_token`. Create the permissions with
[laravel-authentication](https://github.com/elgiborsolution/laravel-authentication):

```bash
php artisan authentication:sync-permissions Chatwoot.Resources.View Chatwoot.Messages.Send Chatwoot.Resources.Edit
```

Apps without laravel-authentication must define Gates with these names.

## Usage

With the default prefix, a request from your frontend or API client such as

```http
GET /chatwoot/api/v1/accounts/1/conversations?status=open
Authorization: Bearer <your app's api token>
```

is forwarded to `GET {CHATWOOT_BASE_URL}/api/v1/accounts/1/conversations?status=open` with the server's
`api_access_token`. Chatwoot's status code, body and headers (minus hop-by-hop headers and `Set-Cookie`) are returned.
Non-GET requests forward the request body as JSON. Send a message:

```http
POST /chatwoot/api/v1/accounts/1/conversations/42/messages
Content-Type: application/json

{"content": "Hello", "message_type": "outgoing"}
```

## PHP API

Use these to call Chatwoot from your own code (they skip the route's path and permission checks, so
validate input yourself):

```php
use ESolution\Chatwoot\Services\ChatwootBridgeService;
use ESolution\Chatwoot\Services\ChatwootConfig;

// forward(string $method, string $path, array $payload = [], array $headers = []): Illuminate\Http\Client\Response
$response = app(ChatwootBridgeService::class)->forward('GET', 'api/v1/accounts/1/contacts?page=1');
$contacts = $response->json();

ChatwootConfig::set('api_token', 'new-token');   // database source only; stored encrypted
$baseUrl = ChatwootConfig::get('base_url');       // database row if present, else config
```

`forward()` throws the HTTP client's exception on connection errors (it logs method and path only) and
never retries. There is no facade.

## Events

None. The package fires no events and has no Chatwoot webhook endpoint.

## Security notes

- Every bridged request runs with the server-side Chatwoot token, so the route requires
  authentication and a permission by default. Relax only through config.
- The path is validated before the permission check, so it cannot be changed afterwards by encoded
  `?`, `#`, `/`, `\` or `..`. Each `{id}` in the message route matches exactly one segment.
- Non-account paths are denied by default: `api/v1/profile` would return the server token owner's
  access token. Do not add it to `allowed_paths`.
- Only `Accept`, `Accept-Language` and `api_access_token` are forwarded from the client. The app's
  `Authorization` and `Cookie` headers are never sent to Chatwoot; upstream `Set-Cookie` is dropped.
- Errors are logged with method and path only (no payload, headers or query string).
- Outbound calls have timeouts and are never retried.
- With `CHATWOOT_CONFIG_SOURCE=database`, `chatwoot_configs.value` is encrypted with the app key
  (`encrypted` cast); the cache holds only ciphertext. Rotating `APP_KEY` makes stored values unreadable:
  re-save them after a key rotation.
- This package has no Chatwoot webhook endpoint.

## Upgrading

### to 2.0

- The bridge route now uses `['api', 'auth:api']` and checks the permissions above. Create the
  permissions (or Gates), or relax `chatwoot.middleware` / `chatwoot.permissions`.
- Set `CHATWOOT_ACCOUNT_ID`. Only paths under `api/v1/accounts/{id}/` are bridged; list any other path you
  need (e.g. `api/v1/accounts/*`) in `chatwoot.allowed_paths`. Other accounts and the Platform API are no longer reachable, and paths with
  percent-encoding return 404.
- Client headers other than `Accept`, `Accept-Language` and `api_access_token` are no longer forwarded.
- GET requests forward the query string and no longer send a JSON body.
- Requires PHP 8.2+ and Laravel 12 or 13.
- `chatwoot_configs.value` is now encrypted. If you use `CHATWOOT_CONFIG_SOURCE=database`, publish and run
  the new migration, which encrypts existing plaintext rows (safe to re-run; ciphertext is skipped):

  ```bash
  php artisan vendor:publish --tag="chatwoot-migrations"
  php artisan migrate
  ```

  Write values only via `ChatwootConfig::set()` or the model; raw SQL writes must store ciphertext.

## Testing

### In your app

There is no fake. Use `Http::fake` for your Chatwoot host and grant the abilities in the test:

```php
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;

Http::fake(['https://app.chatwoot.com/api/v1/accounts/1/*' => Http::response(['payload' => []], 200)]);
Gate::before(fn ($user, $ability) => str_starts_with($ability, 'Chatwoot.') ? true : null);
config(['chatwoot.account_id' => '1', 'chatwoot.api_token' => 'test-token']);

$this->actingAs($user, 'api')
    ->getJson('/chatwoot/api/v1/accounts/1/contacts')
    ->assertOk();

Http::assertSent(fn ($request) => $request->header('api_access_token')[0] === 'test-token');
```

### This package

```bash
composer test
```

Tests use Orchestra Testbench and PHPUnit (`tests/Feature`, `tests/Unit`). CI runs PHP 8.3 / Laravel 12 and
PHP 8.4 / Laravel 13.

## Postman Collection

A Postman collection is included in the `postman/` directory for easy testing.
