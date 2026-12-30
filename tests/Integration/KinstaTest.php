<?php

namespace GeneroWP\ProductFeeds\Tests\Integration;

use GeneroWP\ProductFeeds\Adapters\Kinsta;
use GeneroWP\ProductFeeds\Tests\Support\TestCase;

class KinstaTest extends TestCase
{
    /** @var mixed */
    private $original;

    public function set_up(): void
    {
        parent::set_up();
        $this->original = $GLOBALS['kinsta_muplugin'] ?? null;
    }

    public function tear_down(): void
    {
        $GLOBALS['kinsta_muplugin'] = $this->original;
        parent::tear_down();
    }

    public function test_an_assembled_feed_is_purged_from_the_cdn(): void
    {
        $purge = $this->kinsta(200);
        (new Kinsta)->register();

        $this->builder->assemble($this->feed());

        $this->assertSame([['https://localhost/purge', ['single|gds-product-feeds-fi' => 'example.org/uploads/gds-product-feeds/fi.xml']]], $purge->requests);
    }

    public function test_a_failed_purge_warns_and_keeps_the_new_feed(): void
    {
        $this->kinsta(500);
        (new Kinsta)->register();

        $warnings = [];
        set_error_handler(function (int $type, string $message) use (&$warnings) {
            return (bool) ($warnings[] = $message);
        }, E_USER_WARNING);
        try {
            $this->builder->assemble($this->feed());
        } finally {
            restore_error_handler();
        }

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('could not purge http://example.org/uploads/gds-product-feeds/fi.xml', $warnings[0]);
        $this->assertFileExists($this->store->feedPath($this->feed()));
    }

    public function test_it_is_off_without_kinstas_plugin(): void
    {
        $GLOBALS['kinsta_muplugin'] = null;

        $this->assertFalse((new Kinsta)->isActive());
    }

    /** Stands in for Kinsta's mu-plugin, whose endpoint only exists on its servers. */
    private function kinsta(int $status): object
    {
        $purge = new class($status)
        {
            public array $requests = [];

            public function __construct(private int $status) {}

            public function send_cache_purge_request(string $endpoint, array $body): array
            {
                $this->requests[] = [$endpoint, $body];

                return ['response_code' => $this->status];
            }
        };
        $GLOBALS['kinsta_muplugin'] = (object) [
            'kinsta_cache_purge' => $purge,
            'kinsta_cache' => (object) ['config' => ['immediate_path' => 'https://localhost/purge']],
        ];

        return $purge;
    }
}
