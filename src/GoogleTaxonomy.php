<?php

namespace GeneroWP\ProductFeeds;

use RuntimeException;

/**
 * Google's product taxonomy (id => "Apparel & Accessories > Shoes"), from the
 * files bundled in data/google-taxonomy in the language of the admin user.
 * `wp product-feeds update-taxonomy` refreshes them from Google.
 */
final class GoogleTaxonomy
{
    /** The locales Google publishes that the bundled files cover. */
    public const LOCALES = ['en-US', 'fi-FI', 'sv-SE', 'de-DE', 'da-DK', 'no-NO'];

    private const DEFAULT_LOCALE = 'en-US';

    /** WordPress language => Google locale. Google publishes Norwegian only as no-NO. */
    private const LANGUAGES = ['fi' => 'fi-FI', 'sv' => 'sv-SE', 'de' => 'de-DE', 'da' => 'da-DK', 'nb' => 'no-NO', 'nn' => 'no-NO', 'no' => 'no-NO'];

    /** @var array<string, array<int, string>> */
    private array $paths = [];

    public function __construct(private readonly string $dir = __DIR__.'/../data/google-taxonomy') {}

    /** The Google locale for the admin user's language, en-US when Google has none. */
    public function locale(): string
    {
        return self::LANGUAGES[strtolower(strtok(get_user_locale(), '_'))] ?? self::DEFAULT_LOCALE;
    }

    /**
     * @return array<int, string> id => path, in the admin user's language
     *
     * @throws RuntimeException When the file is missing, unreadable or malformed.
     */
    public function paths(): array
    {
        $locale = $this->locale();

        return $this->paths[$locale] ??= self::parse($this->read($locale), $this->file($locale));
    }

    public function label(int $id): ?string
    {
        return $this->paths()[$id] ?? null;
    }

    /**
     * Re-download a locale's file from Google.
     *
     * @param  'en-US'|'fi-FI'|'sv-SE'|'de-DE'|'da-DK'|'no-NO'  $locale
     * @return int The number of categories.
     *
     * @throws RuntimeException On HTTP errors, a malformed response or a failed write.
     */
    public function update(string $locale): int
    {
        $url = "https://www.google.com/basepages/producttype/taxonomy-with-ids.{$locale}.txt";
        $response = wp_remote_get($url, ['timeout' => 30]);
        if (is_wp_error($response)) {
            throw new RuntimeException("Could not fetch {$url}: ".$response->get_error_message());
        }
        $status = wp_remote_retrieve_response_code($response);
        if ($status !== 200) {
            throw new RuntimeException("Could not fetch {$url}: HTTP {$status}.");
        }

        $body = wp_remote_retrieve_body($response);
        $paths = self::parse($body, $url);
        if (file_put_contents($this->file($locale), $body) === false) {
            throw new RuntimeException("Could not write {$this->file($locale)}.");
        }
        unset($this->paths[$locale]);

        return count($paths);
    }

    private function file(string $locale): string
    {
        return "{$this->dir}/taxonomy-with-ids.{$locale}.txt";
    }

    private function read(string $locale): string
    {
        $contents = is_readable($this->file($locale)) ? file_get_contents($this->file($locale)) : false;
        if ($contents === false) {
            throw new RuntimeException("The Google taxonomy file {$this->file($locale)} is missing or unreadable.");
        }

        return $contents;
    }

    /** @return array<int, string> */
    private static function parse(string $contents, string $source): array
    {
        $paths = [];
        foreach (preg_split('/\r?\n/', $contents, -1, PREG_SPLIT_NO_EMPTY) as $line) {
            if (str_starts_with($line, '#')) {
                continue;
            }
            if (! preg_match('/^(\d+) - (.+)$/', $line, $match)) {
                throw new RuntimeException("Malformed line in {$source}: {$line}");
            }
            $paths[(int) $match[1]] = $match[2];
        }
        if (! $paths) {
            throw new RuntimeException("{$source} has no categories.");
        }

        return $paths;
    }
}
