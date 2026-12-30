<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Category;
use GeneroWP\ProductFeeds\CategoryMap;
use GeneroWP\ProductFeeds\GoogleTaxonomy;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;
use InvalidArgumentException;

class CategoryMapTest extends TestCase
{
    private CategoryMap $map;

    public function set_up(): void
    {
        parent::set_up();

        $this->map = new CategoryMap(new GoogleTaxonomy);
    }

    public function test_it_lists_the_categories_by_path_with_their_own_and_inherited_value(): void
    {
        $jewelry = $this->term('Korut')->term_id;
        $rings = $this->term('Sormukset & muut', parent: $jewelry)->term_id;
        $this->term('Ringar', lang: 'sv');
        update_term_meta($jewelry, Category::META, 188);
        $this->simple(['categories' => [$rings]]);

        $this->assertSame([
            [$jewelry, 'Korut', 188, ''],
            [$rings, 'Korut > Sormukset & muut', '', 188],
        ], array_map(fn (array $row) => [$row['id'], $row['category'], $row['google'], $row['inherited']], $this->map->rows('fi')));
        $this->assertSame(1, $this->map->rows('fi')[1]['products']);

        $this->assertContains('Ringar', array_column($this->map->rows(), 'category'));
        $this->assertNotContains((int) get_option('default_product_cat'), array_column($this->map->rows(), 'id'));
    }

    public function test_it_reads_the_listed_csv_with_the_google_column_filled_in(): void
    {
        $rings = $this->term('Sormukset')->term_id;
        $other = $this->term('Muut')->term_id;

        $this->assertSame([$rings => 200], $this->map->read($this->csv("id,category,products,google,inherited\n{$rings},\"Korut, Sormukset\",3,200,\n{$other},Muut,1,,\n")));
    }

    public function test_every_wrong_line_is_reported(): void
    {
        $rings = $this->term('Sormukset')->term_id;
        $tag = $this->term('Uutuus', 'product_tag')->term_id;

        try {
            $this->map->read($this->csv("id,google\n{$rings},200\n{$tag},200\n{$rings},999999999\n{$rings},Rings\n{$rings},188\n"));
            $this->fail('Reading should have thrown.');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame([
                "Line 3: there is no product category '{$tag}'.",
                "Line 4: '999999999' is not a Google product category ID.",
                "Line 5: 'Rings' is not a Google product category ID.",
                "Line 6: product category {$rings} is listed twice with different values.",
            ], explode("\n", $exception->getMessage()));
        }
    }

    public function test_a_file_that_does_not_name_its_columns_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->map->read($this->csv("12,200\n"));
    }

    public function test_it_fills_in_the_missing_ones_and_keeps_the_rest(): void
    {
        $rings = $this->term('Sormukset')->term_id;
        $watches = $this->term('Kellot')->term_id;
        update_term_meta($watches, Category::META, 201);
        $map = [$rings => 200, $watches => 188];
        $expected = ['changed' => [$rings => 200], 'kept' => [$watches => 201]];

        $this->assertSame($expected, $this->map->apply($map, dryRun: true));
        $this->assertSame('', get_term_meta($rings, Category::META, true));

        $this->assertSame($expected, $this->map->apply($map));
        $this->assertSame('200', get_term_meta($rings, Category::META, true));
        $this->assertSame('201', get_term_meta($watches, Category::META, true));

        $this->assertSame([], $this->map->apply($map)['changed'], 'A second run has nothing left to do.');
    }

    /** @return resource */
    private function csv(string $contents)
    {
        $file = fopen('php://memory', 'r+');
        fwrite($file, $contents);
        rewind($file);

        return $file;
    }
}
