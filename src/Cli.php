<?php

namespace GeneroWP\ProductFeeds;

use GeneroWP\ProductFeeds\Models\Feed;
use RuntimeException;
use WP_CLI;

final class Cli
{
    public function __construct(
        private readonly Feeds $feeds,
        private readonly Builder $builder,
        private readonly GoogleTaxonomy $taxonomy,
    ) {}

    /**
     * Re-download the bundled Google product taxonomy files.
     *
     * ## EXAMPLES
     *
     *     wp product-feeds update-taxonomy
     *
     * @subcommand update-taxonomy
     *
     * @param  string[]  $args
     * @param  array<string, string|bool>  $assoc
     */
    public function updateTaxonomy(array $args, array $assoc): void
    {
        foreach (GoogleTaxonomy::LOCALES as $locale) {
            try {
                $count = $this->taxonomy->update($locale);
            } catch (RuntimeException $e) {
                WP_CLI::error($e->getMessage());
            }
            WP_CLI::log("{$locale}: {$count} categories.");
        }
        WP_CLI::success('Updated.');
    }

    /**
     * Build the feeds now, without Action Scheduler, and print their URLs.
     *
     * ## OPTIONS
     *
     * [--product=<id>]
     * : Rebuild one product's snippets.
     *
     * [--feed=<key>]
     * : Only this feed, e.g. a language slug. Default: all.
     *
     * [--full]
     * : Rebuild every product, then drop the snippets of products that left the feed.
     *
     * ## EXAMPLES
     *
     *     wp product-feeds build --full
     *     wp product-feeds build --product=123 --feed=sv
     *
     * @param  string[]  $args
     * @param  array<string, string|bool>  $assoc
     */
    public function build(array $args, array $assoc): void
    {
        $productId = (int) ($assoc['product'] ?? 0);
        $full = (bool) ($assoc['full'] ?? false);
        if (($productId !== 0) === $full) {
            WP_CLI::error('Pass either --product=<id> or --full.');
        }
        if ($productId !== 0 && get_post_type($productId) !== 'product') {
            WP_CLI::error("{$productId} is not a product.");
        }

        $feeds = $this->feeds->all();
        $key = $assoc['feed'] ?? null;
        if ($key !== null) {
            if (! isset($feeds[$key])) {
                WP_CLI::error("Unknown feed '{$key}'. Available: ".implode(', ', array_keys($feeds)));
            }
            $feeds = [$key => $feeds[$key]];
        }

        if ($productId !== 0) {
            $this->builder->products([$productId], $feeds);
        } else {
            $this->full($feeds);
        }

        foreach ($feeds as $feed) {
            WP_CLI::log($this->builder->assemble($feed));
        }
        WP_CLI::success('Built.');
    }

    /** @param  array<Feed>  $feeds */
    private function full(array $feeds): void
    {
        $startedAt = time();
        $last = 0;

        while ($last = $this->builder->batch($last, Queue::BATCH_ITEMS, $feeds)) {
            WP_CLI::debug("Up to product {$last}", 'product-feeds');
        }

        $this->builder->prune($startedAt, $feeds);
    }
}
