<?php

namespace GeneroWP\ProductFeeds\Concerns;

use GeneroWP\ProductFeeds\Models\Item;

/**
 * Makes a Feed one for Meta, whose availability values are not Google's.
 *
 * @see https://developers.facebook.com/documentation/ads-commerce/catalog/reference
 */
trait MetaFormat
{
    public function fields(Item $item): array
    {
        $fields = parent::fields($item);

        // Meta has no backorder, but the product can be ordered.
        $fields['availability'] = match ($fields['availability']) {
            'in_stock', 'backorder' => 'in stock',
            'out_of_stock' => 'out of stock',
            default => $fields['availability'],
        };

        return $fields;
    }
}
