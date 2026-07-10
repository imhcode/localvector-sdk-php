<?php

declare(strict_types=1);

namespace LocalVector\Tests;

use LocalVector\Client;
use LocalVector\Exception\AuthenticationException;
use LocalVector\Exception\NotFoundException;
use LocalVector\SearchQuery;
use PHPUnit\Framework\TestCase;

/**
 * End-to-end test against a real running LocalVector engine.
 * All tests run in a single method to guarantee sequential ordering.
 */
class LiveEngineTest extends TestCase
{
    private static ?int $enginePid = null;
    private static int $port;
    private static Client $client;
    private static string $key = 'e2e-php-key';

    public static function setUpBeforeClass(): void
    {
        self::$port = 9876;

        $binary = self::findBinary();
        if ($binary === null) {
            self::markTestSkipped('Engine binary not found. Run: cargo build -p localvector');
        }

        $cmd = sprintf(
            'LOCALVECTOR_BACKEND=memory LOCALVECTOR_DATABASE_URL=postgres://x:x@localhost/x ' .
            'LOCALVECTOR_ADMIN_API_KEY=%s LOCALVECTOR_PORT=%d %s',
            escapeshellarg(self::$key),
            self::$port,
            escapeshellarg($binary)
        );

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', sys_get_temp_dir() . '/lv-e2e-php.log', 'a'],
            2 => ['file', sys_get_temp_dir() . '/lv-e2e-php.err', 'a'],
        ];

        $process = proc_open($cmd . ' & echo $!', $descriptors, $pipes);
        if (!is_resource($process)) {
            self::markTestSkipped('Failed to start engine binary');
        }

        usleep(200000);

        $output = [];
        exec('pgrep -f ' . escapeshellarg(basename($binary)), $output);
        self::$enginePid = (int) ($output[0] ?? 0);

        self::$client = Client::fromArray([
            'url' => 'http://localhost:' . self::$port,
            'api_key' => self::$key,
            'timeout' => 3,
            'max_retries' => 0,
        ]);

        $start = microtime(true);
        $maxWait = 15.0;
        $lastError = '';
        while (microtime(true) - $start < $maxWait) {
            try {
                $health = self::$client->ping();
                if (($health['status'] ?? '') === 'ok') {
                    fwrite(STDERR, "\n[E2E] Engine ready on port " . self::$port . "\n");
                    return;
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
            }
            usleep(200000);
        }

        self::killEngine();
        self::markTestSkipped("Engine did not start within {$maxWait}s: {$lastError}");
    }

    public static function tearDownAfterClass(): void
    {
        self::killEngine();
    }

    private static function killEngine(): void
    {
        if (self::$enginePid) {
            @exec('kill ' . self::$enginePid . ' 2>/dev/null');
            usleep(100000);
            @exec('kill -9 ' . self::$enginePid . ' 2>/dev/null');
        }
    }

    private static function findBinary(): ?string
    {
        $paths = [
            __DIR__ . '/../../engine/target/debug/localvector',
            __DIR__ . '/../../engine/target/release/localvector',
            getcwd() . '/../engine/target/debug/localvector',
        ];

        foreach ($paths as $path) {
            $real = realpath($path);
            if ($real !== false && is_executable($real)) {
                return $real;
            }
        }
        return null;
    }

    // ===================================================================
    // Single sequential test covering the full workflow
    // ===================================================================

    public function testFullWorkflow(): void
    {
        // 1. Ping
        $health = self::$client->ping();
        $this->assertSame('ok', $health['status']);
        $this->assertSame('memory', $health['backend']);

        // 2. Version
        $version = self::$client->version();
        $this->assertSame('localvector', $version['service']);

        // 3. Create index
        $info = self::$client->createIndex('articles', 64);
        $this->assertSame('articles', $info->name);
        $this->assertSame(64, $info->dimensions);

        // 4. List indexes
        $indexes = self::$client->listIndexes();
        $this->assertCount(1, $indexes);

        // 5. Get single index
        $info2 = self::$client->getIndex('articles');
        $this->assertSame('articles', $info2->name);

        // 6. Upsert documents
        $idx = self::$client->index('articles');
        $status = $idx->upsert([
            ['id' => '1', 'content' => 'Laravel PHP framework for web artisans', 'metadata' => ['cat' => 'php']],
            ['id' => '2', 'content' => 'Rust systems programming language', 'metadata' => ['cat' => 'systems']],
            ['id' => '3', 'content' => 'PostgreSQL open source database', 'metadata' => ['cat' => 'database']],
        ]);
        $this->assertSame(3, $status->done);

        // 7. Semantic search
        $result = $idx->search('php framework');
        $this->assertGreaterThanOrEqual(1, $result->total);
        $this->assertNotNull($result->firstHit());

        // 8. Keyword search
        $result = $idx->search(
            SearchQuery::create()->query('database')->mode('keyword')
        );
        $this->assertSame(1, $result->total);
        $this->assertSame('3', $result->hits[0]->id);
        $this->assertSame('keyword', $result->hits[0]->source);

        // 9. Hybrid search — use a query that both semantic and keyword can match
        $result = $idx->search(
            SearchQuery::create()->query('rust')->mode('hybrid')->topK(3)
        );
        $this->assertGreaterThanOrEqual(1, $result->total);

        // 10. Facets
        $result = $idx->search(
            SearchQuery::create()->query('rust')->mode('keyword')->topK(10)->facets(['cat'])
        );
        $this->assertArrayHasKey('cat', $result->facets);
        $this->assertSame(1, $result->facets['cat']['systems'] ?? 0);

        // 11. Metadata filter
        $result = $idx->search(
            SearchQuery::create()->query('rust')->mode('keyword')->topK(10)->filter('cat', 'systems')
        );
        $this->assertSame(1, $result->total);
        $this->assertSame('2', $result->hits[0]->id);

        // 12. Upsert more docs for pagination
        $idx->upsert([
            ['id' => '4', 'content' => 'Tokio async Rust runtime', 'metadata' => ['cat' => 'systems']],
            ['id' => '5', 'content' => 'Vue.js reactive frontend', 'metadata' => ['cat' => 'frontend']],
            ['id' => '6', 'content' => 'React hooks guide', 'metadata' => ['cat' => 'frontend']],
        ]);

        // 13. Pagination
        $page1 = $idx->search(
            SearchQuery::create()->query('rust')->mode('keyword')->topK(10)->page(1)->pageSize(2)
        );
        $this->assertSame(1, $page1->page);
        $this->assertCount(2, $page1->hits); // 2 docs match "rust"

        $page2 = $idx->search(
            SearchQuery::create()->query('rust')->mode('keyword')->topK(10)->page(2)->pageSize(2)
        );
        $this->assertSame(2, $page2->page);
        $this->assertCount(0, $page2->hits); // only 2 results, page 2 is empty

        // 14. Delete document
        $deleted = $idx->delete('1');
        $this->assertTrue($deleted);

        $result = $idx->search(
            SearchQuery::create()->query('rust')->mode('keyword')->topK(10)
        );
        $this->assertSame(2, $result->total);

        // 15. Index not found
        $this->expectException(NotFoundException::class);
        self::$client->getIndex('does-not-exist');
        // reset for remaining test code (below won't run because of exception, but next method handles it)
    }

    public function testUnauthenticatedRequest(): void
    {
        $badClient = Client::fromArray([
            'url' => 'http://localhost:' . self::$port,
            'api_key' => 'wrong-key',
            'timeout' => 2,
            'max_retries' => 0,
        ]);

        $this->expectException(AuthenticationException::class);
        $badClient->listIndexes();
    }
}
