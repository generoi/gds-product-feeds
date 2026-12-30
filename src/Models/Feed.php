<?php

namespace GeneroWP\ProductFeeds\Models;

use InvalidArgumentException;

/**
 * One feed: one file, which Google Merchant Center and Meta both read. Extend
 * it to choose the products or to switch language, and register the instances
 * with the gds/product-feeds/feeds filter.
 */
class Feed
{
    /**
     * @param  string  $key  Names the file, so letters, digits, - and _ only.
     * @param  string  $url  The front page the feed belongs to.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $lang,
        public readonly string $country,
        public readonly string $currency,
        public readonly string $url,
    ) {
        if (! preg_match('/^[A-Za-z0-9_-]+$/', $key)) {
            throw new InvalidArgumentException("'{$key}' is not a valid feed key.");
        }
    }

    /** Whether an item is in this feed. What no feed should have belongs in Item::isListed(). */
    public function includes(Item $item): bool
    {
        return true;
    }

    /**
     * What an item says in this feed, for a service that wants something else
     * than the others, see Concerns\MetaFormat.
     *
     * @return array<string, mixed> See Item::fields().
     */
    public function fields(Item $item): array
    {
        return $item->fields($this);
    }

    /** Called before items are rendered, to switch the request to the feed's language or currency. */
    public function switchTo(): void {}

    /** Undoes switchTo(), also when rendering failed. */
    public function restore(): void {}
}
