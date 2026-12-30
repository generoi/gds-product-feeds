<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Feeds;
use GeneroWP\ProductFeeds\Models\Feed;
use GeneroWP\ProductFeeds\Models\Item;
use GeneroWP\ProductFeeds\Tests\Support\CheapFeed;
use GeneroWP\ProductFeeds\Tests\Support\MetaFeed;
use GeneroWP\ProductFeeds\Tests\Support\ShopItem;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

/** What a site can change, each the way its README example does it. */
class ExtendingTest extends TestCase
{
    public function test_a_sites_item_class_decides_what_the_fields_say(): void
    {
        register_taxonomy('maker', ['product']);
        add_filter('gds/product-feeds/item_class', fn () => ShopItem::class);

        $product = $this->simple(['sku' => 'INTERNAL-1']);
        $product->set_attributes([$this->localAttribute('Material')]);
        $product->save();
        wp_set_object_terms($product->get_id(), 'Rolex', 'maker');
        $sold = $this->simple(['stock' => 'outofstock']);

        try {
            $item = $this->itemOf($product);
            $this->build($sold->get_id());
        } finally {
            unregister_taxonomy('maker');
        }

        $this->assertSame('used', $item['condition']);
        $this->assertSame('Rolex', $item['brand']);
        $this->assertStringStartsWith('Blue', $item['material']);
        $this->assertArrayNotHasKey('mpn', $item);
        $this->assertSame('no', $item['identifier_exists']);
        $this->assertFalse($this->hasSnippet($sold->get_id()));
    }

    public function test_an_item_class_that_is_not_an_item_fails_loudly(): void
    {
        add_filter('gds/product-feeds/item_class', fn () => stdClass::class);

        $this->expectException(InvalidArgumentException::class);
        $this->build($this->simple()->get_id());
    }

    public function test_a_sites_feed_class_chooses_products_and_switches_around_the_rendering(): void
    {
        CheapFeed::$calls = [];
        add_filter('gds/product-feeds/feeds', fn () => [new CheapFeed('cheap', 'fi', 'FI', 'EUR', home_url('/'))]);
        $cheap = $this->simple(['price' => '5']);
        $dear = $this->simple(['price' => '50']);

        $this->build($cheap->get_id(), $dear->get_id());

        $this->assertTrue($this->hasSnippet($cheap->get_id(), 'cheap'));
        $this->assertFalse($this->hasSnippet($dear->get_id(), 'cheap'));
        $this->assertSame(['switch', 'includes', 'includes', 'restore'], CheapFeed::$calls);
    }

    public function test_a_feed_is_restored_when_rendering_fails(): void
    {
        CheapFeed::$calls = [];
        add_filter('gds/product-feeds/feeds', fn () => [new CheapFeed('cheap', 'fi', 'FI', 'EUR', home_url('/'))]);
        add_filter('gds/product-feeds/item', fn () => throw new RuntimeException('Broken'));

        try {
            $this->build($this->simple(['price' => '5'])->get_id());
            $this->fail('The failure should have surfaced.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Broken', $exception->getMessage());
        }

        $this->assertSame('restore', end(CheapFeed::$calls));
    }

    public function test_a_feed_for_meta_spells_availability_its_way_beside_the_others(): void
    {
        add_filter('gds/product-feeds/feeds', fn (array $feeds) => [...$feeds, new MetaFeed('meta-fi', 'fi', 'FI', 'EUR', home_url('/'))]);

        foreach (['instock' => 'in stock', 'onbackorder' => 'in stock', 'outofstock' => 'out of stock'] as $status => $expected) {
            $this->assertSame($expected, $this->itemOf($this->simple(['stock' => $status]), 'meta-fi')['availability']);
        }
        $this->assertSame('in_stock', $this->itemOf($this->simple())['availability']);
    }

    public function test_the_item_filter_adds_fields_and_leaves_items_out(): void
    {
        $kept = $this->simple();
        $left = $this->simple();
        add_filter('gds/product-feeds/item', function (array $fields, Item $item, Feed $feed) use ($left): array {
            return $item->id() === (string) $left->get_id() ? [] : $fields + ['shipping' => ['country' => $feed->country, 'price' => '4.90 '.$feed->currency]];
        }, 10, 3);

        $this->build($kept->get_id(), $left->get_id());

        $this->assertStringContainsString('4.90', $this->items($kept->get_id())[0]['shipping']);
        $this->assertFalse($this->hasSnippet($left->get_id()));
    }

    public function test_the_product_ids_filter_leaves_products_out(): void
    {
        $kept = $this->simple();
        $left = $this->simple();
        add_filter('gds/product-feeds/product_ids', fn (array $ids) => array_diff($ids, [$left->get_id()]));

        $this->build($kept->get_id(), $left->get_id());

        $this->assertTrue($this->hasSnippet($kept->get_id()));
        $this->assertFalse($this->hasSnippet($left->get_id()));
    }

    public function test_without_an_adapter_there_is_one_feed_for_the_site_as_it_is(): void
    {
        remove_all_filters('gds/product-feeds/feeds');

        $feeds = (new Feeds)->all();

        $this->assertSame(['default'], array_keys($feeds));
        $this->assertSame(get_woocommerce_currency(), $feeds['default']->currency);
        $this->assertSame(home_url('/'), $feeds['default']->url);
    }

    public function test_a_key_that_cannot_name_a_file_fails_loudly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new Feed('../fi', 'fi', 'FI', 'EUR', home_url('/'));
    }

    public function test_two_feeds_with_the_same_key_fail_loudly(): void
    {
        add_filter('gds/product-feeds/feeds', fn (array $feeds) => [...$feeds, $feeds[0]]);

        $this->expectException(InvalidArgumentException::class);
        (new Feeds)->all();
    }
}
