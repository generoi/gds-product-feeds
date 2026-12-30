<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Category;
use GeneroWP\ProductFeeds\GoogleTaxonomy;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;
use WPDieException;

class CategoryTest extends TestCase
{
    public function set_up(): void
    {
        parent::set_up();

        // The test case unregisters all meta keys after each test.
        (new Category(new GoogleTaxonomy))->registerMeta();
    }

    public function tear_down(): void
    {
        unset($_POST[Category::META], $_POST['gds_product_feeds_category_nonce']);

        parent::tear_down();
    }

    public function test_a_category_inherits_the_google_category_of_its_nearest_ancestor(): void
    {
        $clothing = $this->term('Clothing');
        $socks = $this->term('Socks', parent: $clothing->term_id);
        $wool = $this->term('Wool socks', parent: $socks->term_id);
        update_term_meta($clothing->term_id, Category::META, 1604);
        $product = $this->simple(['categories' => [$wool->term_id]]);

        $this->assertSame('1604', $this->itemOf($product)['google_product_category']);

        update_term_meta($socks->term_id, Category::META, 209);
        $this->assertSame('209', $this->itemOf($product)['google_product_category']);
    }

    public function test_a_product_in_several_categories_uses_the_first_one_that_has_a_value(): void
    {
        $plain = $this->term('Gifts');
        $clothing = $this->term('Clothing');
        update_term_meta($clothing->term_id, Category::META, 1604);

        $item = $this->itemOf($this->simple(['categories' => [$plain->term_id, $clothing->term_id]]));

        $this->assertSame('1604', $item['google_product_category']);
    }

    public function test_the_deepest_category_with_a_value_wins_over_a_general_one(): void
    {
        $jewelry = $this->term('Jewelry');
        $gold = $this->term('Gold', parent: $jewelry->term_id);
        $rings = $this->term('Rings', parent: $jewelry->term_id);
        $solitaire = $this->term('Solitaire', parent: $rings->term_id);
        update_term_meta($jewelry->term_id, Category::META, 188);
        update_term_meta($rings->term_id, Category::META, 200);

        foreach ([[$jewelry, $gold, $rings], [$jewelry, $solitaire]] as $terms) {
            $item = $this->itemOf($this->simple(['categories' => array_column($terms, 'term_id')]));
            $this->assertSame('200', $item['google_product_category']);
        }
    }

    public function test_the_product_type_is_the_category_path(): void
    {
        $clothing = $this->term('Vaatteet');
        $socks = $this->term('Sukat & lapaset', parent: $clothing->term_id);

        $this->assertSame('Vaatteet > Sukat & lapaset', $this->itemOf($this->simple(['categories' => [$socks->term_id]]))['product_type']);
    }

    public function test_uncategorized_products_have_neither_field(): void
    {
        $item = $this->itemOf($this->simple());

        $this->assertArrayNotHasKey('google_product_category', $item);
        $this->assertArrayNotHasKey('product_type', $item);
    }

    public function test_variations_get_their_parents_categories(): void
    {
        $clothing = $this->term('Clothing');
        update_term_meta($clothing->term_id, Category::META, 1604);
        $parent = $this->variable([['color' => 'Blue', 'size' => '42'], ['color' => 'Red', 'size' => '44']]);
        $parent->set_category_ids([$clothing->term_id]);
        $parent->save();

        $this->build($parent->get_id());

        $this->assertSame(['1604', '1604'], array_column($this->items($parent->get_id()), 'google_product_category'));
        $this->assertSame(['Clothing', 'Clothing'], array_column($this->items($parent->get_id()), 'product_type'));
    }

    public function test_the_field_is_on_the_add_and_edit_screens_with_the_current_label(): void
    {
        $this->loginAs('administrator', 'en_US');
        $term = $this->term('Clothing');
        update_term_meta($term->term_id, Category::META, 1604);

        $add = $this->render('product_cat_add_form_fields', 'product_cat');
        $edit = $this->render('product_cat_edit_form_fields', $term, 'product_cat');

        foreach ([$add, $edit] as $html) {
            $this->assertHtmlContains('name="'.Category::META.'"', $html);
            $this->assertHtmlContains('gds_product_feeds_category_nonce', $html);
        }
        $this->assertHtmlContains('value="'.esc_attr('1604 · Apparel & Accessories > Clothing').'"', $edit);
    }

    public function test_a_category_without_its_own_value_shows_what_it_inherits(): void
    {
        $this->loginAs('administrator', 'en_US');
        $clothing = $this->term('Clothing');
        $socks = $this->term('Socks', parent: $clothing->term_id);
        update_term_meta($clothing->term_id, Category::META, 1604);

        $this->assertHtmlContains(
            'Inherited from Clothing: 1604 · Apparel &amp; Accessories &gt; Clothing',
            $this->render('product_cat_edit_form_fields', $socks, 'product_cat'),
        );
    }

    public function test_saving_an_id_with_its_path_text_stores_the_id_and_an_empty_one_deletes_it(): void
    {
        $this->loginAs('administrator');
        $this->post(wp_slash('187 · Apparel & Accessories > Shoes'));

        $term = $this->term('Shoes');
        $this->assertSame('187', get_term_meta($term->term_id, Category::META, true));

        $this->post('');
        wp_update_term($term->term_id, 'product_cat', ['name' => 'Boots']);
        $this->assertSame('', get_term_meta($term->term_id, Category::META, true));
    }

    public function test_saving_an_id_that_is_not_in_the_taxonomy_is_rejected(): void
    {
        $this->loginAs('administrator');
        $this->post('999999999');

        $this->expectException(WPDieException::class);
        $this->expectExceptionMessage('is not a Google product category');
        $this->term('Clothing');
    }

    public function test_saving_without_a_valid_nonce_fails_loudly(): void
    {
        $this->loginAs('administrator');
        $_POST[Category::META] = '1604';

        $this->expectException(WPDieException::class);
        $this->term('Clothing');
    }

    public function test_saving_without_the_capability_fails_loudly(): void
    {
        $this->loginAs('subscriber');
        $this->post('1604');

        $this->expectException(WPDieException::class);
        $this->term('Clothing');
    }

    private function loginAs(string $role, string $locale = ''): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => $role, 'locale' => $locale]));
    }

    private function post(string $value): void
    {
        $_POST[Category::META] = $value;
        $_POST['gds_product_feeds_category_nonce'] = wp_create_nonce('gds_product_feeds_category');
    }

    private function render(string $hook, mixed ...$args): string
    {
        ob_start();
        do_action($hook, ...$args);

        return (string) ob_get_clean();
    }

    /** Like assertStringContainsString without dumping a few thousand datalist options on failure. */
    private function assertHtmlContains(string $needle, string $html): void
    {
        $this->assertTrue(str_contains($html, $needle), "The field markup lacks {$needle}");
    }
}
