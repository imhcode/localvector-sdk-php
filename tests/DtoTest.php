<?php

declare(strict_types=1);

namespace LocalVector\Tests;

use LocalVector\Document;
use LocalVector\Hit;
use LocalVector\SearchQuery;
use LocalVector\SearchResult;
use PHPUnit\Framework\TestCase;

class DtoTest extends TestCase
{
    public function testDocumentFromArray(): void
    {
        $doc = Document::fromArray([
            'id' => '1',
            'content' => 'Hello',
            'metadata' => ['lang' => 'en'],
        ]);

        $this->assertSame('1', $doc->id);
        $this->assertSame('Hello', $doc->content);
        $this->assertSame(['lang' => 'en'], $doc->metadata);
    }

    public function testDocumentToArray(): void
    {
        $doc = new Document('1', 'Hello', ['lang' => 'en']);
        $arr = $doc->toArray();

        $this->assertSame('1', $arr['id']);
        $this->assertSame('Hello', $arr['content']);
        $this->assertSame('en', $arr['metadata']->lang);
    }

    public function testSearchQueryFluentBuilder(): void
    {
        $query = SearchQuery::create()
            ->query('test query')
            ->mode('hybrid')
            ->topK(20)
            ->page(2)
            ->pageSize(10)
            ->semanticWeight(0.7)
            ->filter('category', 'php')
            ->facets(['category', 'lang']);

        $arr = $query->toArray();

        $this->assertSame('test query', $arr['query']);
        $this->assertSame('hybrid', $arr['mode']);
        $this->assertSame(20, $arr['top_k']);
        $this->assertSame(2, $arr['page']);
        $this->assertSame(10, $arr['page_size']);
        $this->assertSame(0.7, $arr['semantic_weight']);
        $this->assertSame('php', $arr['filters']->category);
        $this->assertContains('category', $arr['facets']);
        $this->assertContains('lang', $arr['facets']);
    }

    public function testSearchResultFromJson(): void
    {
        $result = SearchResult::fromArray([
            'hits' => [
                ['id' => '1', 'score' => 0.9, 'content' => 'foo', 'metadata' => ['x' => 1], 'source' => 'semantic'],
                ['id' => '2', 'score' => 0.5, 'content' => 'bar', 'metadata' => []],
            ],
            'total' => 2,
            'page' => 1,
            'per_page' => 2,
            'mode' => 'hybrid',
            'facets' => ['category' => ['php' => 2]],
            'query_time_ms' => 10,
        ]);

        $this->assertCount(2, $result->hits);
        $this->assertSame('1', $result->hits[0]->id);
        $this->assertSame(0.9, $result->hits[0]->score);
        $this->assertSame(['x' => 1], $result->hits[0]->metadata);
        $this->assertSame('semantic', $result->hits[0]->source);
        $this->assertSame('1', $result->firstHit()->id);
        $this->assertSame(['1', '2'], $result->ids());
        $this->assertSame(10, $result->queryTimeMs);
        $this->assertSame(['category' => ['php' => 2]], $result->facets);
    }

    public function testSearchResultFirstHitNull(): void
    {
        $result = SearchResult::fromArray([
            'hits' => [],
            'total' => 0,
            'page' => 1,
            'per_page' => 0,
            'mode' => 'hybrid',
            'facets' => [],
            'query_time_ms' => 0,
        ]);

        $this->assertNull($result->firstHit());
        $this->assertSame([], $result->ids());
    }
}
