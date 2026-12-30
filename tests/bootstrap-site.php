<?php

/**
 * Runs the tests in a site, against the versions of WordPress and the plugins
 * that it has installed. From the site's root, with its own PHPUnit config:
 *
 *   dir=web/app/mu-plugins/gds-product-feeds/tests
 *   vendor/bin/phpunit --bootstrap $dir/bootstrap-site.php $dir/Integration
 */
$site = dirname(__DIR__, 5);
$vendor = $site.'/vendor';
$plugins = array_map(fn (string $plugin) => "{$site}/web/app/plugins/{$plugin}", [
    'polylang-pro/polylang.php',
    'woocommerce/woocommerce.php',
    'polylang-wc/polylang-wc.php',
]);

foreach ($plugins as $plugin) {
    if (! file_exists($plugin)) {
        echo "Skipped, the site doesn't have {$plugin}\n";
        exit(0);
    }
}

(require $vendor.'/autoload.php')->addPsr4('GeneroWP\\ProductFeeds\\Tests\\', __DIR__);
require_once $vendor.'/wp-phpunit/wp-phpunit/includes/functions.php';

// Only this plugin and the ones above: not the site's mu-plugins, nor its theme.
define('WPMU_PLUGIN_DIR', __DIR__.'/no-mu-plugins');
tests_add_filter('pre_option_template', fn () => 'none');
tests_add_filter('pre_option_stylesheet', fn () => 'none');

require __DIR__.'/bootstrap.php';
