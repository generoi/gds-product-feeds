<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Category;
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

    public function test_a_google_category_is_shared_by_the_translations(): void
    {
        [$fi, $sv] = $this->translatedCategory();

        update_term_meta($fi, Category::META, 188);
        $this->assertSame('188', get_term_meta($sv, Category::META, true));

        update_term_meta($sv, Category::META, 200);
        $this->assertSame('200', get_term_meta($fi, Category::META, true));

        delete_term_meta($fi, Category::META);
        $this->assertSame('', get_term_meta($sv, Category::META, true));
    }

    public function test_saving_a_translation_without_a_value_keeps_the_others(): void
    {
        $fi = $this->term('Sormukset')->term_id;
        update_term_meta($fi, Category::META, 200);
        $sv = $this->term('Ringar', lang: 'sv')->term_id;
        pll_save_term_translations(['fi' => $fi, 'sv' => $sv]);

        wp_update_term($sv, 'product_cat', ['name' => 'Ringar 2']);
        $this->assertSame('200', get_term_meta($fi, Category::META, true));

        // And saving the one that has it fills in the other.
        wp_update_term($fi, 'product_cat', ['name' => 'Sormukset 2']);
        $this->assertSame('200', get_term_meta($sv, Category::META, true));
    }

    public function test_a_new_value_replaces_the_one_a_translation_already_has(): void
    {
        $fi = $this->term('Sormukset')->term_id;
        $sv = $this->term('Ringar', lang: 'sv')->term_id;
        update_term_meta($sv, Category::META, 188);
        pll_save_term_translations(['fi' => $fi, 'sv' => $sv]);

        update_term_meta($fi, Category::META, 200);

        $this->assertSame(['200'], get_term_meta($sv, Category::META));
        $this->assertSame(['200'], get_term_meta($fi, Category::META));
    }

    public function test_a_new_translation_starts_with_the_originals_value(): void
    {
        $fi = $this->term('Sormukset')->term_id;
        update_term_meta($fi, Category::META, 200);
        $_GET += ['from_tag' => (string) $fi, 'new_lang' => 'sv'];

        try {
            ob_start();
            do_action('product_cat_add_form_fields', 'product_cat');
            $html = (string) ob_get_clean();
        } finally {
            unset($_GET['from_tag'], $_GET['new_lang']);
        }

        $this->assertTrue(str_contains($html, 'class="large-text"') && preg_match('/name="'.Category::META.'"[^>]*value="200 /', $html) === 1);
    }

    /** @return array{int, int} */
    private function translatedCategory(): array
    {
        $fi = $this->term('Korut')->term_id;
        $sv = $this->term('Smycken', lang: 'sv')->term_id;
        pll_save_term_translations(['fi' => $fi, 'sv' => $sv]);

        return [$fi, $sv];
    }
}
