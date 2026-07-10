<?php

declare(strict_types=1);

namespace LocalVector\Tests;

use LocalVector\Tests\Support\MockClient;
use LocalVector\Exception\NotFoundException;
use LocalVector\Exception\AuthenticationException;
use LocalVector\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    public function testPing(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, ['status' => 'ok', 'service' => 'localvector']);

        $data = $mock->client()->ping();

        $this->assertSame('ok', $data['status']);
        $mock->assertSent('GET', '/health');
    }

    public function testVersion(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, ['service' => 'localvector', 'version' => '0.0.1']);

        $data = $mock->client()->version();

        $this->assertSame('0.0.1', $data['version']);
    }

    public function testCreateIndex(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(201, [
            'id' => 'abc-123',
            'name' => 'articles',
            'dimensions' => 768,
        ]);

        $info = $mock->client()->createIndex('articles', 768);

        $this->assertSame('articles', $info->name);
        $this->assertSame(768, $info->dimensions);

        $body = $mock->lastBody();
        $this->assertSame('articles', $body['name']);
        $this->assertSame(768, $body['dimensions']);
    }

    public function testListIndexes(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, [
            ['id' => 'a', 'name' => 'articles', 'dimensions' => 768],
            ['id' => 'b', 'name' => 'products', 'dimensions' => 512],
        ]);

        $indexes = $mock->client()->listIndexes();

        $this->assertCount(2, $indexes);
        $this->assertSame('articles', $indexes[0]->name);
        $this->assertSame('products', $indexes[1]->name);
    }

    public function testGetIndex(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, ['id' => 'x', 'name' => 'articles', 'dimensions' => 64]);

        $info = $mock->client()->getIndex('articles');

        $this->assertSame('articles', $info->name);
        $mock->assertSent('GET', '/indexes/articles');
    }

    public function testDeleteIndex(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(200, ['deleted' => true]);

        $mock->client()->deleteIndex('articles');

        $mock->assertSent('DELETE', '/indexes/articles');
        $this->assertCount(1, $mock->sent);
    }

    public function testError404ThrowsNotFound(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(404, ['error' => ['code' => 'index_not_found', 'message' => 'index not found: foo']]);

        $this->expectException(NotFoundException::class);
        $this->expectExceptionMessage('index not found: foo');

        $mock->client()->getIndex('foo');
    }

    public function testError401ThrowsAuth(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(401, ['error' => ['code' => 'unauthorized', 'message' => 'invalid API key']]);

        $this->expectException(AuthenticationException::class);

        $mock->client()->listIndexes();
    }

    public function testError400ThrowsValidation(): void
    {
        $mock = MockClient::make();
        $mock->enqueue(400, ['error' => ['code' => 'bad_request', 'message' => 'invalid name']]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('invalid name');

        $mock->client()->createIndex('');
    }
}
