<?php

namespace GeneroWP\ProductFeeds\Adapters;

use GeneroWP\ProductFeeds\Models\Feed;
use GeneroWP\ProductFeeds\Models\PolylangFeed;

/** One feed per language, each with the products written in that language. */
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
}
