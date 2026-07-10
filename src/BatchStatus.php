<?php

declare(strict_types=1);

namespace LocalVector;

/**
 * Status of an async document upsert batch.
 */
class BatchStatus
{
    public function __construct(
        public readonly string $id,
        public readonly int $total,
        public readonly int $done,
        public readonly int $failed,
        public readonly string $state,
    ) {}

    public function isCompleted(): bool
    {
        return $this->state === 'done' || ($this->done + $this->failed) >= $this->total;
    }

    public function isFailed(): bool
    {
        return $this->failed > 0 && $this->failed >= $this->total;
    }

    public function progress(): float
    {
        if ($this->total === 0) {
            return 1.0;
        }
        return ($this->done + $this->failed) / $this->total;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: (string) ($data['id'] ?? ''),
            total: (int) ($data['total'] ?? 0),
            done: (int) ($data['done'] ?? 0),
            failed: (int) ($data['failed'] ?? 0),
            state: (string) ($data['state'] ?? 'pending'),
        );
    }
}
