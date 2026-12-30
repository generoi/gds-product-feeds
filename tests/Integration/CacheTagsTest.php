<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use Genero\Sage\CacheTags\Bootstrap;
use Genero\Sage\CacheTags\CacheTags as SageCacheTags;
use Genero\Sage\CacheTags\Concerns\CreatesDatabaseTable;
use Genero\Sage\CacheTags\Contracts\Invalidator;
use GeneroWP\ProductFeeds\Adapters\CacheTags;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;

class CacheTagsTest extends TestCase
{
    public function test_every_rebuild_purges_the_feeds_url(): void
    {
        if (! class_exists(SageCacheTags::class)) {
            $this->markTestSkipped('sage-cachetags is not installed.');
        }

        (new class
        {
            use CreatesDatabaseTable;

            public function run(): void
            {
                $this->createTable();
            }
        })->run();

        $invalidator = new class implements Invalidator
        {
            public array $purged = [];

            public function clear(array $urls, array $tags): bool
            {
                $this->purged[] = [$urls, $tags];

                return true;
            }

            public function flush(): bool
            {
                return true;
            }
        };
        $cacheTags = new Bootstrap(invalidators: [$invalidator], actions: [], autoDetectActions: false, baseTag: null, pruneOlderThan: null);
        $cacheTags->bootstrap();
        (new CacheTags)->register();

        // sage-cachetags purges on shutdown, and forgets the URL once it has.
        $this->builder->assemble($this->feed());
        $cacheTags->purgeCacheTags();
        $this->builder->assemble($this->feed());
        $cacheTags->purgeCacheTags();

        $purge = [['http://example.org/uploads/gds-product-feeds/fi.xml'], ['product-feed:fi']];
        $this->assertSame([$purge, $purge], $invalidator->purged);
    }
}
