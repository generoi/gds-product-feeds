<?php

/**
 * Integration only: what the feeds say is decided by WooCommerce's products and
 * Polylang's languages, so the real plugins are dev dependencies loaded here.
 */
$root = dirname(__DIR__);
$autoload = $root.'/vendor/autoload.php';

if (! file_exists($autoload)) {
    exit("Run `composer install` first.\n");
}

require_once $autoload;

$wpPhpunit = getenv('WP_PHPUNIT__DIR') ?: $root.'/vendor/wp-phpunit/wp-phpunit';

require_once $wpPhpunit.'/includes/functions.php';

// Without a language Polylang loads no pll_* API, and Polylang for WooCommerce
// doesn't set itself up. Boot the frontend with the languages already there.
tests_add_filter('pll_context', fn () => 'PLL_Frontend');
tests_add_filter('pll_pre_init', function ($polylang): void {
    foreach ([
        ['name' => 'Suomi', 'slug' => 'fi', 'locale' => 'fi', 'term_group' => 0],
        ['name' => 'Svenska', 'slug' => 'sv', 'locale' => 'sv_SE', 'term_group' => 1],
    ] as $language) {
        $polylang->model->languages->add($language);
    }
    $polylang->options->set('default_lang', 'fi');
    $polylang->model->languages->clean_cache();
}, -1);

tests_add_filter('muplugins_loaded', function () use ($root): void {
    // As on a site: this one is an mu-plugin, so it comes first.
    require $root.'/gds-product-feeds.php';
    require $root.'/vendor/generoi/polylang-pro/polylang.php';
    require $root.'/vendor/wp-plugin/woocommerce/woocommerce.php';
    require $root.'/vendor/generoi/polylang-wc/polylang-wc.php';
});

// On init after WooCommerce's order types (5): its installer looks for orders.
tests_add_filter('init', function (): void {
    WC_Install::install();

    // The roles object is from before the install and lacks WooCommerce's capabilities.
    $GLOBALS['wp_roles'] = null;
    wp_roles();
}, 6);

require $wpPhpunit.'/includes/bootstrap.php';
