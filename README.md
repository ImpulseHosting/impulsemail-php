# `impulsemail/impulsemail-php` (PHP 8.1+)

Official **zero-dependency** PHP 8.1+ SDK for the [ImpulseMail](https://impulsemail.io) transactional email REST API (11 sending, scheduling, template, and domain endpoints) and constant-time HMAC-SHA256 webhook verification (`ext-curl` + `ext-json`). Defaults to `https://api.impulsemail.io` (override with `baseUrl` for self-hosted white-label ImpulseMail servers).

- **Website & Pricing:** [impulsemail.io](https://impulsemail.io) · [Compare vs. Postmark / SendGrid / Mailgun](https://impulsemail.io/compare)
- **Framework Guides:** [Laravel Setup](https://impulsemail.io/integrations/laravel) · [PHP & Symfony Mailer](https://impulsemail.io/integrations/php-symfony) · [WordPress & WooCommerce](https://impulsemail.io/integrations/wordpress)
- **Free Deliverability Tools:** [DNS Grader](https://impulsemail.io/tools/dns-check) · [BIMI SVG Converter](https://impulsemail.io/tools/bimi-converter) · [DMARC XML Viewer](https://impulsemail.io/tools/dmarc-viewer) · [SMTP Bounce Decoder](https://impulsemail.io/tools/smtp-codes)
- **Full Documentation:** [docs.impulsemail.io/developers/sdks](https://docs.impulsemail.io/developers/sdks)

## Install

```bash
composer require impulsemail/impulsemail-php
```

## Quickstart

```php
<?php

use ImpulseMail\Sdk\Client;

// Defaults to https://api.impulsemail.io automatically
$client = new Client(apiKey: getenv('IMPULSEMAIL_API_KEY') ?: 'imk_live_xxx');

$sent = $client->emails->send([
    'from' => 'Acme <hello@example.com>',
    'to' => 'user@example.org', // or 'delivered@sink.test' in CI (0 quota burn)
    'subject' => 'Welcome aboard',
    'stream' => 'transactional',
    'list_unsubscribe' => false,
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
