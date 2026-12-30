<?php

/*
Plugin Name:  GDS Product Feeds
Plugin URI:   https://github.com/generoi/gds-product-feeds
Description:  Google Merchant Center and Meta catalog feeds for WooCommerce, extendable per site with feed and item classes
Version:      0.1.0
Author:       Genero
Author URI:   https://genero.fi/
License:      MIT
Text Domain:  gds-product-feeds
Tested up to: 7.1
WC tested up to: 11.3
*/

use GeneroWP\ProductFeeds\Plugin;

if (! defined('ABSPATH')) {
    exit;
}

if (file_exists(__DIR__.'/vendor/autoload.php')) {
    require_once __DIR__.'/vendor/autoload.php';
}

// As an mu-plugin this loads before WooCommerce and Polylang.
add_action('plugins_loaded', [Plugin::class, 'boot']);
