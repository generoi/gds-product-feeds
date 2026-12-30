<?php

namespace GeneroWP\ProductFeeds;

use GeneroWP\ProductFeeds\Models\Feed;
use InvalidArgumentException;

/** The site's feeds: one for the site as it is, unless an adapter or the site says otherwise. */
final class Feeds
{
    /** @return array<string, Feed> By key. */
    public function all(): array
    {
        $default = new Feed(
            key: 'default',
            lang: substr(get_locale(), 0, 2),
            country: WC()->countries->get_base_country(),
            currency: get_woocommerce_currency(),
            url: home_url('/'),
        );

        /**
         * Filters the feeds. Adapters run at priority 5.
         *
         * @param  list<Feed>  $feeds
         */
        $feeds = apply_filters('gds/product-feeds/feeds', [$default]);

        $byKey = [];
        foreach ($feeds as $feed) {
            if (! $feed instanceof Feed) {
                throw new InvalidArgumentException('gds/product-feeds/feeds must return '.Feed::class.' instances.');
            }
            if (isset($byKey[$feed->key])) {
                throw new InvalidArgumentException("Feed '{$feed->key}' is defined twice.");
            }
            $byKey[$feed->key] = $feed;
        }

        return $byKey ?: throw new InvalidArgumentException('There are no feeds.');
    }

    public function get(string $key): Feed
    {
        return $this->all()[$key] ?? throw new InvalidArgumentException("There is no feed '{$key}'.");
    }
}
