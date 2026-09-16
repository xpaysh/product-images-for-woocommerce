<?php
/**
 * Plugin Name:       Agentic Commerce – Product Images for WooCommerce
 * Plugin URI:        https://www.xpay.sh/agentic-commerce/
 * Description:       AI background removal, scene generation, image enhancer, alt text, variation flipper, shoppable video, and AI-shopper-aware image delivery so your WooCommerce products render in ChatGPT, Perplexity and Google AI.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            xpay
 * Author URI:        https://www.xpay.sh
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       agentic-commerce-product-images
 * Domain Path:       /languages
 *
 * SPDX-License-Identifier: GPL-2.0-or-later
 *
 * @package AgenticCommerceProductImages
 */

if (!defined('ABSPATH')) {
	exit;
}

define('ACPIMG_VERSION', '1.0.0');
define('ACPIMG_FILE', __FILE__);
define('ACPIMG_DIR', plugin_dir_path(__FILE__));
define('ACPIMG_URL', plugin_dir_url(__FILE__));
define('ACPIMG_API_BASE', 'https://product-images.xpay.sh');
define('ACPIMG_APP_BASE', 'https://app.xpay.sh');

require_once ACPIMG_DIR . 'includes/class-product-images-plugin.php';

register_activation_hook(__FILE__, ['Acpimg_Plugin', 'activate']);
register_deactivation_hook(__FILE__, ['Acpimg_Plugin', 'deactivate']);

// Text domain auto-loads for WordPress.org-hosted plugins (WP 4.6+); no
// load_plugin_textdomain() call needed.
add_action('plugins_loaded', function () {
	Acpimg_Plugin::instance();
});
