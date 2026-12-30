<?php

namespace GeneroWP\ProductFeeds;

use InvalidArgumentException;
use RuntimeException;
use WP_Term;

/** The Google categories of all product categories at once, for `wp product-feeds`. */
final class CategoryMap
{
    public function __construct(private readonly GoogleTaxonomy $taxonomy) {}

    /**
     * The product categories by path, without the "Uncategorized" ones.
     *
     * @param  string  $lang  Only this language, with Polylang. Default: all.
     * @return list<array{id: int, category: string, products: int, google: int|string, inherited: int|string}>
     */
    public function rows(string $lang = ''): array
    {
        $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'exclude' => Category::placeholders(), 'lang' => $lang]);
        if (is_wp_error($terms)) {
            throw new RuntimeException($terms->get_error_message());
        }

        $rows = array_map(function (WP_Term $term): array {
            $ancestors = get_ancestors($term->term_id, 'product_cat', 'taxonomy');
            $inherited = array_filter(array_map([$this, 'google'], $ancestors));
            $names = array_map(fn (int $id) => get_term($id, 'product_cat')->name, array_reverse($ancestors));

            return [
                'id' => $term->term_id,
                'category' => wp_specialchars_decode(implode(' > ', [...$names, $term->name]), ENT_QUOTES),
                'products' => $term->count,
                'google' => $this->google($term->term_id) ?: '',
                'inherited' => reset($inherited) ?: '',
            ];
        }, array_values($terms));
        usort($rows, fn (array $a, array $b) => strnatcasecmp($a['category'], $b['category']));

        return $rows;
    }

    /**
     * Read a CSV file with the columns `id` and `google`, others are ignored.
     * Rows with an empty `google` are left out.
     *
     * @param  resource  $file
     * @return array<int, int> Product category ID => Google category ID
     *
     * @throws InvalidArgumentException Listing every line that is wrong.
     */
    public function read($file): array
    {
        $header = fgetcsv($file, escape: '') ?: [];
        $id = array_search('id', $header, true);
        $google = array_search('google', $header, true);
        if ($id === false || $google === false) {
            throw new InvalidArgumentException('The first line has to name the columns, "id" and "google" among them.');
        }

        $map = $errors = [];
        for ($line = 2; ($row = fgetcsv($file, escape: '')) !== false; $line++) {
            $value = trim($row[$google] ?? '');
            if ($value === '') {
                continue;
            }

            $termId = trim($row[$id] ?? '');
            if (! ctype_digit($termId) || ! get_term((int) $termId, 'product_cat') instanceof WP_Term) {
                $errors[] = "Line {$line}: there is no product category '{$termId}'.";
            } elseif (! ctype_digit($value) || $this->taxonomy->label((int) $value) === null) {
                $errors[] = "Line {$line}: '{$value}' is not a Google product category ID.";
            } elseif (($map[(int) $termId] ?? (int) $value) !== (int) $value) {
                $errors[] = "Line {$line}: product category {$termId} is listed twice with different values.";
            } else {
                $map[(int) $termId] = (int) $value;
            }
        }
        if ($errors) {
            throw new InvalidArgumentException(implode("\n", $errors));
        }

        return $map;
    }

    /**
     * Give the product categories that have no Google category the one in the map.
     *
     * @param  array<int, int>  $map  Product category ID => Google category ID
     * @return array{changed: array<int, int>, kept: array<int, int>} `kept` has the other value a category already had.
     */
    public function apply(array $map, bool $dryRun = false): array
    {
        $result = ['changed' => [], 'kept' => []];
        foreach ($map as $termId => $google) {
            $current = $this->google($termId);
            if ($current === $google) {
                continue;
            }
            if ($current) {
                $result['kept'][$termId] = $current;

                continue;
            }

            if (! $dryRun && update_term_meta($termId, Category::META, $google) === false) {
                throw new RuntimeException("Could not save the Google category of product category {$termId}.");
            }
            $result['changed'][$termId] = $google;
        }

        return $result;
    }

    private function google(int $termId): int
    {
        return (int) get_term_meta($termId, Category::META, true);
    }
}
