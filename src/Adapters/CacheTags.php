<?php

namespace GeneroWP\ProductFeeds\Adapters;

use Genero\Sage\CacheTags\CacheTags as SageCacheTags;
use GeneroWP\ProductFeeds\Models\Feed;

/** Purges a rebuilt feed through sage-cachetags, as a CDN can keep a static file for a year. */
final class CacheTags implements Adapter
{
    public function isActive(): bool
    {
        return class_exists(SageCacheTags::class);
    }

    public function register(): void
    {
        add_action('gds/product-feeds/assembled', [$this, 'purge'], 10, 2);
    }

    public function purge(Feed $feed, string $url): void
    {
        // Set up by the theme, so not there yet when the adapter is registered.
        $cacheTags = SageCacheTags::getInstance();
        if (! $cacheTags) {
            return;
        }

        // The web server sends the file, so nothing else stores its URL, and a purge removes it again.
        $tag = "product-feed:{$feed->key}";
        $cacheTags->store->save([$tag], $url);
        $cacheTags->clear($tag);
    }
}
