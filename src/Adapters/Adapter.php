<?php

namespace GeneroWP\ProductFeeds\Adapters;

/** Fits the feeds to another plugin, through the same filters a site uses. */
interface Adapter
{
    /** Whether the other plugin is there. Asked on plugins_loaded. */
    public function isActive(): bool;

    public function register(): void;
}
