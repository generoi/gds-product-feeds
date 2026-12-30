<?php

namespace GeneroWP\ProductFeeds;

use Generator;
use GeneroWP\ProductFeeds\Models\Feed;
use GeneroWP\ProductFeeds\Models\Item;
use InvalidArgumentException;
use RuntimeException;
use WC_Product;

/** Loops over products, not feeds: each product is loaded once and rendered into a snippet per feed. */
final class Builder
{
    /** How many products weighedProducts() reads per query. */
    private const PAGE = 100;

    public function __construct(private readonly Store $store) {}

    /**
     * Build the next published products after an ID, as many as fit in the
     * item budget: what a product costs is its variations, not itself. A
     * product over the budget on its own gets a batch of its own. Keyset
     * pagination: an offset gets slower with every page, and products
     * published or unpublished during a full build would shift the pages.
     *
     * @param  positive-int  $items  How many variations (a simple product counts as one) to build at most.
     * @param  array<Feed>  $feeds
     * @return int The last product ID seen, or 0 when there are no more.
     */
    public function batch(int $afterId, int $items, array $feeds): int
    {
        $ids = [];
        $cost = 0;
        foreach ($this->weighedProducts($afterId) as $id => $weight) {
            if ($ids && $cost + $weight > $items) {
                break;
            }
            $ids[] = $id;
            $cost += $weight;
        }
        if (! $ids) {
            return 0;
        }

        $this->products($ids, $feeds);

        return end($ids);
    }

    /**
     * Write the snippets of these products, or delete them for products that
     * are no longer in a feed (unpublished, deleted, left out).
     *
     * @param  list<int>  $ids
     * @param  array<Feed>  $feeds
     */
    public function products(array $ids, array $feeds): void
    {
        /**
         * Filters which of these products are in the feeds.
         *
         * @param  list<int>  $ids
         */
        $included = array_values(apply_filters('gds/product-feeds/product_ids', $ids));
        _prime_post_caches($included);

        $items = array_fill_keys($ids, []);
        foreach ($included as $id) {
            $product = wc_get_product($id);
            if ($product instanceof WC_Product && $product->get_status() === 'publish') {
                $items[$id] = $this->itemClass($product)::forProduct($product);
            }
        }

        foreach ($feeds as $feed) {
            $feed->switchTo();
            try {
                $this->render($items, $feed);
            } finally {
                $feed->restore();
            }
        }

        // Only the runtime cache: wp_cache_flush() would empty a persistent object cache site-wide.
        wp_cache_flush_runtime();
    }

    /** @param  array<Feed>  $feeds */
    public function prune(int $olderThan, array $feeds): void
    {
        foreach ($feeds as $feed) {
            $this->store->prune($feed, $olderThan);
        }
    }

    /** @return string The feed's URL. */
    public function assemble(Feed $feed): string
    {
        $this->store->assemble($feed);
        update_option(Queue::assembledOption($feed->key), time(), false);

        $url = $this->store->feedUrl($feed);

        /**
         * Runs when a feed's file has been replaced, e.g. to purge it from a CDN.
         *
         * @param  Feed  $feed
         * @param  string  $url
         */
        do_action('gds/product-feeds/assembled', $feed, $url);

        return $url;
    }

    /** @return class-string<Item> */
    private function itemClass(WC_Product $product): string
    {
        /**
         * Filters the class that renders a product.
         *
         * @param  class-string<Item>  $class
         * @param  WC_Product  $product
         */
        $class = apply_filters('gds/product-feeds/item_class', Item::class, $product);
        if (! is_a($class, Item::class, true)) {
            throw new InvalidArgumentException('gds/product-feeds/item_class must return a class that extends '.Item::class.'.');
        }

        return $class;
    }

    /** @param  array<int, list<Item>>  $products  Items by product ID. */
    private function render(array $products, Feed $feed): void
    {
        foreach ($products as $id => $items) {
            $xml = '';
            foreach ($items as $item) {
                $fields = $feed->includes($item) ? $this->fields($item, $feed) : [];
                $xml .= $fields ? Xml::item($fields) : '';
            }

            if ($xml === '') {
                $this->store->delete($feed, $id);
            } else {
                $this->store->write($feed, $id, $xml);
            }
        }
    }

    /** @return array<string, mixed> */
    private function fields(Item $item, Feed $feed): array
    {
        $present = fn (array $fields) => array_filter($fields, fn ($value) => $value !== '' && $value !== [] && $value !== null);

        /**
         * Filters every finished item, e.g. to add shipping costs. For more
         * than a field or two, extend Item instead.
         *
         * @param  array<string, mixed>  $fields  See Item::fields(). Return [] to leave the item out.
         * @param  Item  $item
         * @param  Feed  $feed
         */
        return $present(apply_filters('gds/product-feeds/item', $present($feed->fields($item)), $item, $feed));
    }

    /**
     * The published products after an ID in ID order, each with its number of
     * published variations (at least one).
     *
     * @return Generator<int, int> Product ID => weight.
     */
    private function weighedProducts(int $afterId): Generator
    {
        global $wpdb;

        do {
            // Raw SQL: WP_Query has no "ID > n" keyset without a posts_where filter, nor a variation count.
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT p.ID, COUNT(v.ID) FROM %i p LEFT JOIN %i v ON v.post_parent = p.ID AND v.post_type = 'product_variation' AND v.post_status = 'publish'
                WHERE p.post_type = 'product' AND p.post_status = 'publish' AND p.ID > %d GROUP BY p.ID ORDER BY p.ID LIMIT %d",
                $wpdb->posts, $wpdb->posts, $afterId, self::PAGE
            ), ARRAY_N);
            if ($wpdb->last_error) {
                throw new RuntimeException("Could not list products: {$wpdb->last_error}");
            }

            foreach ($rows as [$id, $variations]) {
                yield (int) $id => max(1, (int) $variations);
                $afterId = (int) $id;
            }
        } while (count($rows) === self::PAGE);
    }
}
