<?php
/**
 * Plugin Name:       Product Images for WooCommerce — AI Enhancer, Background Remover, Variation Flipper & Shoppable Video
 * Plugin URI:        https://productimages.xpay.sh
 * Description:       The 2026 image stack for WooCommerce stores — AI background removal, scene generation, image enhancer, smart alt text, modern variation flipper, shoppable video, and AI-shopper-aware delivery (so your products render in ChatGPT, Perplexity & Google AI).
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            xpay
 * Author URI:        https://xpay.sh
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       product-images-for-woocommerce
 * Domain Path:       /languages
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

if (!defined('ABSPATH')) {
	exit;
}

define('PRODUCT_IMAGES_VERSION', '1.0.0');
define('PRODUCT_IMAGES_FILE', __FILE__);
define('PRODUCT_IMAGES_DIR', plugin_dir_path(__FILE__));
define('PRODUCT_IMAGES_URL', plugin_dir_url(__FILE__));
define('PRODUCT_IMAGES_API_BASE', 'https://product-images.xpay.sh');
define('PRODUCT_IMAGES_APP_BASE', 'https://app.xpay.sh');

require_once PRODUCT_IMAGES_DIR . 'includes/class-product-images-plugin.php';

register_activation_hook(__FILE__, ['Product_Images_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['Product_Images_Plugin', 'deactivate']);

add_action('plugins_loaded', function () {
	load_plugin_textdomain('product-images-for-woocommerce', false, dirname(plugin_basename(__FILE__)) . '/languages');
	Product_Images_Plugin::instance();
});
