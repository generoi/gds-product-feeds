<?php

namespace GeneroWP\ProductFeeds\Concerns;

use GeneroWP\ProductFeeds\Category;
use RuntimeException;
use WP_Term;

/** The shop's own category path and Google's category. */
trait HasCategories
{
    /** @var ?list<int> */
    private ?array $categories = null;

    /**
     * The product's categories, the primary one first: it gives product_type and
     * is tried first for google_product_category.
     *
     * @return list<int>
     */
    public function categories(): array
    {
        return $this->root()->categories ??= array_values(array_diff($this->root()->product->get_category_ids(), $this->defaultCategories()));
    }

    /** The primary category's path, e.g. "Clothing > Socks". */
    public function productType(): string
    {
        $termId = $this->categories()[0] ?? 0;
        if (! $termId) {
            return '';
        }

        $names = [];
        foreach ([...array_reverse(get_ancestors($termId, 'product_cat', 'taxonomy')), $termId] as $id) {
            $term = get_term($id, 'product_cat');
            if (! $term instanceof WP_Term) {
                throw new RuntimeException("Category {$id} could not be loaded.");
            }
            $names[] = wp_specialchars_decode($term->name, ENT_QUOTES);
        }

        return implode(' > ', $names);
    }

    /** The first Google category set on one of the categories or its nearest ancestor. */
    public function googleCategory(): string
    {
        foreach ($this->categories() as $termId) {
            foreach ([$termId, ...get_ancestors($termId, 'product_cat', 'taxonomy')] as $id) {
                $google = (int) get_term_meta($id, Category::META, true);
                if ($google) {
                    return (string) $google;
                }
            }
        }

        return '';
    }

    /** @return list<int> */
    private function defaultCategories(): array
    {
        /**
         * Filters the placeholder categories, which say nothing about a product.
         *
         * @param  list<int>  $termIds  Woo's "Uncategorized".
         */
        return apply_filters('gds/product-feeds/default_categories', [(int) get_option('default_product_cat')]);
    }
}
