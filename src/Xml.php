<?php

namespace GeneroWP\ProductFeeds;

use InvalidArgumentException;
use RuntimeException;
use XMLWriter;

/**
 * RSS 2.0 in Google's `g:` namespace, which Google Merchant Center and Meta
 * Commerce Manager both read. Items are written as fragments that use the
 * prefix without declaring it, so they can be stored one per product and joined
 * under the <rss> element that declares it.
 */
final class Xml
{
    public const GOOGLE_NAMESPACE = 'http://base.google.com/ns/1.0';

    /** The RSS elements; everything else is in the g: namespace. */
    private const PLAIN = ['title', 'link', 'description'];

    /**
     * A scalar is one element, a list repeats it, and a map nests: e.g.
     * 'shipping' => ['country' => 'FI', 'price' => '5.00 EUR'].
     *
     * @param  array<string, mixed>  $item
     */
    public static function item(array $item): string
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');

        self::check($xml->startElement('item'));
        self::fields($xml, $item);
        self::check($xml->endElement());

        return $xml->outputMemory();
    }

    /**
     * Write a feed to a file, streaming the item fragments between the header
     * and footer: the file never exists in memory as a whole.
     *
     * @param  iterable<string>  $paths  Files of item fragments.
     */
    public static function feed(string $file, string $title, string $link, iterable $paths): void
    {
        $xml = new XMLWriter;
        self::check($xml->openUri($file), "Could not write {$file}");

        self::check($xml->startDocument('1.0', 'UTF-8'));
        self::check($xml->startElement('rss'));
        self::check($xml->writeAttribute('version', '2.0'));
        self::check($xml->writeAttributeNs('xmlns', 'g', null, self::GOOGLE_NAMESPACE));
        self::check($xml->startElement('channel'));
        self::text($xml, 'title', $title);
        self::text($xml, 'link', $link);
        self::text($xml, 'description', $title);

        foreach ($paths as $path) {
            $fragment = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
            // A failed read can also come back as an empty string, which no snippet is.
            if ($fragment === false || $fragment === '') {
                throw new RuntimeException("Could not read {$path}");
            }
            self::check($xml->writeRaw($fragment));
            // The writer buffers, so hand each item on to the file.
            $xml->flush();
        }

        self::check($xml->endElement());
        self::check($xml->endElement());
        self::check($xml->endDocument(), "Could not write {$file}");
        $xml->flush();
    }

    /** @param  array<string, mixed>  $fields */
    private static function fields(XMLWriter $xml, array $fields): void
    {
        foreach ($fields as $name => $value) {
            if (! preg_match('/^[a-z][a-z0-9_]*$/', $name)) {
                throw new InvalidArgumentException("'{$name}' is not a valid feed field name.");
            }
            self::element($xml, $name, $value);
        }
    }

    private static function element(XMLWriter $xml, string $name, mixed $value): void
    {
        if (! is_array($value)) {
            self::text($xml, $name, (string) $value);

            return;
        }

        if (array_is_list($value)) {
            foreach ($value as $each) {
                self::element($xml, $name, $each);
            }

            return;
        }

        self::start($xml, $name);
        self::fields($xml, $value);
        self::check($xml->endElement());
    }

    private static function text(XMLWriter $xml, string $name, string $text): void
    {
        self::start($xml, $name);
        // Control characters are not valid XML, however they got into a product.
        self::check($xml->text(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? ''));
        self::check($xml->endElement());
    }

    private static function start(XMLWriter $xml, string $name): void
    {
        self::check(in_array($name, self::PLAIN, true) ? $xml->startElement($name) : $xml->startElementNs('g', $name, null));
    }

    private static function check(bool $written, string $message = 'Could not write the feed XML.'): void
    {
        if (! $written) {
            throw new RuntimeException($message);
        }
    }
}
