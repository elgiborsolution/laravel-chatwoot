# Changelog

All notable changes to this project are documented here. Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased] - 2.0.0

### Security
- Bridge route now requires authentication (`['api', 'auth:api']`, configurable) and a permission per request:
  `Chatwoot.Resources.View`, `Chatwoot.Messages.Send`, `Chatwoot.Resources.Edit`.
- Bridge path is validated before authorization (no percent-encoding, dot or empty segments); the
  send-message permission matches `api/v1/accounts/{account}/conversations/{id}/messages` only.
- Only `CHATWOOT_ACCOUNT_ID` is reachable; other `accounts/{id}` and `platform/*` paths return 403.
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
