<?php

namespace GeneroWP\ProductFeeds;

use ActionScheduler_Store;
use RuntimeException;
use WC_Product;
use WP_Post;

/**
 * The Action Scheduler jobs: one per changed product, a chain of small batches
 * for the scheduled full rebuild, and a throttled assembly per feed.
 */
final class Queue
{
    public const GROUP = 'gds-product-feeds';

    public const PRODUCT = 'gds/product-feeds/build_product';

    public const BATCH = 'gds/product-feeds/build_batch';

    public const ASSEMBLE = 'gds/product-feeds/assemble';

    public const FULL = 'gds/product-feeds/full_build';

    /** Variations (a simple product counts as one) built per batch, all in memory at once. */
    public const BATCH_ITEMS = 500;

    public const FULL_SCHEDULE = '0 3 * * *';

    /** At most one assembly of a feed per this many seconds. */
    public const ASSEMBLE_INTERVAL = 15 * MINUTE_IN_SECONDS;

    public function __construct(
        private readonly Feeds $feeds,
        private readonly Builder $builder,
    ) {}

    public static function assembledOption(string $feedKey): string
    {
        return "gds_product_feeds_assembled_{$feedKey}";
    }

    public function register(): void
    {
        // Everything that changes what a product's snippet says.
        add_action('woocommerce_new_product', [$this, 'onChange']);
        add_action('woocommerce_update_product', [$this, 'onChange']);
        add_action('woocommerce_new_product_variation', [$this, 'onChange']);
        add_action('woocommerce_update_product_variation', [$this, 'onChange']);
        add_action('woocommerce_product_set_stock', [$this, 'onChange']);
        add_action('woocommerce_variation_set_stock', [$this, 'onChange']);
        add_action('woocommerce_product_set_stock_status', [$this, 'onChange']);
        add_action('woocommerce_variation_set_stock_status', [$this, 'onChange']);
        add_action('trashed_post', [$this, 'onChange']);
        add_action('deleted_post', [$this, 'onDeleted'], 10, 2);

        add_action(self::PRODUCT, [$this, 'runProduct']);
        add_action(self::BATCH, [$this, 'runBatch'], 10, 2);
        add_action(self::ASSEMBLE, [$this, 'runAssemble']);
        add_action(self::FULL, [$this, 'runFull']);
        add_action('action_scheduler_init', [$this, 'scheduleFull']);
    }

    /** Takes the ID, or the product for the stock hooks that pass it. */
    public function onChange(int|WC_Product $product): void
    {
        $id = $product instanceof WC_Product ? $product->get_id() : $product;

        match (get_post_type($id)) {
            'product' => $this->queueProduct($id),
            'product_variation' => $this->queueProduct((int) wp_get_post_parent_id($id)),
            default => null,
        };
    }

    public function onDeleted(int $id, WP_Post $post): void
    {
        match ($post->post_type) {
            'product' => $this->queueProduct($id),
            'product_variation' => $this->queueProduct($post->post_parent),
            default => null,
        };
    }

    /** Keeps the one recurring full build in line with the filtered schedule, rescheduling it when that changes. */
    public function scheduleFull(): void
    {
        /**
         * Filters when the full build runs: a cron expression, which Action
         * Scheduler evaluates in UTC. Return an empty string to switch the
         * scheduled full build off; `wp product-feeds build --full` still works.
         *
         * @param  string  $cron  Daily at 03:00 by default.
         */
        $cron = apply_filters('gds/product-feeds/full_build_schedule', self::FULL_SCHEDULE);

        $pending = as_get_scheduled_actions(['hook' => self::FULL, 'group' => self::GROUP, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => -1]);
        $current = array_values(array_map(fn ($action) => $action->get_schedule()->get_recurrence(), $pending));
        if ($current === ($cron ? [$cron] : [])) {
            return;
        }

        as_unschedule_all_actions(self::FULL, [], self::GROUP);
        if ($cron) {
            $this->check(as_schedule_cron_action(time(), $cron, self::FULL, [], self::GROUP));
        }
    }

    public function runProduct(int $productId): void
    {
        $feeds = $this->feeds->all();
        $this->builder->products([$productId], $feeds);

        foreach ($feeds as $feed) {
            $this->queueAssembly($feed->key);
        }
    }

    public function runFull(): void
    {
        // A full build is already walking the catalogue.
        if (! as_has_scheduled_action(self::BATCH, null, self::GROUP)) {
            $this->check(as_enqueue_async_action(self::BATCH, [0, time()], self::GROUP));
        }
    }

    public function runBatch(int $afterId, int $startedAt): void
    {
        $feeds = $this->feeds->all();
        $last = $this->builder->batch($afterId, self::BATCH_ITEMS, $feeds);

        if ($last) {
            $this->check(as_enqueue_async_action(self::BATCH, [$last, $startedAt], self::GROUP));

            return;
        }

        $this->builder->prune($startedAt, $feeds);
        foreach ($feeds as $feed) {
            $this->queueAssembly($feed->key);
        }
    }

    public function runAssemble(string $feedKey): void
    {
        $this->builder->assemble($this->feeds->get($feedKey));
    }

    /** One pending job per parent product, however many saves and variations touch it. */
    private function queueProduct(int $productId): void
    {
        if ($productId && ! as_has_scheduled_action(self::PRODUCT, [$productId], self::GROUP)) {
            $this->check(as_enqueue_async_action(self::PRODUCT, [$productId], self::GROUP));
        }
    }

    private function queueAssembly(string $feedKey): void
    {
        if (as_has_scheduled_action(self::ASSEMBLE, [$feedKey], self::GROUP)) {
            return;
        }

        /**
         * Filters the least number of seconds between assemblies of a feed,
         * which batches the changes of busy periods into one write.
         *
         * @param  int  $seconds  Fifteen minutes by default.
         */
        $interval = (int) apply_filters('gds/product-feeds/assemble_interval', self::ASSEMBLE_INTERVAL);

        $at = max(time(), (int) get_option(self::assembledOption($feedKey)) + $interval);
        $this->check(as_schedule_single_action($at, self::ASSEMBLE, [$feedKey], self::GROUP));
    }

    private function check(int $actionId): void
    {
        if (! $actionId) {
            throw new RuntimeException('Action Scheduler could not schedule the product feed job.');
        }
    }
}
