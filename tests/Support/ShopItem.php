<?php

namespace GeneroWP\ProductFeeds\Tests\Support;

use GeneroWP\ProductFeeds\Models\Item;

/** What a site's own item class looks like. */
class ShopItem extends Item
{
    public function isListed(): bool
    {
        return parent::isListed() && $this->product->is_in_stock();
    }

    protected function brandTaxonomy(): string
    {
        return 'maker';
    }

    protected function attributeFields(): array
    {
        return ['material' => 'material'];
    }

    public function condition(): string
    {
        return 'used';
    }

    public function mpn(): string
    {
        return '';
    }
}
