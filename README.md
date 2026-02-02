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

### Database Configuration

If you need to load config from the database, set `CHATWOOT_CONFIG_SOURCE=database`.
Run the migration first:

```bash
php artisan migrate
```

## Usage

Once configured, all requests to `/{prefix}/api/v1/*` will be bridged to your Chatwoot instance. The payload, method, and headers (including `api_access_token`) will be handled automatically.

## Postman Collection

A Postman collection is included in the `postman/` directory for easy testing.
