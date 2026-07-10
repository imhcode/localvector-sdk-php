<?php

declare(strict_types=1);

namespace LocalVector;

/**
 * Configuration for the LocalVector client.
 */
final class Config
{
    public function __construct(
        public readonly string $url,
        public readonly string $apiKey,
        public readonly int $timeout = 10,
        public readonly int $maxRetries = 3,
    ) {}

    /**
     * @param array<string, mixed> $opts
     */
    public static function fromArray(array $opts): self
    {
        return new self(
            url: rtrim((string) ($opts['url'] ?? ''), '/'),
            apiKey: (string) ($opts['api_key'] ?? ''),
            timeout: (int) ($opts['timeout'] ?? 10),
            maxRetries: (int) ($opts['max_retries'] ?? 3),
        );
    }
}
