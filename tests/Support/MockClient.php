<?php

declare(strict_types=1);

namespace LocalVector\Tests\Support;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Message\RequestInterface;

/**
 * Test helper: records requests and returns canned responses via Guzzle.
 *
 * Usage:
 *   $mock = MockClient::make();
 *   $mock->enqueue(200, ['status' => 'ok']);
 *   $client = $mock->client();
 *   $data = $client->ping();
 *   $mock->assertSent('GET', '/health');
 */
class MockClient
{
    private MockHandler $handler;
    private HandlerStack $stack;

    /** @var array<int, array{request: RequestInterface, body: ?array<mixed>}> */
    public array $sent = [];

    public function __construct()
    {
        $this->handler = new MockHandler();
        $this->stack = HandlerStack::create($this->handler);

        $historyTap = Middleware::tap(function (RequestInterface $request) {
            $body = null;
            $raw = (string) $request->getBody();
            if ($raw !== '') {
                $body = json_decode($raw, true);
            }
            $this->sent[] = ['request' => $request, 'body' => $body];
        });
        $this->stack->push($historyTap);
    }

    public static function make(): self
    {
        return new self();
    }

    /** @param array<string, mixed> $body */
    public function enqueue(int $status, array $body): self
    {
        $this->handler->append(new Response($status, ['Content-Type' => 'application/json'], json_encode($body)));
        return $this;
    }

    public function enqueueRaw(int $status, string $body): self
    {
        $this->handler->append(new Response($status, [], $body));
        return $this;
    }

    public function client(string $url = 'http://mock:8787', string $apiKey = 'test-key'): \LocalVector\Client
    {
        $guzzle = new \GuzzleHttp\Client(['handler' => $this->stack]);
        $factory = new HttpFactory();

        $transport = new \LocalVector\Http\Transport(
            httpClient: $guzzle,
            requestFactory: $factory,
            streamFactory: $factory,
            baseUrl: $url,
            apiKey: $apiKey,
            maxRetries: 0,
        );

        return new \LocalVector\Client($transport);
    }

    public function assertSent(string $method, string $path): void
    {
        foreach ($this->sent as $entry) {
            if ($entry['request']->getMethod() === $method && $entry['request']->getUri()->getPath() === $path) {
                return;
            }
        }
        throw new \PHPUnit\Framework\AssertionFailedError("Expected {$method} {$path} was not sent");
    }

    public function lastRequest(): RequestInterface
    {
        if (empty($this->sent)) {
            throw new \RuntimeException('No request was sent');
        }
        return $this->sent[count($this->sent) - 1]['request'];
    }

    /** @return ?array<mixed> */
    public function lastBody(): ?array
    {
        if (empty($this->sent)) {
            return null;
        }
        return $this->sent[count($this->sent) - 1]['body'];
    }

    public function requestCount(): int
    {
        return count($this->sent);
    }
}
