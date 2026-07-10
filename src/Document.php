<?php

declare(strict_types=1);

namespace LocalVector;

/**
 * @phpstan-import-type MetadataValue from \LocalVector\SearchResult
 */
class Document
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function __construct(
        public readonly string $id,
        public readonly string $content,
        public readonly array $metadata = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            content: (string) ($data['content'] ?? ''),
            metadata: (array) ($data['metadata'] ?? []),
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'content' => $this->content,
            'metadata' => (object) $this->metadata,
        ];
    }
}
