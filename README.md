# laravel-chatwoot

Laravel API bridge to chatwoot engine with matching paths and responses.

## Installation

```bash
composer require elgibor-solution/laravel-chatwoot
```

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
Run the migration first:

```bash
php artisan migrate
```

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

```bash
composer test
```

## Postman Collection

A Postman collection is included in the `postman/` directory for easy testing.
