# GDS Product Feeds

Product feeds for WooCommerce as RSS 2.0 files, the format that Google Merchant
Center and Meta Commerce Manager both read. The feeds follow Google's
specification; Meta documents other values for availability, so give it
[a feed of its own](#a-feed-for-meta).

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
Subcategories inherit it, and a product in several categories gets the value of
the deepest one. With Polylang, a category's translations share the value: set it
in one language.

### Google categories for a whole shop

List the categories that lack one, fill in the `google` column and import it:

    wp product-feeds categories --missing --lang=fi --format=csv > categories.csv
    wp product-feeds set-categories categories.csv --dry-run
    wp product-feeds set-categories categories.csv

`--lang` is for Polylang: the translations get the value too. For a remote site,
pass the file through STDIN:

    wp @production product-feeds set-categories - < categories.csv

A category that already has a value keeps it, and nothing is saved if any row is
wrong.

Google's IDs are in `data/google-taxonomy/taxonomy-with-ids.en-US.txt`. An AI
agent can fill in the column from the category names, with these rules:

- Start with the top-level categories. Subcategories inherit, so give one its own
  value only when Google has a more specific category for it.
- Pick the deepest Google category that fits everything in it, and leave a mixed
  one ("Other") empty. A wrong category is worse than none.
- Show the uncertain ones to someone who knows the shop before importing.

### Caching

Purge a feed from the CDN when it is rewritten, or Google and Meta keep getting
the previous one: Kinsta's keeps `.xml` files for a year. With
[sage-cachetags](https://github.com/generoi/sage-cachetags) the plugin does it,
through the invalidators the site has set up. Cloudflare and Fastly purge by a
header that a static file doesn't have, so there, and without sage-cachetags, use
the `gds/product-feeds/assembled` action.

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

#### A feed for Meta

The `MetaFormat` trait writes availability the way Meta documents it. With
Polylang, extend `PolylangFeed` instead of `Feed` and add one per language.

```php
use GeneroWP\ProductFeeds\Concerns\MetaFormat;
use GeneroWP\ProductFeeds\Models\Feed;

class MetaFeed extends Feed
{
    use MetaFormat;
}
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
| `gds/product-feeds/new_category_value` | The Google category a new product category starts with |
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

A site can run the same tests against the versions of WordPress and the plugins
that it has installed, see `tests/bootstrap-site.php`.
