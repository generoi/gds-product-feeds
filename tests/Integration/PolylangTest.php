<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Feeds;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;

class PolylangTest extends TestCase
{
    public function test_there_is_a_feed_per_language(): void
    {
        $feeds = (new Feeds)->all();

        $this->assertSame(['fi', 'sv'], array_keys($feeds));
        $this->assertSame(pll_home_url('sv'), $feeds['sv']->url);
    }

    public function test_a_product_is_only_in_its_own_languages_feed(): void
    {
        $fi = $this->simple(['name' => 'Kello']);
        $sv = $this->simple(['name' => 'Ur', 'lang' => 'sv']);
        pll_save_post_translations(['fi' => $fi->get_id(), 'sv' => $sv->get_id()]);

        $this->build($fi->get_id(), $sv->get_id());

        $this->assertSame('Kello', $this->items($fi->get_id(), 'fi')[0]['title']);
        $this->assertSame('Ur', $this->items($sv->get_id(), 'sv')[0]['title']);
        $this->assertFalse($this->hasSnippet($fi->get_id(), 'sv'));
        $this->assertFalse($this->hasSnippet($sv->get_id(), 'fi'));
    }

    public function test_variations_follow_their_parents_language(): void
    {
        $parent = $this->variable([['color' => 'Blue', 'size' => '42']]);
        pll_set_post_language($parent->get_id(), 'sv');

        $this->build($parent->get_id());

        $this->assertTrue($this->hasSnippet($parent->get_id(), 'sv'));
        $this->assertFalse($this->hasSnippet($parent->get_id(), 'fi'));
    }

    public function test_the_product_type_is_in_the_products_language_whatever_the_current_one(): void
    {
        $watches = $this->term('Ur', lang: 'sv');
        $wrist = $this->term('Armbandsur', parent: $watches->term_id, lang: 'sv');
        $product = $this->simple(['lang' => 'sv', 'categories' => [$wrist->term_id]]);

        $this->assertSame('Ur > Armbandsur', $this->itemOf($product, 'sv')['product_type']);
    }

    public function test_a_translated_uncategorized_is_not_a_product_type(): void
    {
        $fi = $this->term('Uncategorized');
        $sv = $this->term('Uncategorized sv', lang: 'sv');
        pll_save_term_translations(['fi' => $fi->term_id, 'sv' => $sv->term_id]);
        update_option('default_product_cat', $fi->term_id);
        $product = $this->simple(['lang' => 'sv', 'categories' => [$sv->term_id]]);

        $this->assertArrayNotHasKey('product_type', $this->itemOf($product, 'sv'));
    }
}
