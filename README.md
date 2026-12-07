# `impulsemail/impulsemail-php` (PHP 8.1+)

Zero-dependency PHP 8.1+ SDK for the ImpulseMail HTTP API and signed webhooks (`ext-curl` + `ext-json`).

## Quickstart

```php
<?php

use ImpulseMail\Sdk\Client;

$client = new Client(
    apiKey: getenv('IMPULSEMAIL_API_KEY') ?: 'imk_live_xxx',
    baseUrl: getenv('IMPULSEMAIL_BASE_URL') ?: 'https://mail.example.com',
);

$sent = $client->emails->send([
    'from' => 'Acme <hello@example.com>',
    'to' => 'user@example.org',
    'subject' => 'Welcome aboard',
    'html' => '<h1>Hello!</h1>',
    'text' => 'Hello!',
    'tags' => ['campaign' => 'onboarding'],
    'idempotency_key' => 'welcome-user-42',
]);

echo $sent['message_uid'];
```

## API

- `$client->emails->send(array $params)` — `POST /v1/send`
- `$client->emails->batch(array $messages, ?string $idempotencyKey = null)` — `POST /v1/send/batch`
- `$client->emails->get(string $messageUid)` — `GET /v1/messages/{messageUid}`
- `$client->emails->cancel(string $messageUid)` — `DELETE /v1/messages/{messageUid}/schedule`
- `$client->emails->resend(string $messageUid)` — `POST /v1/messages/{messageUid}/resend`
- `$client->emails->listScheduled()` — `GET /v1/scheduled`
- `$client->templates->list()` — `GET /v1/templates`
- `$client->templates->get(string $slug)` — `GET /v1/templates/{slug}`
- `$client->templates->save(string $slug, array $params)` — `POST /v1/templates`
- `$client->templates->delete(string $slug)` — `DELETE /v1/templates/{slug}`
- `$client->domains->list()` — `GET /v1/domains`
- `$client->webhooks->verify(string $rawBody, string|int $timestamp, string $signature, string $secret, int $toleranceSeconds = 300)`

## Tests

```bash
php tests/run.php
```
