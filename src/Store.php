<?php

namespace GeneroWP\ProductFeeds;

use GeneroWP\ProductFeeds\Models\Feed;
use RuntimeException;

/**
 * The files: one snippet per product and feed, joined into the feed that
 * Endpoint sends.
 */
final class Store
{
    public function snippetPath(Feed $feed, int $productId): string
    {
        return "{$this->root()}/{$feed->key}/parts/{$productId}.xml";
    }

    public function feedPath(Feed $feed): string
    {
        return "{$this->root()}/{$feed->key}/feed.xml";
    }

    public function feedUrl(Feed $feed): string
    {
        // Not home_url(), which Polylang adds the language to.
        return untrailingslashit(get_option('home')).'/?'.Endpoint::PARAM."={$feed->key}";
    }

    public function write(Feed $feed, int $productId, string $xml): void
    {
        $path = $this->snippetPath($feed, $productId);
        if (! wp_mkdir_p(dirname($path))) {
            throw new RuntimeException('Could not create '.dirname($path));
        }

        $this->replace($path, $xml);
    }

    public function delete(Feed $feed, int $productId): void
    {
        $path = $this->snippetPath($feed, $productId);
        if (file_exists($path) && ! unlink($path)) {
            throw new RuntimeException("Could not delete {$path}");
        }
    }

    /**
     * Delete the snippets nothing has rewritten since a full build started:
     * products that were unpublished, deleted or left out in the meantime.
     */
    public function prune(Feed $feed, int $olderThan): void
    {
        foreach (glob(dirname($this->snippetPath($feed, 0)).'/*.xml') ?: [] as $path) {
            if (filemtime($path) < $olderThan && ! unlink($path)) {
                throw new RuntimeException("Could not delete {$path}");
            }
        }
    }

    /**
     * Stream the snippets into a temp file and rename it over the feed, so
     * readers get the old feed or the new one and never a half-written one.
     */
    public function assemble(Feed $feed): void
    {
        $path = $this->feedPath($feed);
        $tmp = $this->tempPath($path);
        $parts = glob(dirname($this->snippetPath($feed, 0)).'/*.xml') ?: [];

        if (! wp_mkdir_p(dirname($path))) {
            throw new RuntimeException('Could not create '.dirname($path));
        }

        $renamed = false;
        try {
            Xml::feed($tmp, get_bloginfo('name'), $feed->url, $parts);

            $renamed = rename($tmp, $path);
            if (! $renamed) {
                throw new RuntimeException("Could not move {$tmp} to {$path}");
            }
        } finally {
            if (! $renamed && file_exists($tmp)) {
                unlink($tmp);
            }
        }
    }

    private function root(): string
    {
        return wp_upload_dir(null, false)['basedir'].'/gds-product-feeds';
    }

    /** A temp file next to $path, unique per writer (getmypid() is disabled on some hosts, e.g. Kinsta). */
    private function tempPath(string $path): string
    {
        return "{$path}.".bin2hex(random_bytes(6)).'.tmp';
    }

    private function replace(string $path, string $data): void
    {
        $tmp = $this->tempPath($path);
        if (file_put_contents($tmp, $data) === false || ! rename($tmp, $path)) {
            throw new RuntimeException("Could not write {$path}");
        }
    }
}
