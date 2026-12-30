# GDS Product Feeds

Product feeds for WooCommerce as RSS 2.0 files, which Google Merchant Center and
Meta Commerce Manager both read: one URL serves both.

    composer require generoi/gds-product-feeds

It is an mu-plugin, so there is nothing to activate. The feeds are static files:

    /app/uploads/gds-product-feeds/<key>.xml

With Polylang there is a feed per language, keyed by its slug (`fi.xml`,
`sv.xml`); otherwise there is one, `default.xml`.

A changed product is rebuilt in the background with Action Scheduler and its
feeds rewritten at most every 15 minutes. Everything is rebuilt daily at 03:00
UTC, which is also what creates the feeds the first time. To do it now:

    wp product-feeds build --full

Google's product category is set per product category, on its edit screen.
Subcategories inherit it.

## Extending

### What an item says

Extend `Item` and override the method of the field. The traits in `src/Concerns`
hold the methods for prices, images, categories, identifiers and attributes.

```php
use GeneroWP\ProductFeeds\Models\Item;

class ShopItem extends Item
{
    // Leave sold products out of every feed.
    public function isListed(): bool
    {
        return parent::isListed() && $this->product->is_in_stock();
    }

    protected function brandTaxonomy(): string
    {
        return 'brand';
    }

    protected function attributeFields(): array
    {
        return ['vari' => 'color', 'koko' => 'size'];
    }
}

add_filter('gds/product-feeds/item_class', fn () => ShopItem::class);
```

### Which feeds there are

Extend `Feed` to choose its products, or to switch language or currency while
they are rendered (`switchTo()` and `restore()`).

```php
use GeneroWP\ProductFeeds\Models\Feed;
use GeneroWP\ProductFeeds\Models\Item;

class WatchFeed extends Feed
{
    public function includes(Item $item): bool
    {
        return has_term('watches', 'product_cat', $item->root()->product->get_id());
    }
}

add_filter('gds/product-feeds/feeds', fn (array $feeds) => [
    ...$feeds,
    new WatchFeed(key: 'watches', lang: 'en', country: 'FI', currency: 'EUR', url: home_url('/')),
]);
```

### Other plugins

An `Adapter` fits the feeds to another plugin through the same filters; see
`src/Adapters/Polylang.php`. Add one with `gds/product-feeds/adapters`, from a
plugin or an mu-plugin.

### Filters

| Filter | Changes |
|---|---|
| `gds/product-feeds/feeds` | The `Feed` objects |
| `gds/product-feeds/item_class` | The `Item` class, per product |
| `gds/product-feeds/item` | One item's finished fields; return `[]` to leave it out |
| `gds/product-feeds/product_ids` | Which products are considered at all |
| `gds/product-feeds/default_categories` | Placeholder categories to ignore |
| `gds/product-feeds/full_build_schedule` | Cron expression of the full rebuild, `''` for none |
| `gds/product-feeds/assemble_interval` | Least seconds between two writes of a feed |
| `gds/product-feeds/adapters` | The `Adapter` objects |

## Development

The tests run against the real WooCommerce, Polylang Pro and Polylang for
WooCommerce, which Composer installs as dev dependencies.

    composer install
    pnpm install
    pnpm run env:start
    pnpm run test:php

    composer lint
    composer stan
