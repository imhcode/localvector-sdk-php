<?php

declare(strict_types=1);

namespace LocalVector;

/**
 * Represents an index's metadata returned by the engine.
 */
class IndexInfo
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly int $dimensions,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            name: (string) ($data['name'] ?? ''),
            dimensions: (int) ($data['dimensions'] ?? 0),
        );
    }
}
