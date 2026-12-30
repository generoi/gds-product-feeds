<?php

namespace GeneroWP\ProductFeeds\Concerns;

use GeneroWP\ProductFeeds\Models\Feed;

/** Prices as the shop shows them, tax included or not. */
trait HasPricing
{
    public function price(Feed $feed): string
    {
        $regular = $this->product->get_regular_price();

        return $this->money($regular !== '' ? $regular : $this->product->get_price(), $feed);
    }

    /** Empty when the product isn't on sale. */
    public function salePrice(Feed $feed): string
    {
        return $this->isOnSale() ? $this->money($this->product->get_sale_price(), $feed) : '';
    }

    /** Empty unless the sale has both a start and an end. */
    public function saleDates(): string
    {
        $from = $this->product->get_date_on_sale_from();
        $to = $this->product->get_date_on_sale_to();

        return $this->isOnSale() && $from && $to ? $from->format('Y-m-d\TH:iP').'/'.$to->format('Y-m-d\TH:iP') : '';
    }

    protected function money(string $price, Feed $feed): string
    {
        return wc_format_decimal(wc_get_price_to_display($this->product, ['price' => (float) $price]), 2).' '.$feed->currency;
    }

    private function isOnSale(): bool
    {
        return $this->product->is_on_sale() && $this->product->get_sale_price() !== '';
    }
}
