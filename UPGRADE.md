# Upgrade guide

## From 2.x to 3.0

Requires elgibor-solution/laravel-support ^1.1 (installed as a dependency), PHP ^8.3, Laravel 12 or 13.

### Config: routes

The bridge route settings moved into one `routes` block (same defaults: same URL, middleware and no route name):

```diff
-'prefix' => env('CHATWOOT_PREFIX', 'chatwoot'),
-'middleware' => ['api', 'auth:api'],
+'routes' => [
+    'enabled' => true,
+    'prefix' => env('CHATWOOT_PREFIX', 'chatwoot'),
+    'middleware' => ['api', 'auth:api'],
+],
```

`CHATWOOT_PREFIX` is unchanged. Customized removed keys (`prefix` different from `routes.prefix`, which reads the same `CHATWOOT_PREFIX`; `middleware` other than
`['api', 'auth:api']`) throw `LegacyConfigException` until they are moved: on HTTP requests, in queue workers,
`route:cache`/`optimize`/`config:cache` and `migrate`. Only maintenance commands (`package:discover`,
`vendor:publish`, `config:clear`, `cache:clear`, `optimize:clear`, `route:clear`, `about`, `list`, `help`,
`chatwoot:install`) warn instead, so you can fix the config. Untouched values from a 2.x published config (same as
the 2.x defaults) are ignored. Republish (`php artisan chatwoot:install --force`) or apply the diff.

`'routes' => ['enabled' => false]` registers no bridge route (new).

### Responses (optional)

Unchanged by default. Chatwoot's own responses are passed through unchanged in both modes. With
`ELGIBOR_RESPONSE_ENVELOPE=true` the package's own errors use laravel-support's envelope:

```diff
-{"message": "This action is unauthorized."}
+{"status": 403, "message": "This action is unauthorized.", "data": null, "errors": null}
-{"message": ""}
+{"status": 404, "message": "Not found.", "data": null, "errors": null}
-{"message": "Server Error"}
+{"status": 500, "message": "Server error.", "data": null, "errors": null}
```

### Commands

New `php artisan chatwoot:install [--database-config] [--force]`: publishes `chatwoot-config` (and
`chatwoot-migrations` with `--database-config`) and prints the next steps. Existing files are kept unless `--force`.

## From 1.x to 2.0

- The bridge route now uses `['api', 'auth:api']` and checks the permissions (README "Permissions"). Create the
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

