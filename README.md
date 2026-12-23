# `impulsemail/impulsemail-php` (PHP 8.1+)

Official **zero-dependency** PHP 8.1+ SDK (`v0.3.0`) for the full [ImpulseMail](https://impulsemail.io) 73-endpoint REST API (sending, scheduling, Domain Shield / Hosted MTA-STS / TLS-RPT, AI Deliverability Advisor & Google Postmaster / Microsoft SNDS, Pre-Send Validation & Placement Testing, Master Layouts / MJML Compiler / Preference Center, domains & BIMI, webhooks & delivery replay, events, suppressions, DMARC, tracking settings, reports, credentials, inbound routes, team RBAC, and health) plus constant-time HMAC-SHA256 webhook verification (`ext-curl` + `ext-json`). Defaults to `https://api.impulsemail.io` (override with `baseUrl` for self-hosted white-label ImpulseMail servers).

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

- **Emails:** `$client->emails->send($params)`, `batch($messages, $idempotencyKey = null)`, `get($messageUid)`, `cancel($messageUid)`, `resend($messageUid)`, `listScheduled()`
- **Templates:** `$client->templates->list()`, `get($slug)`, `save($slug, $params)`, `delete($slug)`
- **Domains & BIMI:** `$client->domains->list()`, `create($domain, $listUnsubMode = null)`, `get($domain)`, `update($domain, $opts)`, `delete($domain)`, `verify($domain)`, `audit($domain)`, `bimiGet($domain)`, `bimiDelete($domain)`
- **Webhooks:** `$client->webhooks->list()`, `create($url, $events = null)`, `get($id)`, `update($id, $opts)`, `delete($id)`, `test($id, $eventType = null)`, `listDeliveries($id, $limit = null)`, `replayDelivery($deliveryId)`, `replayEvent($id, $eventUid)`, `verify(...)`, `verifyHeaders(...)`, `sign(...)`
- **Events:** `$client->events->list($params = [])` (`type`, `domain`, `recipient`, `message_uid`, `tag`, `limit`, `cursor`)
- **Suppressions:** `$client->suppressions->list($params = [])`, `add($email, $reason = 'manual')`, `remove($email)`
- **DMARC:** `$client->dmarc->reports($params = [])` (`domain`, `days`, `limit`)
- **Settings:** `$client->settings->getTracking()`, `updateTracking($opts)`
- **Reports:** `$client->reports->summary($params = [])`, `charts($params = [])`
- **Testing:** `$client->testing->audit($domain)`
- **Credentials:** `$client->credentials->list()`, `create($opts = [])`, `revoke($id)`
- **Inbound:** `$client->inbound->list()`, `set($domain, $webhookUrl, $enabled = null)`, `delete($domain)`
- **Team:** `$client->team->list()`, `invite($email, $role, $displayName = null)`, `updateRole($id, $role)`, `remove($id)`
- **Health:** `$client->health()` (`GET /healthz`)

## Tests

```bash
php tests/run.php
```
