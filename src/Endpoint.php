<?php

namespace GeneroWP\ProductFeeds;

/**
 * Sends the feeds from /?product-feed=<key>, never cached. As files, a CDN
 * would decide how long to keep them (Kinsta's: a year). And it has to be a
 * query string: Kinsta's page cache keeps any other URL, whatever headers say.
 */
final class Endpoint
{
    public const PARAM = 'product-feed';

    public function __construct(private readonly Feeds $feeds, private readonly Store $store) {}

    public function register(): void
    {
        add_action('parse_request', [$this, 'maybeSend'], 0);
    }

    public function maybeSend(): void
    {
        $key = $_GET[self::PARAM] ?? null;
        if (! is_string($key)) {
            return;
        }

        // A page cache or output filter may have opened a buffer, which would hold the whole file in memory.
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        nocache_headers();
        header('X-Robots-Tag: noindex');

        $path = $this->file($key);
        if ($path === null) {
            status_header(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit("There is no such feed, or it hasn't been built yet.\n");
        }

        status_header(200);
        header('Content-Type: application/xml; charset=utf-8');
        readfile($path);
        exit;
    }

    /** A feed's file, or null when there is no such feed or it has yet to be built. */
    public function file(string $key): ?string
    {
        $feed = $this->feeds->all()[$key] ?? null;
        $path = $feed ? $this->store->feedPath($feed) : null;

        return $path && file_exists($path) ? $path : null;
    }
}
