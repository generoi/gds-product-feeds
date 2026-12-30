<?php

namespace GeneroWP\ProductFeeds;

use WP;

/**
 * Sends the feeds from /product-feeds/<key>.xml. The web server could send the
 * files itself, but then a CDN decides how long it keeps them (Kinsta's: a year).
 */
final class Endpoint
{
    public function __construct(private readonly Feeds $feeds, private readonly Store $store) {}

    public function register(): void
    {
        add_action('parse_request', [$this, 'maybeSend'], 0);
    }

    public function maybeSend(WP $wp): void
    {
        $path = $this->file((string) $wp->request);
        if ($path === null) {
            return;
        }

        // A page cache or output filter may have opened a buffer, which would hold the whole file in memory.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        status_header(200);
        nocache_headers();
        // nginx's own page cache.
        header('X-Accel-Expires: 0');
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex');
        readfile($path);
        exit;
    }

    /** The file for a requested path, or null when it isn't a feed, or one that has yet to be built. */
    public function file(string $request): ?string
    {
        if (! preg_match('#^product-feeds/([A-Za-z0-9_-]+)\.xml$#', $request, $matches)) {
            return null;
        }

        $feed = $this->feeds->all()[$matches[1]] ?? null;
        $path = $feed ? $this->store->feedPath($feed) : null;

        return $path && file_exists($path) ? $path : null;
    }
}
