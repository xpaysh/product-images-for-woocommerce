<?php
// SPDX-License-Identifier: GPL-2.0-or-later
// Variation hover-swap. Modern, block-theme friendly. Uses WC variation
// images when present; falls back to the 2nd gallery image.
if (!defined('ABSPATH')) { exit; }

class Product_Images_Flipper {
	public static function boot() {
		add_action('wp_enqueue_scripts', [__CLASS__, 'assets']);
		add_filter('woocommerce_loop_product_link', [__CLASS__, 'attach_swap_image'], 10, 2);
	}

	public static function assets() {
		if (!class_exists('WooCommerce')) return;
		$opts = get_option('product_images_settings', []);
		if (!empty($opts['flipper_disabled'])) return;
		wp_enqueue_style('product-images-flipper', PRODUCT_IMAGES_URL . 'public/flipper.css', [], PRODUCT_IMAGES_VERSION);
		wp_enqueue_script('product-images-flipper', PRODUCT_IMAGES_URL . 'public/flipper.js', [], PRODUCT_IMAGES_VERSION, true);
	}

	// Attach a data-attr with the swap-image URL so the JS can hotswap on hover.
	public static function attach_swap_image($html, $product) {
		if (!$product || !is_a($product, 'WC_Product')) return $html;
		$swap_url = null;
		if ($product->is_type('variable')) {
			foreach ($product->get_available_variations() as $v) {
				if (!empty($v['image']['src'])) {
					$swap_url = $v['image']['src'];
					break;
				}
			}
		}
		if (!$swap_url) {
			$gallery = $product->get_gallery_image_ids();
			if (!empty($gallery)) {
				$swap_url = wp_get_attachment_image_url($gallery[0], 'woocommerce_thumbnail');
			}
		}
		if ($swap_url) {
			$html = preg_replace('/<a /', '<a data-product-images-swap="' . esc_url($swap_url) . '" ', $html, 1);
		}
		return $html;
	}
}
