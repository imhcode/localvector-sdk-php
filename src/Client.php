<?php

declare(strict_types=1);

namespace LocalVector;

use LocalVector\Exception\LocalVectorException;
use LocalVector\Http\Transport;

/**
 * Main entry point for the LocalVector PHP SDK.
 *
 * Usage:
 *   $lv = Client::fromConfig(['url' => 'http://localhost:8787', 'api_key' => 'xxx']);
 *   $index = $lv->index('articles');
 *   $result = $index->search('laravel tips');
 *
 * The client is framework-agnostic. Inject your own PSR-18 client and PSR-17
 * factories via the constructor, or use fromArray() for auto-detection.
 */
class Client
{
    public function __construct(
        private readonly Transport $transport,
    ) {}

    /**
     * @param array<string, mixed> $config Keys: url, api_key, timeout, max_retries
     */
    public static function fromArray(array $config): self
    {
        return self::fromConfig(Config::fromArray($config));
    }

    public static function fromConfig(Config $config): self
    {
        [$httpClient, $requestFactory, $streamFactory] = self::discoverFactories($config);

        $transport = new Transport(
            httpClient: $httpClient,
            requestFactory: $requestFactory,
            streamFactory: $streamFactory,
            baseUrl: $config->url,
            apiKey: $config->apiKey,
            maxRetries: $config->maxRetries,
        );

        return new self($transport);
    }

    /**
     * Get an index-scoped handle for upsert/search/delete operations.
     */
    public function index(string $name): Index
    {
        return new Index($this->transport, $name);
    }

    /**
     * Check engine health. Returns the decoded health payload.
     *
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->transport->request('GET', '/health');
    }

    /**
     * Get engine version info.
     *
     * @return array<string, mixed>
     */
    public function version(): array
    {
        return $this->transport->request('GET', '/version');
    }

    /**
     * Create a new index.
     */
    public function createIndex(string $name, ?int $dimensions = null): IndexInfo
    {
        $body = ['name' => $name];
        if ($dimensions !== null) {
            $body['dimensions'] = $dimensions;
        }

        $data = $this->transport->request('POST', '/indexes', $body);

        return IndexInfo::fromArray($data);
    }

    /**
     * List all indexes.
     *
     * @return array<int, IndexInfo>
     */
    public function listIndexes(): array
    {
        $data = $this->transport->request('GET', '/indexes');

        return array_map(IndexInfo::fromArray(...), $data);
    }

    /**
     * Get info about a specific index.
     */
    public function getIndex(string $name): IndexInfo
    {
        $data = $this->transport->request('GET', '/indexes/' . urlencode($name));

        return IndexInfo::fromArray($data);
    }

    /**
     * Delete an index.
     */
    public function deleteIndex(string $name): void
    {
        $this->transport->request('DELETE', '/indexes/' . urlencode($name));
    }

    public function getTransport(): Transport
    {
        return $this->transport;
    }

    // ===============================================================
    // Auto-discovery of PSR implementations
    // ===============================================================

    /**
     * @return array{0: \Psr\Http\Client\ClientInterface, 1: \Psr\Http\Message\RequestFactoryInterface, 2: \Psr\Http\Message\StreamFactoryInterface}
     */
    private static function discoverFactories(Config $config): array
    {
        // Try Guzzlehttp
        if (class_exists(\GuzzleHttp\Client::class)) {
            $guzzle = new \GuzzleHttp\Client([
                'timeout' => $config->timeout,
            ]);
            $factory = new \GuzzleHttp\Psr7\HttpFactory();

            return [$guzzle, $factory, $factory];
        }

        // Try nyholm/psr7
        if (class_exists(\Nyholm\Psr7\Factory\Psr17Factory::class)) {
            $factory = new \Nyholm\Psr7\Factory\Psr17Factory();
            if (class_exists(\Nyholm\Psr7\Client\HttplugClient::class)) {
                $client = new \Nyholm\Psr7\Client\HttplugClient($factory, $factory);

                return [$client, $factory, $factory];
            }
        }

        throw new LocalVectorException(
            'No PSR-18 HTTP client found. Install guzzlehttp/guzzle or nyholm/psr7 + a PSR-18 client.'
        );
    }
}
