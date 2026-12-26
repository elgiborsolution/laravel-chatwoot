# Changelog

All notable changes to this project are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [3.0.0] - 2026-12-26

### Breaking
See [UPGRADE.md](UPGRADE.md#from-2x-to-30).
- Route config moved into `routes` (`enabled`, `prefix`, `middleware`); top-level `prefix` and `middleware` removed.
  Customized old values throw `LegacyConfigException` (maintenance commands only warn). Default URL, middleware and
  route name unchanged; `CHATWOOT_PREFIX` unchanged.
- Requires PHP ^8.3 and `elgibor-solution/laravel-support` ^1.1.

### Added
- Optional response envelope (`ELGIBOR_RESPONSE_ENVELOPE=true`, laravel-support): the package's own errors use
  `{status, message, data, errors}`. Off by default (byte-identical to 2.1.0, golden tests); Chatwoot's responses are
  passed through unchanged in both modes.
- `routes.enabled` (false registers no route).
- `php artisan chatwoot:install [--database-config] [--force]`.
- UPGRADE.md, PHPStan level 5 (`composer analyse`, baseline), README lint, Dependabot, CODEOWNERS; CI runs
  PHP 8.3/8.4 × Laravel 12/13.

## [2.1.0] - 2026-12-26

### Added
- `docs/openapi.json`: OpenAPI 3.1 spec of the bridge route (one operation per method, required permission in
  `x-permission`), generated with dedoc/scramble (dev dependency, pinned `0.13.55`) via `tools/openapi.php`.
- `composer openapi` (regenerate) and `composer openapi:check` (fails on drift; runs in CI on PHP 8.4 / Laravel 13).
- Scramble `#[PathParameter]`/`#[Response]` attributes and PHPDoc on `ChatwootBridgeController::handle`
  (attributes are inert at runtime; scramble is not required by apps).

### Removed
- Postman collections (`postman/`): replaced by `docs/openapi.json`.

## [2.0.1] - 2026-12-26

### Added
- `AGENTS.md`, `CLAUDE.md` and `llms.txt`: concise package reference for developers and AI agents.

### Changed
- README: publish tags, usage examples, PHP API (`ChatwootBridgeService`, `ChatwootConfig`), events (none),
  and how to test app code with `Http::fake`.
- `config/chatwoot.php`: `permissions.view` comment now says GET/HEAD/OPTIONS (matches the controller).

## [2.0.0] - 2026-12-25

### Security
- Bridge route now requires authentication (`['api', 'auth:api']`, configurable) and a permission per request:
  `Chatwoot.Resources.View`, `Chatwoot.Messages.Send`, `Chatwoot.Resources.Edit`.
- Bridge path is validated before authorization (no percent-encoding, dot or empty segments); the
  send-message permission matches `api/v1/accounts/{account}/conversations/{id}/messages` only.
- Only paths under `api/v1/accounts/{CHATWOOT_ACCOUNT_ID}/` are bridged; every other path (including
  `api/v1/profile`, which exposes the server token owner's access token) returns 403 unless listed in
  the new `allowed_paths` config (empty by default). `platform/*` is always denied.
- Client `Authorization`/`Cookie` headers are no longer forwarded to Chatwoot; upstream `Set-Cookie` is dropped.
- Error logs no longer contain the request payload.
- `chatwoot_configs.value` (API token) encrypted at rest via the `encrypted` cast; new idempotent migration
  encrypts existing plaintext rows. Cache stores ciphertext only.
- Outbound HTTP calls have timeouts (`CHATWOOT_TIMEOUT`, `CHATWOOT_CONNECT_TIMEOUT`).

### Changed
- GET requests forward the query string and send no body.
- Requires PHP ^8.2 and Laravel ^12.0|^13.0.
- composer license corrected to Apache-2.0 (matches LICENSE).

### Removed
- `.agent/` and `artifacts/` tooling leftovers.

### Added
- PHPUnit config, `composer test`, GitHub Actions CI.
