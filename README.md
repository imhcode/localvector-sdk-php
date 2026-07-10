# LocalVector PHP SDK

Framework-agnostic PHP SDK for [LocalVector](https://github.com/imhcode/localvector) —
the self-hosted semantic search engine.

## Install

```bash
composer require imhcode/sdk
```

## Quick Start

```php
use LocalVector\Client;

$client = Client::fromConfig([
    'url' => 'http://localhost:8787',
    'api_key' => 'lv_live_xxx',
]);

// Create an index
$client->createIndex('posts');

// Index documents
$client->index('posts')->upsert([
    new Document(id: '1', content: 'Laravel tips and tricks'),
    new Document(id: '2', content: 'Rust web performance'),
]);

// Wait for indexing to complete
$client->index('posts')->wait();

// Search
$result = $client->index('posts')->search(
    SearchQuery::create()
        ->query('web development')
        ->mode('hybrid')
        ->pageSize(10)
);

foreach ($result->hits as $hit) {
    echo "{$hit->id}: {$hit->score}\n";
}
```

## Features

- **PSR-18 compatible** — works with Guzzle, Symfony HTTP Client, or any PSR-18 implementation
- **Typed DTOs** — `Document`, `SearchQuery`, `SearchResult`, `Hit`, `BatchStatus`, `IndexInfo`
- **Hybrid search** — semantic, keyword, and RRF fusion modes
- **Fluent query builder** — filters, facets, pagination, semantic weight tuning
- **Retry with backoff** — automatic retries on 5xx and connection errors
- **Typed exceptions** — `AuthenticationException`, `NotFoundException`, `ValidationException`, etc.

## Requirements

- PHP >= 8.1
- A PSR-18 HTTP client implementation (Guzzle recommended)
- A PSR-17 HTTP factory implementation (Nyholm/PSR-7 recommended)

## Framework Integrations

- **Laravel**: [`imhcode/laravel`](https://github.com/imhcode/localvector-laravel) — Scout driver, Artisan commands, Facade

## Testing

```bash
composer install
composer test
```

For live engine integration tests, start the LocalVector engine and run:

```bash
LOCALVECTOR_URL=http://localhost:8787 \
LOCALVECTOR_API_KEY=lv_live_xxx \
vendor/bin/phpunit --filter LiveEngine
```

## License

MIT
