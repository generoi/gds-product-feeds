<?php

namespace GeneroWP\ProductFeeds\Adapters;

use GeneroWP\ProductFeeds\Models\Feed;

/** Kinsta's CDN keeps a static file for a year, so a rebuilt feed has to be purged from it. */
final class Kinsta implements Adapter
{
    public function isActive(): bool
    {
        global $kinsta_muplugin;

        // The mu-plugin also loads in local development, where its purge endpoint doesn't exist.
        return isset($kinsta_muplugin) && ! in_array(wp_get_environment_type(), ['local', 'development'], true);
    }

    public function register(): void
    {
        add_action('gds/product-feeds/assembled', [$this, 'purge'], 10, 2);
    }

    public function purge(Feed $feed, string $url): void
    {
        global $kinsta_muplugin;

        // As Kinsta's own purges: "single" is this URL only, written without its scheme.
        $response = $kinsta_muplugin->kinsta_cache_purge->send_cache_purge_request(
            $kinsta_muplugin->kinsta_cache->config['immediate_path'],
            ["single|gds-product-feeds-{$feed->key}" => (string) preg_replace('#^https?://#', '', $url)]
        );

        if ((int) ($response['response_code'] ?? 0) !== 200) {
            trigger_error("gds-product-feeds: could not purge {$url} from Kinsta's cache, which keeps serving the previous feed.", E_USER_WARNING);
        }
    }
}
