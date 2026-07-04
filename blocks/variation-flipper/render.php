<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }

// Wrapped in a function so template locals live in function scope, not file
// (global) scope — satisfies PluginCheck's global-prefix rule. Guarded because
// a block can render many times per request.
if (!function_exists('product_images_render_variation_flipper')) {
	/**
	 * @param array $attributes Block attributes.
	 * @return void
	 */
	function product_images_render_variation_flipper($attributes) {
		$pid = isset($attributes['productId']) ? (int) $attributes['productId'] : 0;
		if (!$pid || !function_exists('wc_get_product')) return;
		$product = wc_get_product($pid);
		if (!$product) return;
		$primary = wp_get_attachment_image_url($product->get_image_id(), 'woocommerce_thumbnail');
		$swap = null;
		if ($product->is_type('variable')) {
			foreach ($product->get_available_variations() as $variation) {
				if (!empty($variation['image']['src'])) { $swap = $variation['image']['src']; break; }
			}
		}
		if (!$swap) {
			$gallery = $product->get_gallery_image_ids();
			if (!empty($gallery)) $swap = wp_get_attachment_image_url($gallery[0], 'woocommerce_thumbnail');
		}
		?>
		<a class="product-images-flipper" href="<?php echo esc_url(get_permalink($pid)); ?>" data-product-images-swap="<?php echo esc_url($swap); ?>">
			<img class="product-images-primary" src="<?php echo esc_url($primary); ?>" alt="<?php echo esc_attr($product->get_name()); ?>" />
		</a>
		<?php
	}
}

product_images_render_variation_flipper(isset($attributes) ? $attributes : []);
