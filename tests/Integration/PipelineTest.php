<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use ActionScheduler_Store;
use DOMDocument;
use DOMXPath;
use GeneroWP\ProductFeeds\Feeds;
use GeneroWP\ProductFeeds\Queue;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;
use GeneroWP\ProductFeeds\Xml;
use InvalidArgumentException;
use RuntimeException;

class PipelineTest extends TestCase
{
    public function test_the_assembled_feed_is_one_well_formed_document(): void
    {
        $simple = $this->simple();
        $variable = $this->variable([['color' => 'Blue', 'size' => '42'], ['color' => 'Red', 'size' => '44']]);
        $this->build($simple->get_id(), $variable->get_id());

        $this->assertSame('http://example.org/uploads/gds-product-feeds/fi.xml', $this->builder->assemble($this->feed()));

        $document = new DOMDocument;
        $this->assertTrue($document->load($this->store->feedPath($this->feed())));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('g', Xml::GOOGLE_NAMESPACE);
        $this->assertSame('2.0', $document->documentElement->getAttribute('version'));
        $this->assertSame(3, $xpath->query('/rss/channel/item/g:price')->length);
        $this->assertSame(2, $xpath->query('/rss/channel/item[g:item_group_id]')->length);
    }

    public function test_the_xml_writer_nests_maps_repeats_lists_and_escapes(): void
    {
        $xml = Xml::item([
            'title' => 'Socks & <b>more</b>'."\x01",
            'additional_image_link' => ['http://a/1.jpg', 'http://a/2.jpg'],
            'shipping' => [['country' => 'FI', 'price' => '5.00 EUR'], ['country' => 'SE', 'price' => '9.00 EUR']],
        ]);

        $document = new DOMDocument;
        $this->assertTrue($document->loadXML('<r xmlns:g="'.Xml::GOOGLE_NAMESPACE.'">'.$xml.'</r>'));
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('g', Xml::GOOGLE_NAMESPACE);

        $this->assertSame('Socks & <b>more</b>', $xpath->evaluate('string(/r/item/title)'));
        $this->assertSame(2, $xpath->query('/r/item/g:additional_image_link')->length);
        $this->assertSame('9.00 EUR', $xpath->evaluate('string(/r/item/g:shipping[g:country="SE"]/g:price)'));
    }

