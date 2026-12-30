<?php

namespace GeneroWP\ProductFeeds\Models;

/** The products Polylang has in the feed's language. Each translation is a product of its own, so there is nothing to switch. */
class PolylangFeed extends Feed
{
    public function includes(Item $item): bool
    {
        return pll_get_post_language($item->root()->product->get_id()) === $this->lang;
    }
}
