<?php

namespace GeneroWP\ProductFeeds\Concerns;

/** Brand, GTIN and MPN. An item without a GTIN and an MPN says identifier_exists = no. */
trait HasIdentifiers
{
    private ?string $brand = null;

    protected function brandTaxonomy(): string
    {
        return 'product_brand';
    }

    public function brand(): string
    {
        return $this->root()->brand ??= $this->root()->findBrand();
    }

    public function gtin(): string
    {
        return (string) $this->product->get_global_unique_id();
    }

    /** The manufacturer's part number. Return '' when the SKU is the shop's own numbering. */
    public function mpn(): string
    {
        return (string) $this->product->get_sku();
    }

    private function findBrand(): string
    {
        $terms = get_the_terms($this->product->get_id(), $this->brandTaxonomy());

        return is_array($terms) ? wp_specialchars_decode($terms[0]->name, ENT_QUOTES) : '';
    }
}
