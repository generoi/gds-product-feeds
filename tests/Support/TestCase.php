<?php

namespace GeneroWP\ProductFeeds\Tests\Support;

use DOMDocument;
use DOMElement;
use FilesystemIterator;
use GeneroWP\ProductFeeds\Builder;
use GeneroWP\ProductFeeds\Feeds;
use GeneroWP\ProductFeeds\Models\Feed;
use GeneroWP\ProductFeeds\Store;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WC_Product_Attribute;
use WC_Product_Simple;
use WC_Product_Variable;
use WC_Product_Variation;
use WP_Term;
use WP_UnitTest_Factory;
use WP_UnitTestCase;

/**
 * Finnish (default) and Swedish in Polylang, with products in Finnish unless
 * said otherwise. Feeds are written to a temp directory.
 */
abstract class TestCase extends WP_UnitTestCase
{
    protected Builder $builder;

    protected Store $store;

    private string $uploads;

    /** WP_UnitTestCase deletes all terms after each class, the languages included. */
    public static function wpSetUpBeforeClass(WP_UnitTest_Factory $factory): void
    {
        $languages = PLL()->model->languages;
        $languages->clean_cache();

        foreach ([
            ['name' => 'Suomi', 'slug' => 'fi', 'locale' => 'fi', 'term_group' => 0],
            ['name' => 'Svenska', 'slug' => 'sv', 'locale' => 'sv_SE', 'term_group' => 1],
        ] as $language) {
            if (! $languages->get($language['slug'])) {
                $languages->add($language);
            }
        }

        PLL()->options->set('default_lang', 'fi');
        $languages->clean_cache();
    }

    public function set_up(): void
    {
        parent::set_up();

        PLL()->model->languages->clean_cache();
        PLL()->curlang = PLL()->model->get_language('fi');

        $this->uploads = get_temp_dir().'gds-product-feeds-'.uniqid();
        add_filter('upload_dir', [$this, 'uploadDir']);

        $this->store = new Store;
        $this->builder = new Builder($this->store);
    }

    public function tear_down(): void
    {
        if (is_dir($this->uploads)) {
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->uploads, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($files as $file) {
                chmod($file->getPathname(), $file->isDir() ? 0755 : 0644);
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->uploads);
        }

        parent::tear_down();
    }

    public function uploadDir(array $dirs): array
    {
        return ['basedir' => $this->uploads, 'baseurl' => 'http://example.org/uploads'] + $dirs;
    }

    protected function feed(string $key = 'fi'): Feed
    {
        return (new Feeds)->get($key);
    }

    protected function build(int ...$ids): void
    {
        $this->builder->products($ids, (new Feeds)->all());
    }

    protected function image(): int
    {
        return self::factory()->attachment->create(['post_mime_type' => 'image/jpeg', 'file' => '2026/01/sock.jpg']);
    }

    protected function term(string $name, string $taxonomy = 'product_cat', int $parent = 0, string $lang = 'fi'): WP_Term
    {
        $term = self::factory()->term->create_and_get(['taxonomy' => $taxonomy, 'name' => $name, 'parent' => $parent]);
        if (pll_is_translated_taxonomy($taxonomy)) {
            pll_set_term_language($term->term_id, $lang);
        }

        return $term;
    }

    protected function simple(array $args = []): WC_Product_Simple
    {
        $product = new WC_Product_Simple;
        $product->set_name($args['name'] ?? 'Villasukat');
        $product->set_status($args['status'] ?? 'publish');
        $product->set_regular_price($args['price'] ?? '12.5');
        $product->set_description($args['description'] ?? 'Pitkä <b>kuvaus</b>');
        $product->set_sku($args['sku'] ?? '');
        $product->set_stock_status($args['stock'] ?? 'instock');
        $product->set_image_id($args['image'] ?? $this->image());
        $product->set_category_ids($args['categories'] ?? []);
        $product->save();
        pll_set_post_language($product->get_id(), $args['lang'] ?? 'fi');

        return $product;
    }

    /**
     * A variable product with one variation per entry, e.g.
     * [['color' => 'Blue', 'size' => '42'], ...].
     */
    protected function variable(array $variations): WC_Product_Variable
    {
        $product = new WC_Product_Variable;
        $product->set_name('Sukat');
        $product->set_status('publish');
        $product->set_description('Kuvaus');
        $product->set_image_id($this->image());
        $product->set_attributes(array_map([$this, 'localAttribute'], ['Color', 'Size']));
        $product->save();
        pll_set_post_language($product->get_id(), 'fi');

        foreach ($variations as $attributes) {
            $status = $attributes['status'] ?? 'publish';
            unset($attributes['status']);

            $variation = new WC_Product_Variation;
            $variation->set_parent_id($product->get_id());
            $variation->set_attributes($attributes);
            $variation->set_regular_price('9.9');
            $variation->set_stock_status('instock');
            $variation->set_status($status);
            $variation->save();
        }

        return wc_get_product($product->get_id());
    }

    protected function localAttribute(string $name): WC_Product_Attribute
    {
        $attribute = new WC_Product_Attribute;
        $attribute->set_name($name);
        $attribute->set_options(['Blue', 'Red', '42', '44']);
        $attribute->set_visible(true);
        $attribute->set_variation(true);

        return $attribute;
    }

    /**
     * A product's items in a snippet as field => value (repeated fields joined with '|').
     *
     * @return list<array<string, string>>
     */
    protected function items(int $productId, string $feed = 'fi'): array
    {
        $path = $this->store->snippetPath($this->feed($feed), $productId);
        $this->assertFileExists($path);

        $document = new DOMDocument;
        $this->assertTrue($document->loadXML('<r xmlns:g="http://base.google.com/ns/1.0">'.file_get_contents($path).'</r>'), 'The XML is well-formed.');

        $items = [];
        foreach ($document->getElementsByTagName('item') as $node) {
            $fields = [];
            foreach ($node->childNodes as $child) {
                if ($child instanceof DOMElement) {
                    $fields[$child->localName] = isset($fields[$child->localName]) ? $fields[$child->localName].'|'.$child->textContent : $child->textContent;
                }
            }
            $items[] = $fields;
        }

        return $items;
    }

    /** Build one product and return its first item. */
    protected function itemOf(WC_Product_Simple $product, string $feed = 'fi'): array
    {
        $this->build($product->get_id());

        return $this->items($product->get_id(), $feed)[0];
    }

    protected function hasSnippet(int $productId, string $feed = 'fi'): bool
    {
        return file_exists($this->store->snippetPath($this->feed($feed), $productId));
    }
}
