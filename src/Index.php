<?php

declare(strict_types=1);

namespace LocalVector;

use LocalVector\Exception\LocalVectorException;
use LocalVector\Http\Transport;

/**
 * Index-scoped operations handle.
 *
 * $result = $lv->index('articles')
 *     ->upsert([
 *         Document::fromArray(['id' => '1', 'content' => '...']),
 *     ])
 *     ->search('semantic query');
 */
class Index
{
    private const POLL_INTERVAL_MS = 500;

    public function __construct(
        private readonly Transport $transport,
        private readonly string $name,
    ) {}

    /**
     * Synchronously upsert documents (blocks until done).
     *
     * In engine memory-mode, upserts are synchronous.
     * In pgvector mode, this calls upsertAsync() then wait().
     *
     * @param array<int, Document|array<string, mixed>> $documents
     */
    public function upsert(array $documents): BatchStatus
    {
        $docs = $this->normalizeDocuments($documents);
        $response = $this->doUpsert($docs);

        // If async, poll until complete
        if (isset($response['batch_id']) && $response['state'] !== 'done') {
            return $this->wait($response['batch_id']);
        }

        return BatchStatus::fromArray([
            'id' => $response['batch_id'] ?? 'sync',
            'total' => $response['total'] ?? count($docs),
            'done' => $response['done'] ?? count($docs),
            'failed' => 0,
            'state' => $response['state'] ?? 'done',
        ]);
    }

    /**
     * Asynchronously upsert documents (returns batch_id immediately).
     *
     * @param array<int, Document|array<string, mixed>> $documents
     */
    public function upsertAsync(array $documents): BatchStatus
    {
        $docs = $this->normalizeDocuments($documents);
        $response = $this->doUpsert($docs);

        return BatchStatus::fromArray([
            'id' => $response['batch_id'] ?? 'sync',
            'total' => $response['total'] ?? count($docs),
            'done' => $response['done'] ?? 0,
            'failed' => 0,
            'state' => $response['state'] ?? 'done',
        ]);
    }

    /**
     * Wait for a batch to complete, polling the engine.
     *
     * @throws LocalVectorException If the batch fails or times out.
     */
    public function wait(string $batchId, ?float $timeoutSeconds = 30.0): BatchStatus
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (true) {
            $status = $this->getBatch($batchId);

            if ($status->isCompleted()) {
                return $status;
            }

            if (microtime(true) >= $deadline) {
                throw new LocalVectorException(
                    "Batch {$batchId} did not complete within {$timeoutSeconds}s"
                );
            }

            usleep(self::POLL_INTERVAL_MS * 1000);
        }
    }

    /**
     * Search this index.
     *
     * Accepts either a SearchQuery builder or a raw array.
     *
     * @param SearchQuery|array<string, mixed>|string $query
     */
    public function search(SearchQuery|array|string $query): SearchResult
    {
        $payload = match (true) {
            is_string($query) => SearchQuery::create()->query($query)->toArray(),
            $query instanceof SearchQuery => $query->toArray(),
            is_array($query) => $query,
        };

        $data = $this->transport->request(
            'POST',
            '/indexes/' . urlencode($this->name) . '/search',
            $payload,
        );

        return SearchResult::fromArray($data);
    }

    /**
     * Delete a document by ID.
     */
    public function delete(string $documentId): bool
    {
        $data = $this->transport->request(
            'DELETE',
            '/indexes/' . urlencode($this->name) . '/documents/' . urlencode($documentId),
        );

        return (bool) ($data['deleted'] ?? false);
    }

    /**
     * Get the status of an async batch.
     */
    public function getBatch(string $batchId): BatchStatus
    {
        $data = $this->transport->request(
            'GET',
            '/indexes/' . urlencode($this->name) . '/batches/' . urlencode($batchId),
        );

        return BatchStatus::fromArray($data);
    }

    /**
     * Get info about this index.
     */
    public function info(): IndexInfo
    {
        $data = $this->transport->request('GET', '/indexes/' . urlencode($this->name));

        return IndexInfo::fromArray($data);
    }

    // ===============================================================
    // Internals
    // ===============================================================

    /**
     * @param array<int, Document|array<string, mixed>> $documents
     *
     * @return array<int, Document>
     */
    private function normalizeDocuments(array $documents): array
    {
        return array_map(function (Document|array $d): Document {
            if ($d instanceof Document) {
                return $d;
            }

            return Document::fromArray($d);
        }, $documents);
    }

    /**
     * @param array<int, Document> $documents
     *
     * @return array<string, mixed>
     */
    private function doUpsert(array $documents): array
    {
        $payload = [
            'documents' => array_map(fn (Document $d) => $d->toArray(), $documents),
        ];

        return $this->transport->request(
            'POST',
            '/indexes/' . urlencode($this->name) . '/documents',
            $payload,
        );
    }
}
