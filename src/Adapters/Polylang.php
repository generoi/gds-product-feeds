<?php

namespace GeneroWP\ProductFeeds\Adapters;

use GeneroWP\ProductFeeds\Category;
use GeneroWP\ProductFeeds\Models\Feed;
use GeneroWP\ProductFeeds\Models\PolylangFeed;

/**
 * One feed per language, each with the products written in that language, and
 * one Google category for a product category and its translations.
 */
final class Polylang implements Adapter
{
    public function isActive(): bool
    {
        return function_exists('pll_languages_list');
    }

    public function register(): void
    {
        add_filter('gds/product-feeds/feeds', [$this, 'feeds'], 5);
        add_filter('gds/product-feeds/default_categories', [$this, 'defaultCategories']);
        add_filter('gds/product-feeds/new_category_value', [$this, 'newCategoryValue']);
        add_filter('pll_copy_term_metas', [$this, 'syncGoogleCategory'], 10, 3);
        add_filter('add_term_metadata', [$this, 'keepSingle'], 10, 4);
    }

    /**
     * @param  list<Feed>  $feeds
     * @return list<Feed>
     */
    public function feeds(array $feeds): array
    {
        // Without a translated product type every product belongs to every language.
        if (! pll_is_translated_post_type('product')) {
            return $feeds;
        }

        return array_map(fn (string $lang) => new PolylangFeed(
            key: $lang,
            lang: $lang,
            country: WC()->countries->get_base_country(),
            currency: get_woocommerce_currency(),
            url: pll_home_url($lang),
        ), pll_languages_list()) ?: $feeds;
    }

    /**
     * Polylang for WooCommerce makes an "Uncategorized" per language.
     *
     * @param  list<int>  $termIds
     * @return list<int>
     */
    public function defaultCategories(array $termIds): array
    {
        return array_values(array_unique(array_merge($termIds, ...array_map(fn (int $id) => array_values(pll_get_term_translations($id)), $termIds))));
    }

    /** The field of a new translation starts with the original's value. */
    public function newCategoryValue(int $googleId): int
    {
        // Set by Polylang's "add a translation" links.
        $from = isset($_GET['new_lang'], $_GET['from_tag']) && is_numeric($_GET['from_tag']) ? (int) $_GET['from_tag'] : 0;

        return $from ? (int) get_term_meta($from, Category::META, true) : $googleId;
    }

    /**
     * Keeps the Google category the same in every language, whichever one it is
     * set, changed or removed in.
     *
     * Polylang also copies whenever a term is saved, a missing value included.
     * A translation that has none yet must not remove it from the others.
     *
     * @param  list<string>  $keys
     * @return list<string>
     */
    public function syncGoogleCategory(array $keys, bool $sync, int $from): array
    {
        return get_term_meta($from, Category::META, true) ? [...$keys, Category::META] : $keys;
    }

    /**
     * Polylang adds a new value to the translations without looking for one they
     * already have, which would leave two. Replace it instead.
     */
    public function keepSingle(mixed $check, int $termId, string $key, mixed $value): mixed
    {
        if ($key !== Category::META || ! metadata_exists('term', $termId, $key)) {
            return $check;
        }

        return update_term_meta($termId, $key, $value) !== false;
    }
}
