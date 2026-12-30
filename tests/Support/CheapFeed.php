<?php

namespace GeneroWP\ProductFeeds\Tests\Support;

use GeneroWP\ProductFeeds\Models\Feed;
use GeneroWP\ProductFeeds\Models\Item;

/** What a site's own feed class looks like: chosen products, and something to switch. */
class CheapFeed extends Feed
{
    /** @var list<string> */
    public static array $calls = [];

    public function includes(Item $item): bool
    {
        self::$calls[] = 'includes';

        return (float) $item->product->get_price() < 10;
    }

    public function switchTo(): void
    {
        self::$calls[] = 'switch';
    }

    public function restore(): void
    {
        self::$calls[] = 'restore';
    }
}
