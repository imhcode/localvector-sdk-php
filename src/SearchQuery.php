<?php

declare(strict_types=1);

namespace LocalVector;

/**
 * Fluent builder for search queries.
 */
class SearchQuery
{
    private ?string $query = null;
    /** @var array<int, float>|null */
    private ?array $vector = null;
    private string $mode = 'hybrid';
    private int $topK = 10;
    private int $page = 0;
    private int $pageSize = 20;
    private float $semanticWeight = 0.5;
    /** @var array<string, mixed> */
    private array $filters = [];
    /** @var array<int, string> */
    private array $facets = [];

    public static function create(): self
    {
        return new self();
    }

    public function query(string $query): self
    {
        $this->query = $query;
        return $this;
    }

    /** @param array<int, float> $vector */
    public function vector(array $vector): self
    {
        $this->vector = $vector;
        return $this;
    }

    public function mode(string $mode): self
    {
        $this->mode = $mode;
        return $this;
    }

    public function topK(int $topK): self
    {
        $this->topK = $topK;
        return $this;
    }

    public function page(int $page): self
    {
        $this->page = $page;
        return $this;
    }

    public function pageSize(int $pageSize): self
    {
        $this->pageSize = $pageSize;
        return $this;
    }

    public function semanticWeight(float $weight): self
    {
        $this->semanticWeight = $weight;
        return $this;
    }

    public function filter(string $field, mixed $value): self
    {
        $this->filters[$field] = $value;
        return $this;
    }

    /** @param array<string, mixed> $filters */
    public function filters(array $filters): self
    {
        $this->filters = array_merge($this->filters, $filters);
        return $this;
    }

    /** @param array<int, string> $fields */
    public function facets(array $fields): self
    {
        $this->facets = array_merge($this->facets, $fields);
        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $payload = [
            'mode' => $this->mode,
            'top_k' => $this->topK,
            'page' => $this->page,
            'page_size' => $this->pageSize,
            'semantic_weight' => $this->semanticWeight,
            'filters' => (object) $this->filters,
            'facets' => $this->facets,
        ];

        if ($this->query !== null) {
            $payload['query'] = $this->query;
        }

        if ($this->vector !== null) {
            $payload['vector'] = $this->vector;
        }

        return $payload;
    }
}
