<?php
// SPDX-License-Identifier: GPL-2.0-or-later
if (!defined('ABSPATH')) { exit; }

// Wrapped in a function so template locals live in function scope, not file
// (global) scope — satisfies PluginCheck's global-prefix rule. Guarded because
// a block can render many times per request.
if (!function_exists('product_images_render_shoppable_video')) {
	/**
	 * @param array $attributes Block attributes.
	 * @return void
	 */
	function product_images_render_shoppable_video($attributes) {
		$video = isset($attributes['videoUrl']) ? $attributes['videoUrl'] : '';
		if (!$video) return;
		$poster = isset($attributes['posterUrl']) ? $attributes['posterUrl'] : '';
		$product_id = isset($attributes['productId']) ? (int) $attributes['productId'] : 0;
		$label = isset($attributes['overlayLabel']) ? $attributes['overlayLabel'] : __('Add to cart', 'product-images-for-woocommerce');
		$add_url = $product_id ? add_query_arg('add-to-cart', $product_id, wc_get_cart_url()) : '#';
		?>
		<div class="product-images-shoppable-video">
			<video controls playsinline preload="metadata" poster="<?php echo esc_url($poster); ?>">
				<source src="<?php echo esc_url($video); ?>" />
			</video>
			<?php if ($product_id): ?>
				<a class="product-images-shoppable-cta" href="<?php echo esc_url($add_url); ?>"><?php echo esc_html($label); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}
}

product_images_render_shoppable_video(isset($attributes) ? $attributes : []);
