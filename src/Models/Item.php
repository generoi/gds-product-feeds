<?php

namespace GeneroWP\ProductFeeds\Models;

use GeneroWP\ProductFeeds\Concerns\HasAttributes;
use GeneroWP\ProductFeeds\Concerns\HasCategories;
use GeneroWP\ProductFeeds\Concerns\HasIdentifiers;
use GeneroWP\ProductFeeds\Concerns\HasImages;
use GeneroWP\ProductFeeds\Concerns\HasPricing;
use WC_Product;
use WC_Product_Variable;
use WC_Product_Variation;

/**
 * A product, or one variation of it, as a feed item. Extend it to change what a
 * field says, and register the class with the gds/product-feeds/item_class filter.
 *
 * An item is made once and rendered into every feed, so what doesn't depend on
 * the feed is remembered, on the parent when variations share it.
 */
class Item
{
    use HasAttributes;
    use HasCategories;
    use HasIdentifiers;
    use HasImages;
    use HasPricing;

    /** @var array<string, string> Feed key => permalink. */
    private array $links = [];

    final public function __construct(
        public readonly WC_Product $product,
        public readonly ?self $parent = null,
    ) {}

    /**
     * The items of a product: itself, or each published variation.
     *
     * @return list<static>
     */
    public static function forProduct(WC_Product $product): array
    {
        $item = new static($product);

        $items = match (true) {
            $product instanceof WC_Product_Variable => array_map(fn ($variation) => new static($variation, $item), self::variations($product)),
            $product->is_type(['simple', 'external']) => [$item],
            default => [],
        };

        return array_values(array_filter($items, fn (self $item) => $item->isListed()));
    }

    /** The item of the variable product for a variation, otherwise the item itself. */
    public function root(): self
    {
        return $this->parent ?? $this;
    }

    /** Whether the item is in any feed. A product without a price can't be bought. */
    public function isListed(): bool
    {
        return $this->product->get_price('edit') !== '';
    }

    /**
     * The fields by name, without the g: prefix. A list repeats the element and
     * a map nests, see Xml::item(). Empty values are left out.
     *
     * @return array<string, mixed>
     */
    public function fields(Feed $feed): array
    {
        return [
            'id' => $this->id(),
            'title' => $this->title(),
            'description' => $this->description() ?: $this->title(),
            'link' => $this->link($feed),
            'image_link' => $this->image(),
            'additional_image_link' => $this->additionalImages(),
            'availability' => $this->availability(),
            'price' => $this->price($feed),
            'sale_price' => $this->salePrice($feed),
            'sale_price_effective_date' => $this->saleDates(),
            'brand' => $this->brand(),
            'gtin' => $this->gtin(),
            'mpn' => $this->mpn(),
            'identifier_exists' => $this->gtin() === '' && $this->mpn() === '' ? 'no' : '',
            'condition' => $this->condition(),
            'google_product_category' => $this->googleCategory(),
            'product_type' => $this->productType(),
            'item_group_id' => $this->parent ? $this->parent->id() : '',
        ] + $this->attributes();
    }

    public function id(): string
    {
        return (string) $this->product->get_id();
    }

    public function title(): string
    {
        return $this->text($this->product->get_name(), 150);
    }

    public function description(): string
    {
        $parent = $this->root()->product;

        return $this->text($this->product->get_description() ?: $parent->get_description() ?: $parent->get_short_description(), 5000);
    }

    public function link(Feed $feed): string
    {
        // The same for every variation, and the filters it goes through are not cheap.
        $link = $this->root()->links[$feed->key] ??= (string) get_permalink($this->root()->product->get_id());

        return $this->product instanceof WC_Product_Variation
            ? add_query_arg(urlencode_deep(array_filter($this->product->get_variation_attributes())), $link)
            : $link;
    }

    public function availability(): string
    {
        return match ($this->product->get_stock_status()) {
            'instock' => 'in_stock',
            'onbackorder' => 'backorder',
            default => 'out_of_stock',
        };
    }

    /** "new", "refurbished" or "used". */
    public function condition(): string
    {
        return 'new';
    }

    /** Plain text on one line. */
    protected function text(string $html, int $max): string
    {
        $text = html_entity_decode(wp_strip_all_tags(strip_shortcodes($html)), ENT_QUOTES, 'UTF-8');

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, $max);
    }

    /** @return list<WC_Product_Variation> */
    private static function variations(WC_Product_Variable $product): array
    {
        $ids = $product->get_children();
        _prime_post_caches($ids, false, true);

        return array_values(array_filter(
            array_map('wc_get_product', $ids),
            fn ($variation) => $variation instanceof WC_Product_Variation && $variation->get_status() === 'publish',
        ));
    }
}
