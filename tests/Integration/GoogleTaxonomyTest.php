<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\GoogleTaxonomy;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;
use RuntimeException;

class GoogleTaxonomyTest extends TestCase
{
    private function adminIn(string $locale): void
    {
        wp_set_current_user(self::factory()->user->create(['role' => 'administrator', 'locale' => $locale]));
    }

    public function test_labels_are_in_the_language_of_the_admin_user(): void
    {
        $this->adminIn('en_US');
        $this->assertSame('Apparel & Accessories > Shoes', (new GoogleTaxonomy)->label(187));

        $this->adminIn('fi');
        $this->assertSame('Vaatteet ja asusteet > Jalkineet', (new GoogleTaxonomy)->label(187));
    }

    public function test_wordpress_locales_map_to_googles_including_norwegian(): void
    {
        $this->adminIn('nb_NO');
        $taxonomy = new GoogleTaxonomy;

        $this->assertSame('no-NO', $taxonomy->locale());
        $this->assertSame('Klær og tilbehør > Sko', $taxonomy->label(187));
    }

    public function test_languages_without_a_file_fall_back_to_english(): void
    {
        $this->adminIn('fr_FR');
        $taxonomy = new GoogleTaxonomy;

        $this->assertSame('en-US', $taxonomy->locale());
        $this->assertSame('Apparel & Accessories > Shoes', $taxonomy->label(187));
    }

    public function test_an_unknown_id_has_no_label(): void
    {
        $this->assertNull((new GoogleTaxonomy)->label(999999999));
    }

    public function test_a_missing_file_throws(): void
    {
        $this->expectException(RuntimeException::class);
        (new GoogleTaxonomy(get_temp_dir().'gds-product-feeds-no-such-dir'))->label(187);
    }

    public function test_every_bundled_locale_parses(): void
    {
        foreach (GoogleTaxonomy::LOCALES as $locale) {
            $this->adminIn(['en-US' => 'en_US', 'no-NO' => 'nb_NO'][$locale] ?? substr($locale, 0, 2));
            $taxonomy = new GoogleTaxonomy;

            $this->assertSame($locale, $taxonomy->locale());
            $this->assertNotNull($taxonomy->label(187), $locale);
        }
    }

    public function test_update_writes_the_downloaded_file_and_fails_loudly_on_http_errors(): void
    {
        $dir = get_temp_dir().'gds-product-feeds-taxonomy-'.uniqid();
        mkdir($dir);
        $this->adminIn('en_US');
        $taxonomy = new GoogleTaxonomy($dir);

        $status = 200;
        $body = "# Google_Product_Taxonomy_Version: test\n1 - Animals & Pet Supplies\n2 - Animals & Pet Supplies > Live Animals\n";
        add_filter('pre_http_request', function () use (&$status, &$body) {
            return ['headers' => [], 'body' => $body, 'response' => ['code' => $status, 'message' => ''], 'cookies' => [], 'filename' => null];
        });

        $this->assertSame(2, $taxonomy->update('en-US'));
        $this->assertSame('Animals & Pet Supplies > Live Animals', $taxonomy->label(2));

        $status = 404;
        try {
            $taxonomy->update('en-US');
            $this->fail('An HTTP error must throw.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('HTTP 404', $e->getMessage());
        }

        $status = 200;
        $body = '<html>Not a taxonomy</html>';
        try {
            $taxonomy->update('en-US');
            $this->fail('A malformed response must throw.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Malformed', $e->getMessage());
        } finally {
            $this->assertFileExists("{$dir}/taxonomy-with-ids.en-US.txt");
            $this->assertStringContainsString('Live Animals', file_get_contents("{$dir}/taxonomy-with-ids.en-US.txt"));
            unlink("{$dir}/taxonomy-with-ids.en-US.txt");
            rmdir($dir);
        }
    }
}