    public function test_an_invalid_field_name_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Xml::item(['Bad Name' => 'x']);
    }

    public function test_a_failed_assembly_leaves_the_served_feed_untouched(): void
    {
        $this->build($this->simple()->get_id());
        $this->builder->assemble($this->feed());
        $path = $this->store->feedPath($this->feed());
        $before = file_get_contents($path);

        // A directory in a snippet's place can't be read, whoever runs the tests.
        mkdir($this->store->snippetPath($this->feed(), 999999));

        try {
            $this->builder->assemble($this->feed());
            $this->fail('Assembly should have thrown.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Could not read', $exception->getMessage());
        }

        $this->assertSame($before, file_get_contents($path));
        $this->assertSame([], glob(dirname($path).'/*.tmp'));
    }

    public function test_one_save_queues_one_job(): void
    {
        $product = $this->variable([['color' => 'Blue', 'size' => '42'], ['color' => 'Red', 'size' => '44']]);
        as_unschedule_all_actions(Queue::PRODUCT);

        $product->set_name('Sukat 2');
        $product->save();
        foreach ($product->get_children() as $id) {
            $variation = wc_get_product($id);
            $variation->set_regular_price('11');
            $variation->save();
        }

        $this->assertSame([[$product->get_id()]], $this->pendingArgs(Queue::PRODUCT));
    }

    public function test_a_sold_product_is_queued(): void
    {
        $product = $this->simple();
        $product->set_manage_stock(true);
        $product->set_stock_quantity(1);
        $product->save();
        as_unschedule_all_actions(Queue::PRODUCT);

        wc_update_product_stock(wc_get_product($product->get_id()), 1, 'decrease');

        $this->assertSame([[$product->get_id()]], $this->pendingArgs(Queue::PRODUCT));
    }

    public function test_a_job_builds_the_product_and_queues_a_throttled_assembly(): void
    {
        $product = $this->simple();
        as_unschedule_all_actions(Queue::ASSEMBLE);

        do_action(Queue::PRODUCT, $product->get_id());
        do_action(Queue::PRODUCT, $product->get_id());

        $this->assertTrue($this->hasSnippet($product->get_id()));
        $this->assertEqualsCanonicalizing([['fi'], ['sv']], $this->pendingArgs(Queue::ASSEMBLE));

        // Assembled just now, so the next one waits out the interval.
        $this->builder->assemble($this->feed());
        as_unschedule_all_actions(Queue::ASSEMBLE);
        do_action(Queue::PRODUCT, $product->get_id());
        $fi = current(as_get_scheduled_actions(['hook' => Queue::ASSEMBLE, 'args' => ['fi'], 'status' => ActionScheduler_Store::STATUS_PENDING]));
        $this->assertGreaterThan(time() + Queue::ASSEMBLE_INTERVAL - 5, $fi->get_schedule()->get_date()->getTimestamp());
    }

    public function test_the_full_build_is_daily_at_three_by_default_and_scheduled_once(): void
    {
        as_unschedule_all_actions(Queue::FULL);

        $this->queue()->scheduleFull();
        $this->queue()->scheduleFull();

        $this->assertSame(['0 3 * * *'], $this->fullBuilds());
    }

    public function test_the_full_builds_schedule_can_be_changed_and_switched_off(): void
    {
        $this->queue()->scheduleFull();

        add_filter('gds/product-feeds/full_build_schedule', fn () => '0 3 * * 1');
        $this->queue()->scheduleFull();
        $this->assertSame(['0 3 * * 1'], $this->fullBuilds());

        add_filter('gds/product-feeds/full_build_schedule', '__return_empty_string', 20);
        $this->queue()->scheduleFull();
        $this->assertSame([], $this->fullBuilds());
    }

    public function test_keyset_pagination_covers_every_product_despite_changes_between_batches(): void
    {
        $ids = [];
        for ($i = 0; $i < 7; $i++) {
            $ids[] = $this->simple()->get_id();
        }
        $feeds = (new Feeds)->all();

        $last = $this->builder->batch(0, 3, $feeds);
        $this->assertSame($ids[2], $last);

        // An earlier product leaving would shift every offset page by one.
        wp_update_post(['ID' => $ids[0], 'post_status' => 'draft']);

        $last = $this->builder->batch($last, 3, $feeds);
        $this->assertSame($ids[5], $last);
        $last = $this->builder->batch($last, 3, $feeds);
        $this->assertSame($ids[6], $last);
        $this->assertSame(0, $this->builder->batch($last, 3, $feeds));

        foreach (array_slice($ids, 1) as $id) {
            $this->assertTrue($this->hasSnippet($id), "Product {$id} was skipped.");
        }
    }

    public function test_a_batch_holds_as_many_products_as_fit_in_the_budget(): void
    {
        $ids = array_map(fn (int $n) => $this->variable(array_map(fn ($i) => ['color' => 'Blue', 'size' => (string) (40 + $i)], range(1, $n)))->get_id(), [3, 3, 8, 1]);
        $feeds = (new Feeds)->all();

        // 3 + 3 fits in 6; 8 is over it and goes on its own.
        $this->assertSame($ids[1], $this->builder->batch(0, 6, $feeds));
        $this->assertSame($ids[2], $this->builder->batch($ids[1], 6, $feeds));
        $this->assertSame($ids[3], $this->builder->batch($ids[2], 6, $feeds));
    }

    public function test_a_full_build_prunes_snippets_that_left_the_feed(): void
    {
        $kept = $this->simple();
        $gone = $this->simple();
        $this->build($gone->get_id());

        // The snippet is from before the full build, which doesn't visit the product any more.
        touch($this->store->snippetPath($this->feed(), $gone->get_id()), time() - 100);
        wp_update_post(['ID' => $gone->get_id(), 'post_status' => 'draft']);

        $feeds = (new Feeds)->all();
        $this->builder->batch(0, 10, $feeds);
        $this->builder->prune(time() - 50, $feeds);

        $this->assertFalse($this->hasSnippet($gone->get_id()));
        $this->assertTrue($this->hasSnippet($kept->get_id()));
    }

    private function queue(): Queue
    {
        return new Queue(new Feeds, $this->builder);
    }

    /** @return list<array> The args of each pending action. */
    private function pendingArgs(string $hook): array
    {
        return array_values(array_map(fn ($action) => $action->get_args(), as_get_scheduled_actions(['hook' => $hook, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => -1])));
    }

    /** @return list<string> The cron expression of each pending full build. */
    private function fullBuilds(): array
    {
        return array_values(array_map(fn ($action) => $action->get_schedule()->get_recurrence(), as_get_scheduled_actions(['hook' => Queue::FULL, 'status' => ActionScheduler_Store::STATUS_PENDING, 'per_page' => -1])));
    }
}
