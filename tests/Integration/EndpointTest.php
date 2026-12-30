<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Endpoint;
use GeneroWP\ProductFeeds\Feeds;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;

class EndpointTest extends TestCase
{
    public function test_a_feeds_url_leads_to_its_file(): void
    {
        $this->build($this->simple()->get_id());
        parse_str(wp_parse_url($this->builder->assemble($this->feed()), PHP_URL_QUERY), $query);

        $this->assertSame($this->store->feedPath($this->feed()), $this->file($query[Endpoint::PARAM]));
    }

    public function test_only_built_feeds_have_a_file(): void
    {
        $this->builder->assemble($this->feed());

        $this->assertNull($this->file('sv'), 'Not built yet.');
        $this->assertNull($this->file('nope'));
        $this->assertNull($this->file('../fi'));
        $this->assertNull($this->file(''));
    }

    private function file(string $key): ?string
    {
        return (new Endpoint(new Feeds, $this->store))->file($key);
    }
}
