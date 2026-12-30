<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Tests\Support\TestCase;

class ItemTest extends TestCase
{
    public function test_an_item_has_the_required_fields(): void
    {
        $product = $this->simple(['sku' => 'VS-1']);
        wp_set_object_terms($product->get_id(), 'Black & White', 'product_brand');

        $item = $this->itemOf($product);

        $this->assertSame((string) $product->get_id(), $item['id']);
        $this->assertSame('Villasukat', $item['title']);
        $this->assertSame('Pitkä kuvaus', $item['description']);
        $this->assertSame(get_permalink($product->get_id()), $item['link']);
        $this->assertStringContainsString('sock.jpg', $item['image_link']);
        $this->assertSame('in_stock', $item['availability']);
        $this->assertSame('12.50 '.get_woocommerce_currency(), $item['price']);
        $this->assertSame('Black & White', $item['brand']);
        $this->assertSame('VS-1', $item['mpn']);
        $this->assertSame('new', $item['condition']);
        $this->assertArrayNotHasKey('identifier_exists', $item);
        $this->assertArrayNotHasKey('item_group_id', $item);
        $this->assertArrayNotHasKey('sale_price', $item);
    }

    public function test_a_product_without_identifiers_says_so(): void
    {
        $this->assertSame('no', $this->itemOf($this->simple())['identifier_exists']);
    }

    public function test_a_product_without_a_description_repeats_its_title(): void
    {
        $this->assertSame('Villasukat', $this->itemOf($this->simple(['description' => '']))['description']);
    }

    public function test_a_sale_price_comes_with_its_dates(): void
    {
        $product = $this->simple();
        $product->set_sale_price('8');
        $product->set_date_on_sale_from('2020-01-01');
        $product->set_date_on_sale_to('2099-01-31');
        $product->save();

        $item = $this->itemOf($product);

        $this->assertSame('12.50 '.get_woocommerce_currency(), $item['price']);
        $this->assertSame('8.00 '.get_woocommerce_currency(), $item['sale_price']);
        $this->assertSame('2020-01-01T00:00+00:00/2099-01-31T00:00+00:00', $item['sale_price_effective_date']);
    }

    public function test_gallery_images_are_additional_images(): void
    {
        $product = $this->simple();
        $product->set_gallery_image_ids([$this->image(), $this->image()]);
        $product->save();

        $this->assertCount(2, explode('|', $this->itemOf($product)['additional_image_link']));
    }

    public function test_variations_are_items_in_the_parents_group_with_size_and_color(): void
    {
        $parent = $this->variable([
            ['color' => 'Blue', 'size' => '42'],
            ['color' => 'Red', 'size' => '44'],
            ['color' => 'Red', 'size' => '42', 'status' => 'private'],
        ]);

        $this->build($parent->get_id());
        $items = $this->items($parent->get_id());

        $this->assertCount(2, $items);
        $this->assertSame(array_map('strval', array_slice($parent->get_children(), 0, 2)), array_column($items, 'id'));
        $this->assertSame([(string) $parent->get_id()], array_values(array_unique(array_column($items, 'item_group_id'))));
        $this->assertSame(['Blue', 'Red'], array_column($items, 'color'));
        $this->assertSame(['42', '44'], array_column($items, 'size'));
        $this->assertStringContainsString('attribute_color=Blue', $items[0]['link']);
        $this->assertStringContainsString('sock.jpg', $items[0]['image_link']);
    }

    public function test_out_of_stock_products_stay_in_the_feed(): void
    {
        $this->assertSame('out_of_stock', $this->itemOf($this->simple(['stock' => 'outofstock']))['availability']);
    }

    public function test_unpublished_products_leave_the_feed(): void
    {
        $product = $this->simple();
        $draft = $this->simple(['status' => 'draft']);

        $this->build($product->get_id(), $draft->get_id());
        $this->assertTrue($this->hasSnippet($product->get_id()));
        $this->assertFalse($this->hasSnippet($draft->get_id()));

        wp_update_post(['ID' => $product->get_id(), 'post_status' => 'draft']);
        $this->build($product->get_id());
        $this->assertFalse($this->hasSnippet($product->get_id()));
    }

    public function test_products_without_a_price_are_not_in_the_feed(): void
    {
        $product = $this->simple(['price' => '']);

        $this->build($product->get_id());

        $this->assertFalse($this->hasSnippet($product->get_id()));
    }
}
