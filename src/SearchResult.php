<?php

declare(strict_types=1);

namespace LocalVector;

/**
 * @phpstan-type MetadataValue scalar|array<string, mixed>|null
 * @phpstan-type FacetMap array<string, array<string, int>>
 */
class SearchResult
{
    /**
     * @param array<int, Hit>    $hits
     * @param array<string, array<string, int>> $facets
     */
    public function __construct(
        /** @var array<int, Hit> */
        public readonly array $hits,
        public readonly int $total,
        public readonly int $page,
        public readonly int $perPage,
        public readonly string $mode,
        public readonly array $facets,
        public readonly int $queryTimeMs,
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $hits = array_map(
            Hit::fromArray(...),
            $data['hits'] ?? [],
        );

        return new self(
            hits: $hits,
            total: (int) ($data['total'] ?? 0),
            page: (int) ($data['page'] ?? 1),
            perPage: (int) ($data['per_page'] ?? 0),
            mode: (string) ($data['mode'] ?? 'hybrid'),
            facets: (array) ($data['facets'] ?? []),
            queryTimeMs: (int) ($data['query_time_ms'] ?? 0),
        );
    }

    /**
     * Convenience accessor for the first hit, or null.
     */
    public function firstHit(): ?Hit
    {
        return $this->hits[0] ?? null;
    }

    /**
     * Convenience accessor: list of document IDs in ranked order.
     *
     * @return array<int, string>
     */
    public function ids(): array
    {
        return array_map(fn (Hit $h) => $h->id, $this->hits);
    }
}
