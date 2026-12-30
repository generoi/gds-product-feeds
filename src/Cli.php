<?php

namespace GeneroWP\ProductFeeds;

use GeneroWP\ProductFeeds\Models\Feed;
use InvalidArgumentException;
use RuntimeException;
use WP_CLI;

final class Cli
{
    public function __construct(
        private readonly Feeds $feeds,
        private readonly Builder $builder,
        private readonly GoogleTaxonomy $taxonomy,
        private readonly CategoryMap $map,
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

    /**
     * List the product categories with their Google category.
     *
     * ## OPTIONS
     *
     * [--missing]
     * : Only those that neither have a Google category nor inherit one.
     *
     * [--lang=<slug>]
     * : Only this language, with Polylang. Translations share the value.
     *
     * [--format=<format>]
     * : Use csv to fill in the google column for set-categories.
     * ---
     * default: table
     * options:
     *   - table
     *   - csv
     *   - json
     * ---
     *
     * ## EXAMPLES
     *
     *     wp product-feeds categories --missing --lang=fi --format=csv > categories.csv
     *
     * @param  string[]  $args
     * @param  array<string, string|bool>  $assoc
     */
    public function categories(array $args, array $assoc): void
    {
        $rows = $this->map->rows((string) ($assoc['lang'] ?? ''));
        if ($assoc['missing'] ?? false) {
            $rows = array_values(array_filter($rows, fn (array $row) => ! $row['google'] && ! $row['inherited']));
        }

        WP_CLI\Utils\format_items((string) ($assoc['format'] ?? 'table'), $rows, ['id', 'category', 'products', 'google', 'inherited']);
    }

    /**
     * Set the Google category of many product categories from a CSV file.
     *
     * Reads the columns id and google, both IDs, and skips rows without a
     * google. Nothing is saved if any row is wrong, and a category that already
     * has a Google category keeps it.
     *
     * ## OPTIONS
     *
     * <file>
     * : The CSV file, or - for STDIN.
     *
     * [--dry-run]
     * : Only show what would change.
     *
     * ## EXAMPLES
     *
     *     wp product-feeds set-categories categories.csv --dry-run
     *     wp @production product-feeds set-categories - < categories.csv
     *
     * @subcommand set-categories
     *
     * @param  string[]  $args
     * @param  array<string, string|bool>  $assoc
     */
    public function setCategories(array $args, array $assoc): void
    {
        $dryRun = (bool) ($assoc['dry-run'] ?? false);
        $file = $args[0] === '-' ? STDIN : (is_file($args[0]) ? fopen($args[0], 'r') : false);
        if (! $file) {
            WP_CLI::error("Could not read {$args[0]}.");
        }

        try {
            $result = $this->map->apply($this->map->read($file), $dryRun);
        } catch (InvalidArgumentException|RuntimeException $e) {
            WP_CLI::error($e->getMessage());
        }

        foreach ($result['changed'] as $termId => $google) {
            WP_CLI::log($this->describe($termId, $google));
        }
        foreach ($result['kept'] as $termId => $google) {
            WP_CLI::warning('Kept '.$this->describe($termId, $google));
        }

        $count = count($result['changed']);
        WP_CLI::success($dryRun ? "{$count} would change." : "{$count} changed. They are in the feeds after the next full build.");
    }

    private function describe(int $termId, int $google): string
    {
        return "{$termId} ".get_term($termId, 'product_cat')->name.": {$google} ".$this->taxonomy->label($google);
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
