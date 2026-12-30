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
        $url = $this->builder->assemble($this->feed());

        $this->assertSame($this->store->feedPath($this->feed()), $this->file(ltrim(wp_parse_url($url, PHP_URL_PATH), '/')));
    }

    public function test_other_requests_are_left_to_wordpress(): void
    {
        $this->builder->assemble($this->feed());

        $this->assertNull($this->file('product-feeds/sv.xml'), 'Not built yet.');
        $this->assertNull($this->file('product-feeds/nope.xml'));
        $this->assertNull($this->file('product-feeds/../fi.xml'));
        $this->assertNull($this->file('fi/product-feeds/fi.xml'));
        $this->assertNull($this->file(''));
    }

    private function file(string $request): ?string
    {
        return (new Endpoint(new Feeds, $this->store))->file($request);
    }
}
