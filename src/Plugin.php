<?php

namespace GeneroWP\ProductFeeds;

use GeneroWP\ProductFeeds\Adapters\Adapter;
use GeneroWP\ProductFeeds\Adapters\Polylang;

final class Plugin
{
    public static function boot(): void
    {
        if (! defined('WC_VERSION')) {
            return;
        }

        foreach (self::adapters() as $adapter) {
            if ($adapter->isActive()) {
                $adapter->register();
            }
        }

        $feeds = new Feeds;
        $store = new Store;
        $builder = new Builder($store);
        $taxonomy = new GoogleTaxonomy;

        (new Category($taxonomy))->register();
        (new Queue($feeds, $builder))->register();
        (new Endpoint($feeds, $store))->register();

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('product-feeds', new Cli($feeds, $builder, $taxonomy, new CategoryMap($taxonomy)));
        }
    }

    /** @return list<Adapter> */
    private static function adapters(): array
    {
        /**
         * Filters the adapters that fit the feeds to other plugins. Runs on
         * plugins_loaded, so add to it from a plugin or an mu-plugin; a theme
         * uses the other filters directly.
         *
         * @param  list<Adapter>  $adapters
         */
        return apply_filters('gds/product-feeds/adapters', [new Polylang]);
    }
}
