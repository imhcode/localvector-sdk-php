<?php

declare(strict_types=1);

namespace LocalVector\Http;

use LocalVector\Exception\ConnectionException;
use LocalVector\Exception\LocalVectorException;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Default PSR-18 transport with automatic JSON encoding, Bearer auth,
 * and configurable retries with exponential backoff.
 */
class Transport
{
    private int $maxRetries;
    private int $retryDelayMs;

    /**
     * @param array<string, string> $headers Extra static headers
     */
    public function __construct(
        private readonly ClientInterface $httpClient,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly string $baseUrl,
        private readonly string $apiKey,
        array $headers = [],
        int $maxRetries = 3,
        int $retryDelayMs = 300,
    ) {
        $this->maxRetries = $maxRetries;
        $this->retryDelayMs = $retryDelayMs;
    }

    /**
     * @param array<string, mixed>|null $body JSON-encodable body
     *
     * @return array<string, mixed>
     *
     * @throws LocalVectorException
     */
    public function request(string $method, string $path, ?array $body = null): array
    {
        $url = $this->baseUrl . $path;
        $attempt = 0;

        while (true) {
            $attempt++;
            try {
                $response = $this->doRequest($method, $url, $body);
            } catch (ClientExceptionInterface $e) {
                if ($attempt <= $this->maxRetries) {
                    usleep($this->backoffMicros($attempt));
                    continue;
                }
                throw new ConnectionException(
                    'Failed to connect to LocalVector: ' . $e->getMessage(),
                    previous: $e,
                );
            }

            $status = $response->getStatusCode();

            // Retry on 5xx (transient server errors)
            if ($status >= 500 && $attempt <= $this->maxRetries) {
                usleep($this->backoffMicros($attempt));
                continue;
            }

            $payload = $this->decodeBody($response);

            if ($status >= 400) {
                $errorCode = $payload['error']['code'] ?? 'unknown';
                $message = $payload['error']['message'] ?? "HTTP {$status}";
                throw LocalVectorException::fromErrorResponse($errorCode, $message, $status);
            }

            return $payload;
        }
    }

    private function doRequest(string $method, string $url, ?array $body): ResponseInterface
    {
        $request = $this->requestFactory->createRequest($method, $url);

        $request = $request
            ->withHeader('Authorization', 'Bearer ' . $this->apiKey)
            ->withHeader('Accept', 'application/json');

        if ($body !== null) {
            $json = json_encode($body, JSON_THROW_ON_ERROR);
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody($this->streamFactory->createStream($json));
        }

        return $this->httpClient->sendRequest($request);
    }

    /** @return array<string, mixed> */
    private function decodeBody(ResponseInterface $response): array
    {
        $body = (string) $response->getBody();
        if ($body === '') {
            return [];
        }

        $decoded = json_decode($body, true);
        if (!is_array($decoded)) {
            // Non-JSON body; wrap as error response so the caller can handle it.
            return ['error' => ['code' => 'unknown', 'message' => $body]];
        }

        return $decoded;
    }

    private function backoffMicros(int $attempt): int
    {
        // Exponential backoff: 300ms, 600ms, 1200ms ...
        return ($this->retryDelayMs * (2 ** ($attempt - 1))) * 1000;
    }
}
