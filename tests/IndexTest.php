<?php

declare(strict_types=1);

namespace LocalVector\Tests;

use LocalVector\BatchStatus;
use LocalVector\Document;
use LocalVector\SearchQuery;
use LocalVector\Tests\Support\MockClient;
use PHPUnit\Framework\TestCase;

class IndexTest extends TestCase
{
    public function testUpsertSync(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, [
            'batch_id' => null,
            'total' => 2,
            'done' => 2,
            'state' => 'done',
        ]);

        $status = $mock->client()->index('articles')->upsert([
            new Document('1', 'Hello world', ['lang' => 'en']),
            ['id' => '2', 'content' => 'Foo bar', 'metadata' => []],
        ]);

        $this->assertTrue($status->isCompleted());
        $this->assertSame(2, $status->total);
        $this->assertSame(2, $status->done);

        $body = $mock->lastBody();
        $this->assertCount(2, $body['documents']);
        $this->assertSame('1', $body['documents'][0]['id']);
        $this->assertSame('Hello world', $body['documents'][0]['content']);
    }

    public function testUpsertAsync(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(202, [
            'batch_id' => 'batch-abc',
            'total' => 3,
            'done' => 0,
            'state' => 'pending',
        ]);

        $status = $mock->client()->index('articles')->upsertAsync([
            ['id' => '1', 'content' => 'a'],
            ['id' => '2', 'content' => 'b'],
            ['id' => '3', 'content' => 'c'],
        ]);

        $this->assertFalse($status->isCompleted());
        $this->assertSame('batch-abc', $status->id);
    }

    public function testWaitPollsUntilDone(): void
    {
        $mock = MockClient::make();
        // First poll: pending
        $mock->enqueue(200, ['id' => 'b1', 'total' => 2, 'done' => 0, 'failed' => 0, 'state' => 'pending']);
        // Second poll: done
        $mock->enqueue(200, ['id' => 'b1', 'total' => 2, 'done' => 2, 'failed' => 0, 'state' => 'done']);

        $status = $mock->client()->index('articles')->wait('b1', 5.0);

        $this->assertTrue($status->isCompleted());
        $this->assertSame(2, $status->done);
        $this->assertSame(2, $mock->requestCount()); // two GET requests
    }

    public function testSearchWithString(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, [
            'hits' => [
                ['id' => '1', 'score' => 0.95, 'content' => 'Laravel tips', 'metadata' => [], 'source' => 'hybrid'],
            ],
            'total' => 1,
            'page' => 1,
            'per_page' => 1,
            'mode' => 'hybrid',
            'facets' => [],
            'query_time_ms' => 5,
        ]);

        $result = $mock->client()->index('articles')->search('laravel tips');

        $this->assertCount(1, $result->hits);
        $this->assertSame('1', $result->hits[0]->id);
        $this->assertSame(0.95, $result->hits[0]->score);
        $this->assertSame('Laravel tips', $result->hits[0]->content);
        $this->assertSame(['1'], $result->ids());
    }

    public function testSearchWithBuilder(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, [
            'hits' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 10,
            'mode' => 'semantic',
            'facets' => ['category' => ['php' => 5]],
            'query_time_ms' => 2,
        ]);

        $query = SearchQuery::create()
            ->query('php framework')
            ->mode('semantic')
            ->topK(10)
            ->filter('category', 'php')
            ->facets(['category']);

        $result = $mock->client()->index('articles')->search($query);

        $body = $mock->lastBody();
        $this->assertSame('php framework', $body['query']);
        $this->assertSame('semantic', $body['mode']);
        $this->assertSame('php', $body['filters']['category']);
        $this->assertContains('category', $body['facets']);
    }

    public function testSearchWithRawArray(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, [
            'hits' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 20,
            'mode' => 'keyword',
            'facets' => [],
            'query_time_ms' => 1,
        ]);

        $mock->client()->index('articles')->search([
            'query' => 'test',
            'mode' => 'keyword',
            'page' => 1,
            'page_size' => 20,
        ]);

        $body = $mock->lastBody();
        $this->assertSame('keyword', $body['mode']);
        $this->assertSame(20, $body['page_size']);
    }

    public function testDeleteDocument(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, ['deleted' => true, 'id' => '42']);

        $deleted = $mock->client()->index('articles')->delete('42');

        $this->assertTrue($deleted);
        $mock->assertSent('DELETE', '/indexes/articles/documents/42');
    }

    public function testDeleteDocumentNotFound(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, ['deleted' => false, 'id' => '999']);

        $deleted = $mock->client()->index('articles')->delete('999');

        $this->assertFalse($deleted);
    }

    public function testGetBatchStatus(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, [
            'id' => 'batch-1',
            'total' => 10,
            'done' => 7,
            'failed' => 1,
            'state' => 'pending',
        ]);

        $status = $mock->client()->index('articles')->getBatch('batch-1');

        $this->assertSame(7, $status->done);
        $this->assertSame(1, $status->failed);
        $this->assertFalse($status->isCompleted());
        $this->assertEqualsWithDelta(0.8, $status->progress(), 0.001);
    }

    public function testBatchStatusCompleted(): void
    {
        $status = new BatchStatus('b1', 5, 5, 0, 'done');
        $this->assertTrue($status->isCompleted());
        $this->assertSame(1.0, $status->progress());
    }

    public function testBatchStatusFailed(): void
    {
        $status = new BatchStatus('b1', 5, 0, 5, 'done');
        $this->assertTrue($status->isCompleted());
        $this->assertTrue($status->isFailed());
    }
}
