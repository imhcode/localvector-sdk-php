<?php

declare(strict_types=1);

namespace LocalVector;

class Hit
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $id,
        public readonly float $score,
        public readonly string $content,
        public readonly array $metadata,
        public readonly ?string $source = null,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            score: (float) ($data['score'] ?? 0.0),
            content: (string) ($data['content'] ?? ''),
            metadata: (array) ($data['metadata'] ?? []),
            source: isset($data['source']) ? (string) $data['source'] : null,
        );
    }
}
